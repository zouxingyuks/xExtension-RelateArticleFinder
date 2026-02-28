# PROJECT KNOWLEDGE BASE

**Generated:** 2026-02-25
**Project:** xExtension-RelateArticleFinder

## OVERVIEW

FreshRSS extension (PHP) that vectorizes articles via OpenAI-compatible embedding API, stores embeddings + precomputed cosine-similarity recommendations in per-user SQLite, and injects a "Related Articles" block into the reading view.

## STRUCTURE

```
xExtension-RelateArticleFinder/
├── extension.php          # Main class: lifecycle, hook registration, delegates to src/*
├── configure.phtml        # Settings form (PHP template) + "Embed Now" button + stats
├── metadata.json          # FreshRSS extension descriptor (name, entrypoint, version)
├── Controllers/
│   ├── RelateArticleFinderController.php  # embedAction() AJAX endpoint
│   └── StatusController.php               # statusAction() JSON health endpoint
├── src/                   # Modular PHP classes (autoloaded via extension.php require)
│   ├── Database.php       # DB open/init/schema/cleanup — wraps PDO
│   ├── EmbeddingClient.php # curl-based OpenAI-compatible embedding API client
│   ├── Recommender.php    # cosineSimilarity, recomputeRecommendationsBulk, getRecommendations
│   └── Display.php        # buildRelatedHtml — HTML rendering only
├── static/
│   ├── script.js          # IIFE; event-delegated embed button → fetch POST
│   └── style.css          # .relate-article-finder* BEM-style CSS classes
├── i18n/
│   ├── en/ext.php         # English translation keys
│   └── zh-cn/ext.php      # Chinese translation keys
└── openspec/              # OpenSpec change artifacts (design, specs, tasks) — NOT runtime code
```

## WHERE TO LOOK

| Task | Location |
|------|----------|
| Add/change config fields | `configure.phtml` (form) + `extension.php` `handleConfigureAction()` |
| Change embedding logic | `src/EmbeddingClient.php` `fetchEmbeddingsBatch()` |
| Change batch orchestration | `extension.php` `runBatch()` |
| Change similarity / top-N | `src/Recommender.php` `cosineSimilarity()`, `recomputeRecommendationsBulk()` |
| Change DB schema | `src/Database.php` `initSchema()` |
| Change display HTML | `src/Display.php` `buildRelatedHtml()` |
| Change AJAX embed endpoint | `Controllers/RelateArticleFinderController.php` `embedAction()` |
| Change health/status endpoint | `Controllers/StatusController.php` `statusAction()` |
| Add/change translations | `i18n/en/ext.php`, `i18n/zh-cn/ext.php` |
| Change frontend button behavior | `static/script.js` |
| Change related-articles styling | `static/style.css` |

## TECH STACK

- **Language**: PHP (no Composer — `extension.php` `require_once`s `src/*` classes manually)
- **Framework**: FreshRSS extension API (`Minz_Extension`, `Minz_ActionController`)
- **Storage**: SQLite via PDO (`pdo_sqlite`), WAL mode, per-user path
- **HTTP client**: `curl` (no Guzzle/HTTP library)
- **Frontend**: Vanilla JS (ES5 IIFE, no bundler, no framework)
- **i18n**: FreshRSS `_t()` / `registerTranslates()` system
- **Build**: None — files served directly, no compile step

## KEY PATTERNS

- **Modular src/ classes**: `extension.php` is the thin orchestrator; domain logic lives in `src/Database.php`, `src/EmbeddingClient.php`, `src/Recommender.php`, `src/Display.php`. Each class has a single responsibility. `extension.php` `require_once`s them — no autoloader needed.
- **Lazy DB init**: `Database::getDb()` opens SQLite on first call, caches in instance property.
- **Config namespace**: All user config keys prefixed `RelateArticleFinder_` (e.g. `RelateArticleFinder_apiKey`).
- **Bulk-first recommendations**: After a batch embed run, `Recommender::recomputeRecommendationsBulk()` loads ALL embeddings once and recomputes top-10 for all affected entries — avoids O(n²) per-entry DB fetches.
- **Top-10 stored, display-limited**: Always store top 10 candidates; apply `recommendCount` limit at read time in `Recommender::getRecommendations()`.
- **Degraded-mode hooks**: `injectRelatedArticles()` and `maintenanceHook()` wrap all logic in `try/catch(Throwable)` and log warnings — never crash FreshRSS.
- **CSRF on all POSTs**: `configure.phtml` uses `FreshRSS_Auth::csrfToken()` hidden field; controller checks it.
- **Event delegation in JS**: `script.js` listens on `document` for `#raf-embed-btn` clicks — works when config panel is AJAX-injected.
- **Structured logging**: All significant operations log a JSON-structured line via `Minz_Log::warning()` / `Minz_Log::notice()` with fields: `event`, `duration_ms`, `count`, `error` (where applicable). No raw string concatenation in log messages.
- **Health endpoint**: `GET /i/ext/RelateArticleFinder/status` returns JSON `{ok, db_path, embedding_count, recommendation_count, last_embed_at}` — used for observability without opening FreshRSS UI.

## CONVENTIONS

- Config attribute reads use `attributeString()` / `attributeInt()` with explicit defaults — never assume key exists.
- HTML output always goes through `htmlspecialchars()` — no raw user/DB data in HTML.
- DB errors in `getDb()` are re-thrown (fatal); errors in hooks are caught and logged (degraded).
- Translation keys follow pattern: `ext.RelateArticleFinder.<key>`.
- CSS classes follow BEM: `relate-article-finder`, `relate-article-finder__title`, `relate-article-finder__item`, etc.
- Controller class name: `FreshExtension_RelateArticleFinder_Controller extends Minz_ActionController`.

## ANTI-PATTERNS (THIS PROJECT)

- **Do NOT** add Composer dependencies — FreshRSS extensions are single-directory drops with no autoloader.
- **Do NOT** add PHP files outside `src/` and `Controllers/` — FreshRSS only loads what `extension.php` explicitly `require_once`s.
- **Do NOT** put domain logic directly in `extension.php` — it is the orchestrator only; delegate to `src/*` classes.
- **Do NOT** store embeddings as BLOB — stored as JSON TEXT for portability.
- **Do NOT** recompute recommendations per-entry inside a batch loop — always use `Recommender::recomputeRecommendationsBulk()` after the full batch.
- **Do NOT** suppress errors in `Database::getDb()` — DB open failure must be fatal (re-throw).
- **Do NOT** use `v1/embeddings` hardcoded path — base URL is user-configured; append `/embeddings` only.
- **Do NOT** log raw strings — always use structured JSON fields (`event`, `duration_ms`, `count`, `error`).

## COMMANDS

```bash
# Syntax check
php -l extension.php
php -l Controllers/RelateArticleFinderController.php
php -l Controllers/StatusController.php
php -l src/Database.php src/EmbeddingClient.php src/Recommender.php src/Display.php

# Run tests (once PHPUnit is set up)
./vendor/bin/phpunit tests/

# Metadata validation
python -m json.tool metadata.json

# OpenSpec validation (if openspec CLI available)
openspec validate
openspec status --json
```

## TESTING & TDD

- **No test runner configured** — project has no PHPUnit or test framework yet. When adding tests, use PHPUnit as the standard.
- **TDD workflow**: Write failing test first → implement minimal code to pass → refactor. Never write implementation before the test.
- **Unit test targets**: `src/Database.php`, `src/EmbeddingClient.php`, `src/Recommender.php`, `src/Display.php` — each class is independently testable.
- **Test placement**: `tests/` directory at project root (create if absent). Mirror `src/` structure: `tests/DatabaseTest.php`, `tests/RecommenderTest.php`, etc.
- **Mock boundaries**: `EmbeddingClient` makes real HTTP calls — always mock `curl_exec` or inject a stub client in tests. Never hit real API in unit tests.
- **Recommender is pure**: `cosineSimilarity()` and `recomputeRecommendationsBulk()` are deterministic math — test with known vectors and assert exact top-N output.
- **DB tests**: Use in-memory SQLite (`:memory:`) — never touch real user DB files in tests.

## NOTES

- **Model change** auto-clears both `embeddings` and `recommendations` tables on config save — intentional, not a bug.
- **Orphan cleanup** runs via `freshrss_user_maintenance` hook (FreshRSS cron) — not on every request.
- **WAL files**: On uninstall, `deleteDatabase()` also removes `-wal` and `-shm` sidecar files.
- **`openspec/` directory** contains design/spec/task artifacts for the OpenSpec workflow — not loaded by FreshRSS at runtime.
- Always use **serena** for semantic code retrieval and editing tools.
- Always use **context7** for library/API documentation and setup steps.
- Always use **sequential thinking** for any decision making.
- Use **Chinese** to answer questions about the codebase; use **English** for code comments, documentation, and technical discussions.
