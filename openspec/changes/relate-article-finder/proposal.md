## Why

FreshRSS lacks a way to surface related articles to readers. Users reading an article have no discovery mechanism for similar content across their feeds. By computing semantic embeddings for articles and comparing them via cosine similarity, we can recommend related articles automatically — improving content discovery without manual tagging or categorization.

## What Changes

- Add a new FreshRSS user-type extension (`xExtension-RelateArticleFinder`) that:
  - Calls an OpenAI-compatible `/v1/embeddings` endpoint to vectorize article content
  - Stores embeddings in an independent SQLite database (separate from FreshRSS main DB)
  - Uses MD5 content hashing to skip re-embedding unchanged articles
  - Computes cosine similarity in PHP to find related articles
  - Injects a "Related Articles" section into the article view via `entry_before_display` hook
  - Runs batch embedding automatically via `freshrss_user_maintenance` hook
  - Provides a manual "Embed Now" trigger via a controller endpoint
  - Exposes a configuration UI for API key, base URL, model, and recommendation count

## Capabilities

### New Capabilities
- `embedding-storage`: Independent SQLite database for storing article embeddings with content hash tracking
- `embedding-compute`: OpenAI-compatible API client for batch and on-demand article vectorization
- `related-articles-display`: Frontend UI injected into article view showing semantically similar articles
- `extension-config`: Configuration UI and persistence for API credentials, model selection, and display preferences

### Modified Capabilities
<!-- No existing specs to modify — this is a greenfield extension -->

## Impact

- **New files**: metadata.json, extension.php, configure.phtml, Controllers/RelateArticleFinderController.php, static/style.css, static/script.js
- **Dependencies**: Requires PHP curl extension (standard in FreshRSS environments), PHP SQLite3 extension
- **External API**: Calls OpenAI-compatible embedding endpoint — requires user-provided API key and base URL
- **Storage**: Creates a per-user SQLite file in FreshRSS data directory
- **Performance**: Batch embedding runs during maintenance; display-time lookup is local SQLite query + PHP cosine computation
