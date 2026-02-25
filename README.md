# xExtension-RelateArticleFinder

A FreshRSS extension that finds and displays related articles using an OpenAI-compatible embedding API with local SQLite storage.

- [中文 README](README_zh.md)

## Features

- Adds a "Related Articles" section at the bottom of each article
- Uses vector embeddings (OpenAI-compatible API) to compute semantic similarity
- Stores embeddings and recommendations locally in SQLite — no external database needed
- Supports any OpenAI-compatible embedding provider (OpenAI, Ollama, etc.)
- Automatically invalidates embeddings when the model changes
- Cleans up orphaned data on FreshRSS maintenance runs
- Configurable batch size and recommendation count
- i18n support (English / Chinese)

## How It Works

1. When you trigger embedding, the extension fetches article text and sends it to the configured embedding API
2. Embeddings are stored locally in a SQLite database per user
3. Cosine similarity is computed between all stored embeddings to find the top related articles
4. Related article links are injected at the bottom of each article in the reading view

## Directory Structure

```
xExtension-RelateArticleFinder/
├── extension.php          # Extension entry point, hooks, DB helpers, embedding logic
├── configure.phtml        # Settings form + manual embed trigger
├── metadata.json          # Extension metadata
├── i18n/
│   ├── en/                # English translations
│   └── zh-cn/             # Chinese translations
└── static/
    ├── script.js          # Embed button JS
    └── style.css          # Related articles styles
```

## Requirements

- FreshRSS >= 1.20.0
- PHP with `pdo_sqlite` and `curl` extensions enabled
- An OpenAI-compatible embedding API endpoint and key

## Installation

1. Clone this repository into your FreshRSS extensions directory:

   ```bash
   cd /path/to/FreshRSS/extensions
   git clone https://github.com/your-repo/xExtension-RelateArticleFinder.git
   ```

2. Enable the extension in FreshRSS:

   **Settings → Extensions → RelateArticleFinder → Enable**

## Configuration

Go to **Settings → Extensions → RelateArticleFinder → Configure** and fill in:

| Field | Description | Default |
|---|---|---|
| API Base URL | Base URL of your embedding API | `https://api.openai.com` |
| API Key | Your API key | — |
| Model | Embedding model name | `text-embedding-ada-002` |
| Batch Size | Articles processed per embed run | `50` |
| Recommendation Count | Related articles shown per article | `5` |

> Changing the model will automatically clear all stored embeddings and recompute from scratch on the next embed run.

## Usage

1. Configure the API settings and save
2. Click **Embed Now** on the settings page to compute embeddings for your articles
3. Open any article — a "Related Articles" section will appear at the bottom if matches are found
4. Re-run embedding periodically (or rely on the maintenance cron) to keep recommendations fresh

## Compatibility Notes

- Embeddings are stored per-user under the FreshRSS user data directory
- The maintenance hook (`freshrss_user_maintenance`) automatically removes orphaned embeddings for deleted articles
- Top 10 candidates are stored per article; the display limit is applied at read time

## License

[MIT](LICENSE)
