## ADDED Requirements

### Requirement: OpenAI-compatible embedding API client
The system SHALL send HTTP POST requests to `<base_url>/v1/embeddings` with JSON body containing `model` and `input` fields, and an `Authorization: Bearer <api_key>` header. The system SHALL use PHP curl for HTTP communication.

#### Scenario: Successful embedding request
- **WHEN** the system sends an article's text to the embedding API
- **THEN** the API returns a JSON response with `data[0].embedding` containing a float array, and the system stores this array

#### Scenario: API returns error
- **WHEN** the embedding API returns a non-200 status code
- **THEN** the system logs the error and skips that article without halting the batch

#### Scenario: API returns 429 rate limit
- **WHEN** the embedding API returns HTTP 429
- **THEN** the system stops the current batch and defers remaining articles to the next maintenance run

### Requirement: Batch embedding via maintenance hook
The system SHALL register a `freshrss_user_maintenance` hook that processes unembedded or changed articles in batches, ordered by entry date DESC (newest first) across ALL feeds. Each batch SHALL process at most N articles (configurable, default 50). After embedding a batch, the system SHALL recompute recommendations for newly embedded articles by computing cosine similarity against all existing embeddings and storing top-N results in the `recommendations` table.

#### Scenario: Maintenance run with unembedded articles
- **WHEN** the maintenance hook fires and there are articles without embeddings or with stale content hashes
- **THEN** the system processes up to the configured batch size, calling the embedding API for each, storing results, and recomputing recommendations for the newly embedded articles

#### Scenario: Maintenance run with no pending articles
- **WHEN** the maintenance hook fires and all articles have current embeddings
- **THEN** the system completes without making any API calls

#### Scenario: Batch size limit reached
- **WHEN** the system has processed the configured batch size limit during a maintenance run
- **THEN** the system stops processing and defers remaining articles to the next run

### Requirement: Manual embedding trigger
The system SHALL expose a controller endpoint that allows authenticated users to trigger embedding computation on demand via an HTTP POST request with CSRF token validation.

#### Scenario: Authenticated user triggers manual embedding
- **WHEN** an authenticated user sends a POST request to the manual embedding endpoint with a valid CSRF token
- **THEN** the system runs one batch of embedding computation and returns a JSON response with the count of articles processed

#### Scenario: Unauthenticated request
- **WHEN** an unauthenticated request is sent to the manual embedding endpoint
- **THEN** the system returns HTTP 403

#### Scenario: Missing CSRF token
- **WHEN** a POST request without a valid CSRF token is sent to the manual embedding endpoint
- **THEN** the system returns HTTP 403

### Requirement: Article text preparation
The system SHALL strip HTML tags from article content and concatenate `title . " " . stripped_content` as the input text for embedding. The system SHALL truncate the input to 8000 tokens (estimated as 32000 characters) to stay within model token limits.

#### Scenario: Article with HTML content
- **WHEN** an article with HTML-formatted content is prepared for embedding
- **THEN** the system strips all HTML tags and uses plain text for the API call

#### Scenario: Article exceeding token limit
- **WHEN** the prepared text exceeds 32000 characters
- **THEN** the system truncates to 32000 characters before sending to the API
