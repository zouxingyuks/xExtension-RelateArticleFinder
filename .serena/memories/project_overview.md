# xExtension-RelateArticleFinder Project Overview

## Purpose
A FreshRSS extension that finds and displays related articles using an OpenAI-compatible embedding API with local SQLite storage.

## Tech Stack
- **Language**: PHP 7.4+
- **Framework**: FreshRSS Extension API
- **Database**: SQLite (per-user storage)
- **Testing**: PHPUnit
- **Frontend**: Vanilla JavaScript + CSS
- **i18n**: English, Chinese (zh-cn)

## Key Features
- Vector embeddings for semantic similarity
- OpenAI-compatible API support (OpenAI, Ollama, etc.)
- Local SQLite storage (no external database)
- Automatic embedding invalidation on model changes
- Batch processing with configurable size
- Maintenance cleanup for orphaned data

## Project Structure

```
xExtension-RelateArticleFinder/
├── extension.php                    # Extension entry point, hooks, lazy loading
├── configure.phtml                  # Settings UI template
├── metadata.json                    # Extension metadata
├── Controllers/
│   └── RelateArticleFinderController.php  # Handles embed/status endpoints
├── src/                             # Core business logic
│   ├── Database.php                 # PDO connection + schema init
│   ├── ContentProcessor.php         # Text preparation, hashing
│   ├── EmbeddingRepository.php      # Embeddings CRUD
│   ├── RecommendationRepository.php # Recommendations CRUD
│   ├── EmbeddingClient.php          # API client for embedding service
│   ├── Recommender.php              # Cosine similarity computation
│   ├── Display.php                  # HTML generation for related articles
│   ├── Scheduler.php                # Maintenance scheduling
│   ├── BatchService.php             # Batch embedding processing
│   └── BatchJobTracker.php          # Job status tracking
├── tests/                           # PHPUnit tests
│   ├── bootstrap.php                # Test bootstrap
│   └── *Test.php                    # Test files
├── static/
│   ├── script.js                    # Frontend JS
│   └── style.css                    # Styles
└── i18n/                            # Translations (en, zh-cn)
```

## Architecture Patterns

### Repository Pattern
All database access through repository classes:
- `EmbeddingRepository` - embeddings table CRUD
- `RecommendationRepository` - recommendations table CRUD

### Service Layer
Business logic in service classes:
- `BatchService` - orchestrates batch embedding processing
- `Recommender` - computes cosine similarity scores
- `ContentProcessor` - prepares text for embedding (strip HTML, hash content)

### Generators for Large Datasets
Use PHP generators for memory-efficient iteration over large result sets.

### Dependency Injection
Constructor injection for all dependencies.

## Critical Constraints

1. **No Namespaces**: FreshRSS extensions don't use namespaces. All class names must be globally unique.
2. **Lazy Loading**: Always call `ensureModulesLoaded()` before using module classes to avoid loading during extension scanning.
3. **FreshRSS Integration**: Extension class extends `Minz_Extension`, controllers extend `Minz_ActionController`.
4. **SQLite Limits**: Be aware of SQLite's 999 parameter limit when batching operations.
5. **User Data Isolation**: All data is per-user. Use `$this->getExtensionUserPath()` for user-specific storage.
6. **FreshRSS Hooks**: Use proper hook names (`entry_before_display`, `freshrss_user_maintenance`).
