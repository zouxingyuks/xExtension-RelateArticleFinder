# Code Style and Conventions

## PHP Version
- Target: PHP 7.4+ (FreshRSS compatibility)
- Use modern type hints where possible

## Naming Conventions
- **Classes**: PascalCase (e.g., `EmbeddingRepository`, `ContentProcessor`)
- **Methods**: camelCase (e.g., `getConnection()`, `prepareText()`)
- **Properties**: camelCase with `$` prefix (e.g., `$database`, `$connection`)
- **Constants**: UPPER_SNAKE_CASE (if used)
- **Test methods**: `testDescriptionInCamelCase()` (e.g., `testPrepareTextStripsHtmlTags()`)

## Type Hints
Always use type hints for parameters and return types:

```php
// Good
public function save(int $entryId, string $hash, string $model): void
public function getContentHash(int $entryId): ?string
public function getEmbedding(int $entryId): ?array

// Bad - missing type hints
public function save($entryId, $hash, $model)
```

## Nullable Types
Use `?Type` for nullable return types:

```php
public function getContentHash(int $entryId): ?string
{
    // Return string or null
}
```

## DocBlocks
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

## Database Access
Always use prepared statements with PDO:

```php
// Good
$stmt = $db->prepare('SELECT * FROM embeddings WHERE entry_id = ?');
$stmt->execute([$entryId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

// Bad - SQL injection risk
$result = $db->query("SELECT * FROM embeddings WHERE entry_id = $entryId");
```

## Error Handling
- Let PDO exceptions bubble up (PDO::ERRMODE_EXCEPTION is set)
- Use early returns for validation:

```php
if (empty($apiKey)) {
    echo json_encode(['error' => 'no_api_key']);
    return;
}
```

## Dependency Injection
Use constructor injection for dependencies:

```php
public function __construct(Database $database)
{
    $this->database = $database;
}
```

## FreshRSS Integration
- Extension class extends `Minz_Extension`
- Controllers extend `Minz_ActionController`
- Use `FreshRSS_Context::$user_conf` for user settings
- Register hooks in `init()`: `$this->registerHook('hook_name', [$this, 'methodName'])`
- Use `Minz_Request::param()` for request parameters
- Use `Minz_Request::isPost()` for method checking

## Lazy Loading Pattern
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

## Testing Conventions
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

## Class Structure Template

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
