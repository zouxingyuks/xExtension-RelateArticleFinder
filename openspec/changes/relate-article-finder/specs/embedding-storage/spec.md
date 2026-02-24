## ADDED Requirements

### Requirement: SQLite database initialization
The system SHALL create an independent SQLite database file per user at `$this->getExtensionUserPath() . '/RelateArticleFinder.sqlite'` (resolves to `USERS_PATH/{username}/extensions/RelateArticleFinder/RelateArticleFinder.sqlite`) when the extension is first used. The database SHALL use WAL journal mode for concurrent read safety.

#### Scenario: First-time database creation
- **WHEN** the extension attempts to access the embedding database and no database file exists
- **THEN** the system creates the SQLite file with WAL mode enabled and initializes the `embeddings` table schema

#### Scenario: Database already exists
- **WHEN** the extension attempts to access the embedding database and the file already exists
- **THEN** the system opens the existing database without modifying the schema

### Requirement: Embeddings table schema
The system SHALL maintain an `embeddings` table with columns: `entry_id` (INTEGER PRIMARY KEY), `content_hash` (TEXT NOT NULL), `model_name` (TEXT NOT NULL storing the embedding model identifier), `embedding` (TEXT NOT NULL storing JSON array of floats), `updated_at` (INTEGER NOT NULL storing Unix timestamp).

#### Scenario: Store new embedding
- **WHEN** an embedding is computed for an article not yet in the database
- **THEN** the system inserts a row with the entry_id, MD5 content hash, current model name from config, JSON-encoded embedding vector, and current Unix timestamp

#### Scenario: Update existing embedding
- **WHEN** an embedding is recomputed for an article whose content_hash has changed
- **THEN** the system updates the existing row with the new content_hash, model_name, embedding, and updated_at timestamp

### Requirement: Content hash tracking
The system SHALL compute an MD5 hash of the concatenation of article title and content (`md5(title . content)`) and store it alongside the embedding. The system SHALL use this hash to determine whether an article needs re-embedding.

#### Scenario: Content unchanged
- **WHEN** the system checks an article and its computed MD5 hash matches the stored content_hash
- **THEN** the system skips embedding computation for that article

#### Scenario: Content changed
- **WHEN** the system checks an article and its computed MD5 hash differs from the stored content_hash
- **THEN** the system marks the article for re-embedding

### Requirement: Embedding deletion on article removal
The system SHALL delete orphaned embedding rows during the `freshrss_user_maintenance` hook. Since no dedicated article-deletion hook exists in FreshRSS, the system uses periodic cleanup.

#### Scenario: Orphaned embeddings cleanup during maintenance
- **WHEN** the maintenance hook runs after batch embedding
- **THEN** the system deletes rows from `embeddings` WHERE `entry_id` NOT IN (active FreshRSS entry IDs queried via `FreshRSS_Factory::createEntryDao()`), and also deletes orphaned rows from the `recommendations` table

### Requirement: Database cleanup on extension uninstall
The system SHALL delete the SQLite database file when the extension is uninstalled.

#### Scenario: Extension uninstalled
- **WHEN** the user disables/uninstalls the RelateArticleFinder extension
- **THEN** the system deletes the `RelateArticleFinder.sqlite` file from the user's data directory

### Requirement: Recommendations table schema
The system SHALL maintain a `recommendations` table with columns: `entry_id` (INTEGER NOT NULL), `related_entry_id` (INTEGER NOT NULL), `score` (REAL NOT NULL storing cosine similarity), with PRIMARY KEY `(entry_id, related_entry_id)`. This table stores precomputed top-N related articles.

#### Scenario: Store recommendations after batch embedding
- **WHEN** a batch of articles has been newly embedded
- **THEN** the system computes cosine similarity of each newly embedded article against all existing embeddings, and inserts/replaces the top-N (configurable, default 5) highest-scoring related articles into the `recommendations` table

#### Scenario: Read recommendations at display time
- **WHEN** the system needs to display related articles for an entry
- **THEN** the system queries `SELECT related_entry_id, score FROM recommendations WHERE entry_id = ? ORDER BY score DESC`

### Requirement: Model change invalidation
The system SHALL track the embedding model name in the `embeddings` table via the `model_name` column. When the configured model changes, the system SHALL truncate both `embeddings` and `recommendations` tables.

#### Scenario: User changes embedding model
- **WHEN** the user saves configuration with a different model name than previously stored embeddings
- **THEN** the system truncates both `embeddings` and `recommendations` tables, forcing a full re-embedding on next maintenance run
