## ADDED Requirements

### Requirement: Cosine similarity computation
The system SHALL compute cosine similarity between embedding vectors in PHP using the formula: `dot(a, b) / (norm(a) * norm(b))` where `norm(x) = sqrt(sum(x_i^2))`. The system SHALL return similarity scores as floats between -1 and 1.

#### Scenario: Two identical articles
- **WHEN** cosine similarity is computed between two identical embedding vectors
- **THEN** the result is 1.0

#### Scenario: Two unrelated articles
- **WHEN** cosine similarity is computed between two semantically unrelated embedding vectors
- **THEN** the result is close to 0.0

### Requirement: Related articles lookup
The system SHALL find the top-N most similar articles for a given article by querying the precomputed `recommendations` table. N SHALL be user-configurable (default 5). The system SHALL exclude the current article from results.

#### Scenario: Article with embeddings available
- **WHEN** the system looks up related articles for an article that has an embedding, and recommendations have been precomputed
- **THEN** the system queries `SELECT related_entry_id, score FROM recommendations WHERE entry_id = ? ORDER BY score DESC LIMIT N` and returns the results

#### Scenario: Article without embedding
- **WHEN** the system looks up related articles for an article that has no stored embedding
- **THEN** the system returns an empty result set

#### Scenario: No other articles have embeddings
- **WHEN** the system looks up related articles but no other articles have stored embeddings
- **THEN** the system returns an empty result set

### Requirement: Related articles UI injection
The system SHALL register an `entry_before_display` hook that appends a "Related Articles" HTML section after the article content. Each related article SHALL display as a clickable link with the article title and feed name.

#### Scenario: Related articles found
- **WHEN** an article is displayed and related articles are found
- **THEN** the system appends an HTML section titled "Related Articles" containing clickable links to each related article with title and feed name

#### Scenario: No related articles found
- **WHEN** an article is displayed and no related articles are found (no embedding or no similar articles)
- **THEN** the system does not inject any HTML into the article view

#### Scenario: Extension configured but API key missing
- **WHEN** an article is displayed but no API key is configured
- **THEN** the system does not inject any HTML into the article view

### Requirement: Related articles styling
The system SHALL include a CSS stylesheet that styles the related articles section to visually integrate with the FreshRSS default theme. The section SHALL be visually distinct from article content (e.g., bordered or background-shaded).

#### Scenario: Related articles section rendered
- **WHEN** related articles HTML is injected into the article view
- **THEN** the section is styled with a visual separator from the main article content and uses readable typography consistent with FreshRSS
