Always use:

serena for semantic code retrieval and editing tools
context7 for up to date documentation on third party code
sequential thinking for any decision making
use chinese to answer questions about the codebase, but use english for code comments and documentation and technical discussions

# Agent Guidelines for xExtension-RelateArticleFinder

This is a FreshRSS extension that provides related article recommendations using OpenAI-compatible embedding APIs with local SQLite storage.

## Build, Test, and Lint Commands

### Testing
```bash
# Run all tests
vendor/bin/phpunit

# Run specific test file
vendor/bin/phpunit tests/ContentProcessorTest.php

# Run with coverage (if configured)
vendor/bin/phpunit --coverage-html coverage/
```

### No Build Step
This is a PHP extension with no compilation step. Changes are immediately active after file modification.

### No Linting/Formatting
No PHP-CS-Fixer, PHPCS, or other linting tools are configured. Follow the existing code style patterns.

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

## Code Style Guidelines

### PHP Version
- Target: PHP 7.4+ (FreshRSS compatibility)
- Use modern type hints where possible

### Class Structure
```php
<?php

/**
 * Class description
 */
class ClassName
{
    /** @var Type */
    private $property;

    public function __construct(Type $dependency)
    {
        $this->property = $dependency;
    }

    /**
     * Method description
     */
    public function methodName(string $param): ReturnType
    {
        // Implementation
    }
}
```

### Naming Conventions
- **Classes**: PascalCase (e.g., `EmbeddingRepository`, `ContentProcessor`)
- **Methods**: camelCase (e.g., `getConnection()`, `prepareText()`)
- **Properties**: camelCase with `$` prefix (e.g., `$database`, `$connection`)
- **Constants**: UPPER_SNAKE_CASE (if used)
- **Test methods**: `testDescriptionInCamelCase()` (e.g., `testPrepareTextStripsHtmlTags()`)

### Type Hints
Always use type hints for parameters and return types:
```php
// Good
public function save(int $entryId, string $hash, string $model): void
public function getContentHash(int $entryId): ?string
public function getEmbedding(int $entryId): ?array

// Bad - missing type hints
public function save($entryId, $hash, $model)
```

### Nullable Types
Use `?Type` for nullable return types:
```php
public function getContentHash(int $entryId): ?string
{
    // Return string or null
}
```

### DocBlocks
- Add class-level DocBlocks describing purpose
- Add method DocBlocks for complex methods or public APIs
- Use `@var` for property type hints (especially for IDE support)
- Use `@param` and `@return` when type hints don't tell the full story

```php
/**
 * Repository for embeddings table CRUD operations
 */
class EmbeddingRepository
{
    /** @var Database */
    private $database;

    /**
     * Iterate all embeddings using cursor (memory-efficient)
     */
    public function iterateAll(): Generator
    {
        // ...
    }
}
```

### Database Access
Always use prepared statements with PDO:
```php
// Good
$stmt = $db->prepare('SELECT * FROM embeddings WHERE entry_id = ?');
$stmt->execute([$entryId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

// Bad - SQL injection risk
$result = $db->query("SELECT * FROM embeddings WHERE entry_id = $entryId");
```

### Error Handling
- Let PDO exceptions bubble up (PDO::ERRMODE_EXCEPTION is set)
- Use early returns for validation:
```php
if (empty($apiKey)) {
    echo json_encode(['error' => 'no_api_key']);
    return;
}
```

### Dependency Injection
Use constructor injection for dependencies:
```php
public function __construct(Database $database)
{
    $this->database = $database;
}
```

### FreshRSS Integration
- Extension class extends `Minz_Extension`
- Controllers extend `Minz_ActionController`
- Use `FreshRSS_Context::$user_conf` for user settings
- Register hooks in `init()`: `$this->registerHook('hook_name', [$this, 'methodName'])`
- Use `Minz_Request::param()` for request parameters
- Use `Minz_Request::isPost()` for method checking

### Lazy Loading Pattern
The extension uses lazy loading to avoid loading modules during extension scanning:
```php
private $modulesLoaded = false;

private function ensureModulesLoaded(): void
{
    if ($this->modulesLoaded) {
        return;
    }
    // Load modules here
    $this->modulesLoaded = true;
}
```

Always call `ensureModulesLoaded()` before using any module classes.

### Testing Conventions
- Extend `PHPUnit\Framework\TestCase`
- Use `setUp()` for test initialization
- Test method naming: `testMethodNameDoesWhat()`
- Use descriptive assertions: `assertStringContainsString()`, `assertLessThanOrEqual()`, etc.
- Test one behavior per test method

```php
class ContentProcessorTest extends TestCase
{
    private $processor;

    protected function setUp(): void
    {
        $this->processor = new ContentProcessor();
    }

    public function testPrepareTextStripsHtmlTags(): void
    {
        $result = $this->processor->prepareText('Title', '<p>Content</p>');
        $this->assertStringNotContainsString('<p>', $result);
    }
}
```

## Common Patterns

### Repository Pattern
All database access goes through repository classes:
- `EmbeddingRepository` - embeddings table
- `RecommendationRepository` - recommendations table

### Service Layer
Business logic lives in service classes:
- `BatchService` - orchestrates batch embedding
- `Recommender` - computes similarity scores
- `ContentProcessor` - prepares text for embedding

### Generator for Large Datasets
Use PHP generators for memory-efficient iteration:
```php
public function iterateAll(): Generator
{
    $stmt = $db->query('SELECT entry_id, embedding FROM embeddings');
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        yield $row;
    }
}
```

## Important Constraints

1. **No Namespaces**: FreshRSS extensions don't use namespaces. Class names must be globally unique.
2. **SQLite Limits**: Be aware of SQLite's 999 parameter limit. Batch operations accordingly.
3. **User Data Isolation**: All data is per-user. Use `$this->getExtensionUserPath()` for user-specific storage.
4. **Lazy Loading**: Always call `ensureModulesLoaded()` before using module classes to avoid loading during extension scanning.
5. **FreshRSS Hooks**: Use proper hook names (`entry_before_display`, `freshrss_user_maintenance`).

## When Making Changes

1. **Adding New Classes**: Place in `src/` directory, no namespace, require in `ensureModulesLoaded()`
2. **Database Schema Changes**: Update `Database::initSchema()` with `CREATE TABLE IF NOT EXISTS`
3. **New Settings**: Add to `configure.phtml` and handle in `handleConfigureAction()`
4. **New Tests**: Create in `tests/` directory, extend `TestCase`, follow naming convention
5. **Type Safety**: Always add type hints for parameters and return types
6. **SQL Safety**: Always use prepared statements, never string concatenation
