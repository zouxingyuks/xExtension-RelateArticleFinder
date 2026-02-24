## ADDED Requirements

### Requirement: Configuration UI
The system SHALL provide a `configure.phtml` form with fields for: API Base URL (text input, default `https://api.openai.com`), API Key (password input), Model name (text input, default `text-embedding-ada-002`), Batch size (number input, default 50), Recommendation count (number input, default 5). The form SHALL display a warning that changing the model name will clear all existing embeddings and recommendations.

#### Scenario: User opens configuration page
- **WHEN** the user navigates to the extension configuration page
- **THEN** the form displays all configuration fields with current saved values or defaults

#### Scenario: User saves valid configuration
- **WHEN** the user submits the configuration form with valid values via POST with CSRF token
- **THEN** the system saves all values to FreshRSS user configuration. If the model name changed from the previously stored value, the system truncates both `embeddings` and `recommendations` tables and displays a warning message. Otherwise displays a success message.

#### Scenario: User submits without API key
- **WHEN** the user submits the configuration form with an empty API key
- **THEN** the system saves the configuration (API key is optional — embedding features are disabled without it)

### Requirement: Configuration persistence
The system SHALL store configuration values using FreshRSS user configuration API with namespaced keys: `RelateArticleFinder_apiBaseUrl`, `RelateArticleFinder_apiKey`, `RelateArticleFinder_model`, `RelateArticleFinder_batchSize`, `RelateArticleFinder_recommendCount`.

#### Scenario: Read configuration
- **WHEN** the extension reads a configuration value
- **THEN** the system returns the stored value or the default if not set

#### Scenario: Configuration survives extension disable/enable cycle
- **WHEN** the extension is disabled and re-enabled
- **THEN** all previously saved configuration values are preserved

### Requirement: Manual embedding trigger button
The system SHALL display an "Embed Now" button on the configuration page that triggers on-demand embedding computation via AJAX POST to the controller endpoint.

#### Scenario: User clicks Embed Now
- **WHEN** the user clicks the "Embed Now" button on the configuration page
- **THEN** the system sends an AJAX POST request to the embedding controller endpoint and displays the result (number of articles processed)

#### Scenario: Embed Now while no API key configured
- **WHEN** the user clicks "Embed Now" but no API key is configured
- **THEN** the system displays an error message indicating API key is required

### Requirement: Extension metadata
The system SHALL include a `metadata.json` file with fields: `name` ("RelateArticleFinder"), `author`, `description` ("Find related articles using AI embeddings"), `version` ("0.1.0"), `entrypoint` ("RelateArticleFinder"), `type` ("user").

#### Scenario: FreshRSS discovers extension
- **WHEN** FreshRSS scans the extensions directory
- **THEN** the system finds and lists RelateArticleFinder as an available user extension

### Requirement: Extension lifecycle
The system SHALL implement `init()` to register all hooks, controllers, styles, and scripts. The system SHALL implement `install()` returning true. The system SHALL implement `uninstall()` to delete the SQLite database file (at `$this->getExtensionUserPath() . '/RelateArticleFinder.sqlite'`) and return true.

#### Scenario: Extension enabled
- **WHEN** the user enables the RelateArticleFinder extension
- **THEN** `install()` runs and returns true, then `init()` registers hooks and assets on each page load

#### Scenario: Extension disabled
- **WHEN** the user disables the RelateArticleFinder extension
- **THEN** `uninstall()` deletes the SQLite database file and returns true
