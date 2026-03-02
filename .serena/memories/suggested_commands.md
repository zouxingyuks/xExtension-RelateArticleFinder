# Suggested Commands

## Testing

### Run all tests
```bash
vendor/bin/phpunit
```

### Run specific test file
```bash
vendor/bin/phpunit tests/ContentProcessorTest.php
```

### Run with coverage (if configured)
```bash
vendor/bin/phpunit --coverage-html coverage/
```

## Build & Linting

### No Build Step
This is a PHP extension with no compilation step. Changes are immediately active after file modification.

### No Linting/Formatting
No PHP-CS-Fixer, PHPCS, or other linting tools are configured. Follow the existing code style patterns.

## PHP Syntax Validation

### Check PHP syntax
```bash
php -l extension.php
php -l src/Database.php
# Or check all PHP files
find . -name "*.php" -not -path "./vendor/*" -exec php -l {} \;
```

## Git Commands

### Check status
```bash
git status
```

### View changes
```bash
git diff
```

### Stage and commit
```bash
git add .
git commit -m "[relate-article-finder] Category: description"
```

### View commit history
```bash
git log --oneline -10
```

## FreshRSS Local Verification

### Check extension in FreshRSS
1. Navigate to FreshRSS extensions directory
2. Verify extension appears in Extensions list
3. Enable the extension
4. Check configuration page loads: `/i/?c=extension&a=configure&e=RelateArticleFinder`

### Verify hooks registration
Check that hooks are registered in `extension.php`:
- `entry_before_display` - for displaying related articles
- `freshrss_user_maintenance` - for cleanup tasks

## System Commands (Linux)

### List files
```bash
ls -la
```

### Find files
```bash
find . -name "*.php" -type f
```

### Search in files
```bash
grep -r "pattern" src/
```

### Change directory
```bash
cd /path/to/directory
```

### View file content
```bash
cat filename.php
head -n 20 filename.php
tail -n 20 filename.php
```

## Development Workflow

1. Make code changes
2. Validate PHP syntax: `php -l <file>`
3. Run tests: `vendor/bin/phpunit`
4. Verify in FreshRSS UI (enable extension, check config page)
5. Review changes: `git diff`
6. Commit: `git commit -m "[relate-article-finder] ..."`
