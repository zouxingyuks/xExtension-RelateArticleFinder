## 1. Project Scaffold

- [ ] 1.1 Create `metadata.json` with required extension descriptor fields
  - Files: `metadata.json`
  - AC:
    - File exists and is valid JSON.
    - Contains: `name=RelateArticleFinder`, `entrypoint=RelateArticleFinder`, `type=user`.
    - Contains `author`, `description`, `version`.
  - TDD:
    - Add JSON validation command before implementation (`python -m json.tool metadata.json`) and expect failure until file is created.
  - Verify:
    - `python -m json.tool metadata.json`
  - Decision Source: Decision 7
  - Resolved In: `design.md` Decision 7, `specs/extension-config/spec.md` (Extension metadata)

- [ ] 1.2 Create `extension.php` skeleton with entrypoint class and lifecycle method stubs
  - Files: `extension.php`
  - AC:
    - Defines `class RelateArticleFinderExtension extends Minz_Extension`.
    - Includes methods: `init()`, `install()`, `uninstall()`, `handleConfigureAction()`.
    - File parses without PHP syntax errors.
  - TDD:
    - Run `php -l extension.php` before adding class; expect failure (missing file), then pass after scaffold.
  - Verify:
    - `php -l extension.php`
  - Decision Source: Decision 7
  - Resolved In: `design.md` Decision 7, `specs/extension-config/spec.md` (Extension lifecycle)

- [ ] 1.3 Create configuration page scaffold
  - Files: `configure.phtml`
  - AC:
    - File exists and is loadable by FreshRSS extension config route.
    - Contains form shell (`<form method="post">`) and CSRF placeholder call.
  - TDD:
    - Verify route renders empty scaffold before adding full fields.
  - Verify:
    - Manual load of extension config page in FreshRSS.
  - Decision Source: Decision 7
  - Resolved In: `design.md` Decision 7, `specs/extension-config/spec.md` (Configuration UI)

- [ ] 1.4 Create controller skeleton for extension actions
  - Files: `Controllers/RelateArticleFinderController.php`
  - AC:
    - Defines `class FreshExtension_RelateArticleFinder_Controller extends Minz_ActionController`.
    - Includes `embedAction()` placeholder.
    - File parses without PHP syntax errors.
  - TDD:
    - `php -l Controllers/RelateArticleFinderController.php` before implementation should fail if file missing.
  - Verify:
    - `php -l Controllers/RelateArticleFinderController.php`
  - Decision Source: Decision 7
  - Resolved In: `design.md` Decision 7, `specs/embedding-compute/spec.md` (Manual embedding trigger)

- [ ] 1.5 Create static assets scaffold
  - Files: `static/style.css`, `static/script.js`
  - AC:
    - Both files exist.
    - JS file has module-safe wrapper and no syntax error.
    - CSS file includes root class selector for related block.
  - TDD:
    - Browser console should show no JS load errors when script is appended.
  - Verify:
    - Open FreshRSS page and check browser console/network for static asset load success.
  - Decision Source: Decision 7
  - Resolved In: `design.md` Decision 7, `specs/related-articles-display/spec.md` (Styling)

## 2. Embedding Storage Layer (SQLite)

- [ ] 2.1 Implement SQLite open/create helper at extension user path
  - Files: `extension.php`
  - AC:
    - DB file path uses `$this->getExtensionUserPath() . '/RelateArticleFinder.sqlite'`.
    - Database opens/creates successfully for enabled user.
    - WAL mode enabled via `PRAGMA journal_mode=WAL`.
  - TDD:
    - Add helper test harness call expecting file creation and WAL mode readback.
  - Verify:
    - Runtime check: DB file exists under user extension path.
    - SQL check: `PRAGMA journal_mode;` returns `wal`.
  - Decision Source: Decision 1
  - Resolved In: `design.md` Decision 1, `specs/embedding-storage/spec.md` (SQLite initialization)

- [ ] 2.2 Create `embeddings` table schema with model tracking
  - Files: `extension.php`
  - AC:
    - Table exists with columns:
      - `entry_id INTEGER PRIMARY KEY`
      - `content_hash TEXT NOT NULL`
      - `model_name TEXT NOT NULL`
      - `embedding TEXT NOT NULL`
      - `updated_at INTEGER NOT NULL`
  - TDD:
    - Add schema assertion query against `sqlite_master` and `PRAGMA table_info(embeddings)`.
  - Verify:
    - SQL schema inspection returns required columns and constraints.
  - Decision Source: Decision 1, Decision 9
  - Resolved In: `design.md` Decisions 1/9, `specs/embedding-storage/spec.md` (Embeddings table schema)

- [ ] 2.3 Create `recommendations` table schema for precomputed top-N
  - Files: `extension.php`
  - AC:
    - Table exists with columns:
      - `entry_id INTEGER NOT NULL`
      - `related_entry_id INTEGER NOT NULL`
      - `score REAL NOT NULL`
    - Composite primary key `(entry_id, related_entry_id)` exists.
  - TDD:
    - Add schema assertion query for PK composite index.
  - Verify:
    - SQL schema inspection confirms table and PK.
  - Decision Source: Decision 8
  - Resolved In: `design.md` Decision 8, `specs/embedding-storage/spec.md` (Recommendations table schema)

- [ ] 2.4 Implement `saveEmbedding(entryId, contentHash, modelName, embeddingJson)` upsert
  - Files: `extension.php`
  - AC:
    - Insert new row when no existing entry.
    - Update row when `entry_id` already exists.
    - Updates `updated_at` to current Unix timestamp.
  - TDD:
    - Write failing flow: first insert then update same `entry_id`, assert single row with updated values.
  - Verify:
    - Query row count and row content before/after update.
  - Decision Source: Decision 1, Decision 9
  - Resolved In: `design.md` Decisions 1/9, `specs/embedding-storage/spec.md` (Store/update embedding)

- [ ] 2.5 Implement retrieval helpers for embeddings and recommendation reads
  - Files: `extension.php`
  - AC:
    - `getEmbedding(entryId)` returns row or null.
    - `getContentHash(entryId)` returns hash or null.
    - `getAllEmbeddings()` returns iterable dataset for recomputation.
    - `getRecommendations(entryId, limit)` returns precomputed recommendation rows sorted by score desc.
  - TDD:
    - Add failing assertions for null/non-null retrieval cases.
  - Verify:
    - Seed sample rows and assert helper return values.
  - Decision Source: Decision 8
  - Resolved In: `design.md` Decision 8, `specs/embedding-storage/spec.md` (Read recommendations)

- [ ] 2.6 Implement write helpers for recommendation replacement
  - Files: `extension.php`
  - AC:
    - `replaceRecommendations(entryId, rows)` removes previous rows for `entryId` and inserts new top-N set.
    - Operation is transactional.
  - TDD:
    - Failing test: existing rows replaced by new rows, no duplicates remain.
  - Verify:
    - SQL check before/after replace for same `entry_id`.
  - Decision Source: Decision 8
  - Resolved In: `design.md` Decision 8, `specs/embedding-storage/spec.md` (Store recommendations)

- [ ] 2.7 Implement model-change invalidation helper
  - Files: `extension.php`
  - AC:
    - `clearAllEmbeddingsAndRecommendations()` truncates/clears both tables.
    - Safe if tables are already empty.
  - TDD:
    - Seed both tables, call clear helper, assert zero rows in both.
  - Verify:
    - `SELECT COUNT(*)` on both tables returns 0 after call.
  - Decision Source: Decision 9
  - Resolved In: `design.md` Decision 9, `specs/embedding-storage/spec.md` (Model change invalidation)

- [ ] 2.8 Implement orphan cleanup helper (no purge hook available)
  - Files: `extension.php`
  - AC:
    - Removes `embeddings` rows where `entry_id` not in current active entries.
    - Removes `recommendations` rows whose `entry_id` or `related_entry_id` no longer exist.
  - TDD:
    - Create stale rows with fake IDs; assert deletion after cleanup.
  - Verify:
    - Row counts decrease for orphaned records only.
  - Decision Source: Decision 10
  - Resolved In: `design.md` Decision 10, `specs/embedding-storage/spec.md` (Orphan cleanup)

- [ ] 2.9 Implement DB file deletion for uninstall
  - Files: `extension.php`
  - AC:
    - Deletes `$this->getExtensionUserPath() . '/RelateArticleFinder.sqlite'` on uninstall.
    - Returns success when file missing (idempotent).
  - TDD:
    - Create file, call uninstall cleanup, assert file removed.
  - Verify:
    - File system check before/after uninstall.
  - Decision Source: Decision 1
  - Resolved In: `design.md` Decision 1, `specs/embedding-storage/spec.md` (Database cleanup on uninstall)

## 3. Embedding Compute Layer

- [ ] 3.1 Implement article text preparation for embeddings
  - Files: `extension.php`
  - AC:
    - Uses `strip_tags(content)`.
    - Concatenates `title . ' ' . stripped_content`.
    - Truncates to 32000 chars.
  - TDD:
    - Failing cases: HTML stripped and length-capped output expected.
  - Verify:
    - Unit-like assertion helper over representative article content.
  - Decision Source: Decision 4
  - Resolved In: `specs/embedding-compute/spec.md` (Article text preparation)

- [ ] 3.2 Implement MD5 content hash generation
  - Files: `extension.php`
  - AC:
    - Hash generated as `md5(title . content)`.
    - Used to skip unchanged entries.
  - TDD:
    - Same input returns same hash; changed input returns different hash.
  - Verify:
    - Deterministic hash checks with fixed fixtures.
  - Decision Source: Decision 3
  - Resolved In: `design.md` Decision 3, `specs/embedding-storage/spec.md` (Content hash tracking)

- [ ] 3.3 Implement OpenAI-compatible embedding request client (curl)
  - Files: `extension.php`
  - AC:
    - POST to `<base_url>/v1/embeddings`.
    - JSON payload includes `model` and `input`.
    - Header includes `Authorization: Bearer <api_key>`.
    - Returns decoded JSON or structured error.
  - TDD:
    - Add mockable HTTP layer or injectable curl executor to simulate 200/non-200/429 responses.
  - Verify:
    - Manual test against configured compatible endpoint.
  - Decision Source: Decision 5
  - Resolved In: `design.md` Decision 5, `specs/embedding-compute/spec.md` (OpenAI-compatible API client)

- [ ] 3.4 Implement API response parsing and validation
  - Files: `extension.php`
  - AC:
    - Reads `data[0].embedding` float array.
    - Rejects invalid/missing payload with error log.
  - TDD:
    - Failing tests for malformed payload and missing fields.
  - Verify:
    - Parse fixtures for valid and invalid response structures.
  - Decision Source: Decision 5
  - Resolved In: `specs/embedding-compute/spec.md` (Successful request / API returns error)

- [ ] 3.5 Implement batch processing logic (newest first, all feeds)
  - Files: `extension.php`
  - AC:
    - Fetches candidates across all feeds, ordered by entry date DESC.
    - Processes max `batchSize` (default 50).
    - Skips unchanged entries by hash.
    - Stops current batch on HTTP 429.
  - TDD:
    - Failing scenario tests: no pending articles, limit reached, 429 early stop.
  - Verify:
    - Log/JSON counters show processed, skipped, and deferred behavior.
  - Decision Source: Decision 4
  - Resolved In: `design.md` Decision 4, `specs/embedding-compute/spec.md` (Batch embedding)

- [ ] 3.6 Implement cosine similarity function in PHP
  - Files: `extension.php`
  - AC:
    - Implements `dot(a,b)/(norm(a)*norm(b))`.
    - Handles zero-norm safely (returns 0.0).
    - Returns float in [-1, 1].
  - TDD:
    - Add vector fixtures: identical vector => 1.0, orthogonal-like => near 0.0.
  - Verify:
    - Deterministic math checks on known vector pairs.
  - Decision Source: Decision 2
  - Resolved In: `design.md` Decision 2, `specs/related-articles-display/spec.md` (Cosine similarity)

- [ ] 3.7 Implement precompute recommendation recomputation after each batch
  - Files: `extension.php`
  - AC:
    - Loads all embeddings once.
    - For each newly embedded/updated entry, computes similarity against all other entries.
    - Stores top-N by score into `recommendations` table.
    - Excludes self entry from candidates.
  - TDD:
    - Seed deterministic embeddings and verify top-N order for one updated entry.
  - Verify:
    - SQL query on `recommendations` shows expected rows sorted by score desc.
  - Decision Source: Decision 8
  - Resolved In: `design.md` Decision 8, `specs/embedding-compute/spec.md` (Recompute recommendations)

## 4. Related Articles Display

- [ ] 4.1 Implement recommendation read path from precomputed table
  - Files: `extension.php`
  - AC:
    - Lookup query: `SELECT related_entry_id, score FROM recommendations WHERE entry_id = ? ORDER BY score DESC LIMIT N`.
    - N comes from user config (default 5).
  - TDD:
    - Seed recommendation rows and assert returned top-N in order.
  - Verify:
    - Runtime query output for known seeded entry.
  - Decision Source: Decision 8
  - Resolved In: `design.md` Decision 8, `specs/related-articles-display/spec.md` (Related articles lookup)

- [ ] 4.2 Implement `entry_before_display` hook injection logic
  - Files: `extension.php`
  - AC:
    - Method signature is `function(FreshRSS_Entry $entry): ?FreshRSS_Entry`.
    - Appends related section HTML when recommendations exist.
    - Returns unmodified entry when no embedding/recommendations/API key.
  - TDD:
    - Failing tests for: has recs (inject), no recs (no inject), missing API key (no inject).
  - Verify:
    - Render article page and inspect injected block presence/absence under scenarios.
  - Decision Source: Decision 6
  - Resolved In: `design.md` Decision 6, `specs/related-articles-display/spec.md` (UI injection)

- [ ] 4.3 Resolve recommended entry metadata for links
  - Files: `extension.php`
  - AC:
    - For each `related_entry_id`, fetches entry record and renders clickable link.
    - Shows title and feed name.
  - TDD:
    - Failing test with mixed valid/invalid IDs ensures invalid IDs are skipped.
  - Verify:
    - UI shows correct title/feed/link for related entries.
  - Decision Source: Decision 6
  - Resolved In: `design.md` Decision 6, `specs/related-articles-display/spec.md` (Related articles found)

- [ ] 4.4 Implement styling for related articles block
  - Files: `static/style.css`
  - AC:
    - Styles include visual separation (border/background/margin/padding).
    - Typography remains readable and compatible with FreshRSS default theme.
  - TDD:
    - Visual regression screenshot baseline for section rendering.
  - Verify:
    - Manual browser check in FreshRSS UI under default theme.
  - Decision Source: Decision 7
  - Resolved In: `specs/related-articles-display/spec.md` (Styling)

## 5. Configuration UI & Persistence

- [ ] 5.1 Implement configuration form fields and defaults
  - Files: `configure.phtml`
  - AC:
    - Fields:
      - API Base URL (default `https://api.openai.com`)
      - API Key (password)
      - Model (default `text-embedding-ada-002`)
      - Batch size (default 50)
      - Recommendation count (default 5)
    - Values load from user config or defaults.
  - TDD:
    - Render page before save and assert defaults; save then assert persisted values appear.
  - Verify:
    - Open config page and validate prefilled values.
  - Decision Source: Decision 5
  - Resolved In: `specs/extension-config/spec.md` (Configuration UI)

- [ ] 5.2 Implement namespaced config read/write in `handleConfigureAction()`
  - Files: `extension.php`
  - AC:
    - Validates POST + CSRF.
    - Saves keys:
      - `RelateArticleFinder_apiBaseUrl`
      - `RelateArticleFinder_apiKey`
      - `RelateArticleFinder_model`
      - `RelateArticleFinder_batchSize`
      - `RelateArticleFinder_recommendCount`
    - API key may be empty (feature disabled, not fatal).
  - TDD:
    - Failing scenarios: invalid CSRF rejected; valid POST persists all keys.
  - Verify:
    - Inspect FreshRSS user config after submit.
  - Decision Source: Decision 7
  - Resolved In: `specs/extension-config/spec.md` (Configuration persistence)

- [ ] 5.3 Implement model-change detection and forced invalidation
  - Files: `extension.php`, `configure.phtml`
  - AC:
    - On config save, if new model differs from previous model:
      - Clear `embeddings` and `recommendations` tables.
      - Show warning/notice message to user.
    - If unchanged, no table clear occurs.
  - TDD:
    - Seed DB, change model, assert both tables cleared; unchanged model leaves data intact.
  - Verify:
    - End-to-end config save with model change triggers empty tables.
  - Decision Source: Decision 9
  - Resolved In: `design.md` Decision 9, `specs/extension-config/spec.md` (Model change warning)

- [ ] 5.4 Add “Embed Now” button and endpoint URL wiring
  - Files: `configure.phtml`
  - AC:
    - Button visible on config page.
    - Uses extension controller URL pattern `?c=extension&a=serve&x=RelateArticleFinder&f=embed`.
    - Includes CSRF token for POST.
  - TDD:
    - Click with missing token should fail with 403; valid token should proceed.
  - Verify:
    - Browser network tab shows POST to expected endpoint with CSRF.
  - Decision Source: Decision 7
  - Resolved In: `design.md` Decision 7, `specs/extension-config/spec.md` (Manual trigger button)

- [ ] 5.5 Implement client-side AJAX for manual embedding trigger
  - Files: `static/script.js`
  - AC:
    - Sends POST request on button click.
    - Displays processed count on success.
    - Displays clear error message on failure (including no API key).
  - TDD:
    - Simulate success/error JSON responses and assert UI message updates.
  - Verify:
    - Manual click test in FreshRSS config page.
  - Decision Source: Decision 4
  - Resolved In: `specs/embedding-compute/spec.md` + `specs/extension-config/spec.md` (Manual embedding trigger)

## 6. Controller Endpoint

- [ ] 6.1 Implement `embedAction()` auth and CSRF guards
  - Files: `Controllers/RelateArticleFinderController.php`
  - AC:
    - Requires `FreshRSS_Auth::hasAccess()`.
    - Requires POST and valid CSRF token.
    - Returns HTTP 403 for unauthorized/invalid token.
  - TDD:
    - Failing tests for unauthenticated and invalid-token requests.
  - Verify:
    - Send guarded requests and confirm status codes.
  - Decision Source: Decision 7
  - Resolved In: `specs/embedding-compute/spec.md` (Manual embedding trigger)

- [ ] 6.2 Wire controller action to batch embedding service logic
  - Files: `Controllers/RelateArticleFinderController.php`, `extension.php`
  - AC:
    - Invokes one batch run with current config.
    - Returns JSON payload `{"count": N}` on success.
  - TDD:
    - Mock batch function return and assert JSON output.
  - Verify:
    - Trigger endpoint from UI and inspect JSON response.
  - Decision Source: Decision 4
  - Resolved In: `design.md` Decision 4, `specs/embedding-compute/spec.md` (Manual embedding scenario)

- [ ] 6.3 Return explicit JSON error when API key missing
  - Files: `Controllers/RelateArticleFinderController.php`
  - AC:
    - If API key is empty, action returns error JSON and does not start batch.
    - Frontend can display this error cleanly.
  - TDD:
    - Missing-key request should return error contract and zero processed.
  - Verify:
    - Manual endpoint invocation without key.
  - Decision Source: Decision 5
  - Resolved In: `specs/extension-config/spec.md` (Embed Now without key)

## 7. Lifecycle & Hook Wiring

- [ ] 7.1 Implement `init()` registrations (hooks, controller, assets, i18n)
  - Files: `extension.php`
  - AC:
    - Registers `entry_before_display` hook.
    - Registers `freshrss_user_maintenance` hook.
    - Registers controller `RelateArticleFinder`.
    - Appends `static/style.css` and `static/script.js`.
    - Registers translations if i18n files exist.
  - TDD:
    - Hook registration presence checks during extension boot.
  - Verify:
    - FreshRSS runtime calls hook methods and serves controller route.
  - Decision Source: Decision 6, Decision 7
  - Resolved In: `design.md` Decisions 6/7, `specs/extension-config/spec.md` (Extension lifecycle)

- [ ] 7.2 Implement `install()` lifecycle
  - Files: `extension.php`
  - AC:
    - Returns `true`.
    - Does not perform destructive actions.
  - TDD:
    - Enable extension should not error.
  - Verify:
    - FreshRSS extension enable operation succeeds.
  - Decision Source: Decision 7
  - Resolved In: `specs/extension-config/spec.md` (Extension lifecycle)

- [ ] 7.3 Implement `uninstall()` lifecycle with DB cleanup
  - Files: `extension.php`
  - AC:
    - Deletes sqlite file via helper.
    - Returns `true`.
  - TDD:
    - Disable extension with existing DB and assert file removal.
  - Verify:
    - File path no longer exists post-disable.
  - Decision Source: Decision 1
  - Resolved In: `design.md` Decision 1, `specs/embedding-storage/spec.md` (Database cleanup)

- [ ] 7.4 Implement maintenance hook orchestration
  - Files: `extension.php`
  - AC:
    - Reads config values safely.
    - Executes one batch embedding run with configured limit.
    - Recomputes recommendations for affected entries.
    - Runs orphan cleanup afterward.
  - TDD:
    - Simulate maintenance hook run and assert execution order + side effects.
  - Verify:
    - Trigger maintenance and inspect DB updates in both tables.
  - Decision Source: Decision 4, Decision 8, Decision 10
  - Resolved In: `design.md` Decisions 4/8/10, `specs/embedding-compute/spec.md` + `specs/embedding-storage/spec.md`

## 8. Verification Gates

- [ ] 8.1 Structure verification
  - Files: `metadata.json`, `extension.php`, `configure.phtml`, `Controllers/RelateArticleFinderController.php`, `static/style.css`, `static/script.js`
  - AC:
    - All required files exist at exact expected paths.
  - TDD:
    - Add file existence check script before implementation to ensure failing baseline then passing state.
  - Verify:
    - `test -f` checks for each required file.
  - Decision Source: Decision 7
  - Resolved In: `design.md` Decision 7

- [ ] 8.2 Syntax and static checks
  - Files: `extension.php`, `Controllers/RelateArticleFinderController.php`
  - AC:
    - No PHP syntax errors.
    - No fatal runtime parse errors on extension load.
  - TDD:
    - Run syntax checks continuously during implementation.
  - Verify:
    - `php -l extension.php`
    - `php -l Controllers/RelateArticleFinderController.php`
  - Decision Source: Decision 7
  - Resolved In: `specs/extension-config/spec.md` (Lifecycle)

- [ ] 8.3 Metadata JSON validation
  - Files: `metadata.json`
  - AC:
    - JSON parses and contains required keys/values.
  - TDD:
    - Introduce validation command as pre-implementation failing gate.
  - Verify:
    - `python -m json.tool metadata.json`
  - Decision Source: Decision 7
  - Resolved In: `specs/extension-config/spec.md` (Extension metadata)

- [ ] 8.4 OpenSpec artifact validation
  - Files: `openspec/changes/relate-article-finder/*`
  - AC:
    - Change passes OpenSpec validation.
    - `tasks.md` reflects Decisions 1-10 and all specs.
  - TDD:
    - Run `openspec validate` before final handoff and fix validation issues.
  - Verify:
    - `openspec validate`
    - `openspec status --json`
  - Decision Source: Decisions 1-10
  - Resolved In: `proposal.md`, `design.md`, `specs/*`, `tasks.md`
