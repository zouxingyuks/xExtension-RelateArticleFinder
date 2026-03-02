# Task Completion Checklist

When a task is completed, verify the following:

## 1. PHP Syntax Validation
```bash
# Check syntax of modified files
php -l extension.php
php -l src/ModifiedClass.php

# Or check all PHP files
find . -name "*.php" -not -path "./vendor/*" -exec php -l {} \;
```

## 2. Run Tests
```bash
# Run all tests
vendor/bin/phpunit

# Or run specific test file
vendor/bin/phpunit tests/ModifiedTest.php
```

## 3. FreshRSS Extension Verification

### Extension Enables
- Navigate to FreshRSS Extensions page
- Verify extension appears in the list
- Enable the extension (if not already enabled)
- Check for any error messages

### Configuration Page Loads
- Navigate to: `/i/?c=extension&a=configure&e=RelateArticleFinder`
- Verify the configuration form loads without errors
- Check that all settings are displayed correctly

### Hooks Registration
Verify hooks are properly registered in `extension.php`:
- `entry_before_display` - for displaying related articles
- `freshrss_user_maintenance` - for cleanup tasks

### Controllers Registration
Verify controllers are properly registered in `extension.php`:
- `RelateArticleFinderController` - for embed/status endpoints

## 4. Code Quality Checks

### Type Safety
- All function parameters have type hints
- All function return types are declared
- No use of `@ts-ignore` or similar suppressions

### Database Safety
- All SQL queries use prepared statements
- No string concatenation in SQL queries
- Proper parameter binding with `execute([$param])`

### Lazy Loading
- All module classes are loaded in `ensureModulesLoaded()`
- `ensureModulesLoaded()` is called before using any module classes

### Dependency Injection
- Dependencies are injected via constructor
- No global state or static dependencies

## 5. Git Review
```bash
# Review all changes
git diff

# Check which files were modified
git status

# Verify commit message format
# Format: [relate-article-finder] Category: description
```

## 6. Documentation Updates

If applicable, update:
- `README.md` - for user-facing changes
- `AGENTS.md` - for development guidelines changes
- Code comments - for complex logic
- DocBlocks - for new classes/methods

## 7. When Making Specific Changes

### Adding New Classes
- Place in `src/` directory
- No namespace declaration
- Require in `ensureModulesLoaded()`
- Add type hints for all methods
- Add class-level DocBlock

### Database Schema Changes
- Update `Database::initSchema()`
- Use `CREATE TABLE IF NOT EXISTS`
- Test with fresh database

### New Settings
- Add to `configure.phtml`
- Handle in `handleConfigureAction()`
- Add i18n strings in `i18n/en/` and `i18n/zh-cn/`

### New Tests
- Create in `tests/` directory
- Extend `PHPUnit\Framework\TestCase`
- Follow naming convention: `testMethodNameDoesWhat()`
- Test one behavior per test method

## 8. Final Verification

- [ ] PHP syntax is valid
- [ ] All tests pass
- [ ] Extension enables in FreshRSS UI
- [ ] Configuration page loads
- [ ] Hooks/controllers are registered
- [ ] Type hints are present
- [ ] SQL uses prepared statements
- [ ] Lazy loading is implemented
- [ ] Git diff reviewed
- [ ] Commit message follows format
