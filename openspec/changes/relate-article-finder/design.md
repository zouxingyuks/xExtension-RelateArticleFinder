## Context
FreshRSS currently does not provide semantic related-article discovery while reading an entry. This OpenSpec change introduces a greenfield user extension, `xExtension-RelateArticleFinder`, that computes embeddings through an OpenAI-compatible API and uses local similarity matching to present related content. The extension runs in standard FreshRSS PHP environments with `curl` and `SQLite3` available.

The extension stores vectors outside the FreshRSS main database, supports periodic maintenance embedding and on-demand embedding, and renders recommendations in entry view. The target embedding model is `text-embedding-ada-002` (1536 dimensions), with configurable API base URL to support OpenAI-compatible providers (including self-hosted and cloud variants).

## Goals / Non-Goals
**Goals:**
- Provide semantic related-article recommendations in FreshRSS entry view using embedding similarity.
- Keep extension data isolated from FreshRSS core persistence by using a per-user SQLite database in the FreshRSS data directory.
- Avoid unnecessary embedding API calls by detecting unchanged article content with content hashing.
- Support both automatic embedding maintenance (`freshrss_user_maintenance`) and manual embedding trigger from UI/controller.
- Keep deployment simple by using only broadly available PHP capabilities (`curl`, `SQLite3`) and no extra native extensions.
- Follow FreshRSS extension conventions for file layout and configuration UX.

**Non-Goals:**
- Full-text search / keyword matching (this is semantic similarity only).
- Multi-user shared embedding database.
- Support for non-OpenAI embedding formats.
- Real-time embedding on article arrival (batch only for v1).
- Vector database integration (Pinecone, Weaviate, etc.).

## Decisions
1. **Independent SQLite for embedding storage**
   - **Decision:** Store embeddings in a per-user SQLite file at `Minz_Extension::getExtensionUserPath() . '/RelateArticleFinder.sqlite'` (resolves to `USERS_PATH/{username}/extensions/RelateArticleFinder/RelateArticleFinder.sqlite`). Use WAL mode. Schema:
     - `embeddings(entry_id INTEGER PRIMARY KEY, content_hash TEXT NOT NULL, model_name TEXT NOT NULL, embedding TEXT NOT NULL, updated_at INTEGER NOT NULL)` where `embedding` is a JSON array of floats.
     - `recommendations(entry_id INTEGER NOT NULL, related_entry_id INTEGER NOT NULL, score REAL NOT NULL, PRIMARY KEY(entry_id, related_entry_id))` for precomputed top-N results.
   - **Why this over alternatives:** Isolates extension data from FreshRSS core tables, avoids schema migration conflicts, and makes reset/rebuild straightforward by deleting one user-scoped file.
   - **Alternatives rejected:**
     - FreshRSS main DB: rejected due to migration complexity and tighter coupling risk with core schema evolution.
     - Flat JSON file: rejected due to poor query capability and higher concurrency fragility.

2. **PHP cosine similarity over SQLite UDF**
   - **Decision:** Compute cosine similarity in PHP by decoding JSON vectors and applying `dot(a,b) / (norm(a) * norm(b))`.
   - **Why this over alternatives:** Requires no additional native extensions and remains portable across common FreshRSS hosting setups.
   - **Alternatives rejected:**
     - `sqlite-vec` extension: rejected because it is typically unavailable on shared hosting and many default PHP deployments.
     - SQLite UDF via `sqliteCreateFunction`: rejected because PDO capability/availability differs across installations and creates portability risk.

3. **MD5 content hashing for cache invalidation**
   - **Decision:** Store MD5 hash of `md5(title . content)` and skip re-embedding when hash is unchanged.
   - **Why this over alternatives:** Very low compute overhead and immediately reduces unnecessary outbound API requests and cost.

4. **Dual trigger — automatic maintenance + manual button**
   - **Decision:** Use `freshrss_user_maintenance` for periodic batch embedding and provide a controller endpoint behind a UI button for on-demand runs.
   - **Why this over alternatives:** Balances unattended background progress with explicit user control when immediate updates are desired.
   - **Operational constraint:** Batch size per maintenance run is configurable with default `50` to reduce rate-limit pressure and long maintenance windows.
   - **Batch scope:** Process articles from ALL feeds, ordered by entry date DESC (newest first). No feed filtering for v1.

5. **Direct curl to OpenAI-compatible API**
   - **Decision:** Call `/v1/embeddings` directly with PHP `curl`.
   - **Why this over alternatives:** Avoids external SDK dependency management, matches FreshRSS environment expectations, and keeps extension footprint small.
   - **Compatibility:** Configurable base URL enables OpenAI-compatible backends such as Ollama- and Azure OpenAI-style endpoints.

6. **`entry_before_display` hook for related articles UI**
   - **Decision:** Inject an HTML "Related Articles" block after article content via `entry_before_display`, with user-configurable top-N (default `5`).
   - **Hook signature:** `function(FreshRSS_Entry $entry): ?FreshRSS_Entry`. Access via `$entry->id()`, `$entry->title()`, `$entry->content()`, `$entry->feed()->name()`. Return modified entry.
   - **Why this over alternatives:** Integrates at the natural reading point with minimal disruption and no core template fork.
   - **Graceful degradation:** If current article has no embedding or no recommendations exist, render no related-articles block.

7. **File structure following FreshRSS extension conventions**
   - **Decision:** Use standard extension layout:
     - `metadata.json`
     - `extension.php`
     - `configure.phtml`
     - `Controllers/RelateArticleFinderController.php`
     - `static/style.css`
     - `static/script.js`
   - **Why this over alternatives:** Preserves consistency with FreshRSS extension loading, discoverability, and maintenance patterns.
   - **Controller URL pattern:** `?c=extension&a=serve&x=RelateArticleFinder&f=<action>` (built via `Minz_Url::display(['c'=>'extension','a'=>'serve','params'=>['x'=>'RelateArticleFinder','f'=>'embed']])`).

8. **Precomputed recommendations over on-the-fly similarity**
   - **Decision:** After each batch embedding run, compute cosine similarity of newly embedded articles against all existing embeddings and store top-N results in the `recommendations` table. Display reads from this table directly — O(1) lookup.
   - **Why this over alternatives:** On-the-fly cosine similarity across 10K+ articles (each 1536-dim) would require loading ~60MB of embeddings per page view and ~10K dot products — too slow for display-time. Precompute shifts cost to batch time where latency is acceptable.
   - **Recomputation strategy:** After embedding a batch, load all existing embeddings into memory once, compute similarities for each newly embedded article against all others, update recommendations for affected articles.

9. **Model change invalidation**
   - **Decision:** Store `model_name` in the embeddings table. When the user changes the model in configuration, truncate both `embeddings` and `recommendations` tables (full wipe). Show a warning in configure.phtml that changing the model will clear all existing embeddings.
   - **Why this over alternatives:** Partial invalidation (dimension detection, selective re-embed) adds complexity with no real benefit — a model change is rare and a full re-embed is the only correct action.

10. **Orphaned embedding cleanup via maintenance hook**
    - **Decision:** During `freshrss_user_maintenance`, after batch embedding, run orphan cleanup: `DELETE FROM embeddings WHERE entry_id NOT IN (active FreshRSS entry IDs)`. Use `FreshRSS_Factory::createEntryDao()` to query active entry IDs. Also clean orphaned rows from `recommendations` table.
    - **Why this over alternatives:** No dedicated article-deletion hook exists in FreshRSS (`Minz_HookType` has no purge/delete hook). Periodic cleanup during maintenance is the only reliable mechanism.

## Risks / Trade-offs
- **API rate limiting**
  - **Risk:** Embedding batches can trigger provider throttling (especially HTTP 429).
  - **Mitigation:** Enforce per-run batch cap (default 50) and apply exponential backoff on 429 responses.

- **Large embedding vectors consume storage**
  - **Risk:** `text-embedding-ada-002` emits 1536-float vectors (~12KB JSON/article), increasing per-user SQLite size over time.
  - **Mitigation:** Storage profile is acceptable for SQLite at intended scale; unchanged-content skip (MD5) prevents redundant duplication.

- **PHP cosine similarity performance on large corpus**
  - **Risk:** Full similarity scans can become costly as article count grows.
  - **Mitigation:** Precompute and cache top-N relationships at embedding time; recompute selectively when new/updated embeddings are added.

- **API key security**
  - **Risk:** Credentials mishandling could expose API keys.
  - **Mitigation:** Keep API key in FreshRSS user config only (aligned with ArticleSummary-style pattern) and never expose it to frontend assets or responses.

- **SQLite concurrent access during maintenance**
  - **Risk:** Read/write contention can occur between maintenance writes and display-time reads.
  - **Mitigation:** Enable WAL mode and enforce a single-writer pattern for embedding updates.

## Open Questions Ledger

- id: Q-001
  status: RESOLVED
  owner: primary-agent
  question: Should the extension precompute top-N related articles at embedding time and cache them, or compute on-the-fly at display time?
  decision: PRECOMPUTE. Store top-N results in `recommendations` table at batch embedding time. Display reads from this table directly — O(1) lookup.
  resolved_in: design.md Decision 8
  verify: Confirm recommendations table is populated after batch run and display reads from it.
- id: Q-002
  status: RESOLVED
  owner: primary-agent
  question: How should the extension discover FreshRSS data directory path at runtime?
  decision: Use `$this->getExtensionUserPath()` (inherited from `Minz_Extension`), which resolves to `USERS_PATH/{username}/extensions/{entrypoint}`. SQLite file at `$this->getExtensionUserPath() . '/RelateArticleFinder.sqlite'`.
  resolved_in: design.md Decision 1
  verify: Confirm `getExtensionUserPath()` returns valid writable path in FreshRSS runtime.

- id: Q-003
  status: RESOLVED
  owner: primary-agent
  question: What happens to orphaned embeddings when articles are purged by FreshRSS?
  decision: Periodic cleanup during `freshrss_user_maintenance`. After batch embedding, DELETE FROM embeddings WHERE entry_id NOT IN (active entry IDs via `FreshRSS_Factory::createEntryDao()`). Also clean orphaned recommendations.
  resolved_in: design.md Decision 10
  verify: Confirm orphaned rows are removed after maintenance run when articles have been purged.

- id: Q-004
  status: RESOLVED
  owner: primary-agent
  question: Should the batch embedding process articles from ALL feeds or only specific feeds?
  decision: ALL feeds, ordered by entry date DESC (newest first). No feed filtering for v1.
  resolved_in: design.md Decision 4 (Batch scope)
  verify: Confirm batch processes articles across all feeds.

- id: Q-005
  status: RESOLVED
  owner: primary-agent
  question: How should the extension handle embedding model dimension changes?
  decision: Store `model_name` in embeddings table. On config save, if model changed, TRUNCATE both `embeddings` and `recommendations` tables. Show warning in configure.phtml.
  resolved_in: design.md Decision 9
  verify: Confirm model change triggers full wipe and re-embedding starts on next maintenance.

- id: Q-006
  status: RESOLVED
  owner: primary-agent
  question: What is the exact entry_before_display hook signature and FreshRSS_Entry API?
  decision: Signature `function(FreshRSS_Entry $entry): ?FreshRSS_Entry`. Accessors: `$entry->id()`, `$entry->title()`, `$entry->content()`, `$entry->feed()->name()`, `$entry->link()`. Return modified entry or null.
  resolved_in: design.md Decision 6 (Hook signature)
  verify: Confirm hook receives FreshRSS_Entry and accessors return expected values.

- id: Q-007
  status: RESOLVED
  owner: primary-agent
  question: What is the exact URL pattern for extension controller endpoints?
  decision: URL pattern `?c=extension&a=serve&x=RelateArticleFinder&f=<action>`. Build via `Minz_Url::display(['c'=>'extension','a'=>'serve','params'=>['x'=>'RelateArticleFinder','f'=>'embed']])`.
  resolved_in: design.md Decision 7 (Controller URL pattern)
  verify: Confirm JS can POST to this URL and controller action is invoked.

- id: Q-008
  status: RESOLVED
  owner: primary-agent
  question: Should cosine similarity load ALL embeddings into memory at once or use pagination?
  decision: Subsumed by Q-001 (precompute). Display-time reads only from recommendations table. During batch, load all existing embeddings into memory once (~60MB for 10K articles), compute similarities for new embeddings, update recommendations.
  resolved_in: design.md Decision 8 (Recomputation strategy)
  verify: Confirm batch job memory usage is acceptable and display reads only from recommendations.
