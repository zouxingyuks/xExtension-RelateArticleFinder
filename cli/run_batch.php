<?php
declare(strict_types=1);
/**
 * CLI script: run one embedding batch for a given user.
 * Usage: php run_batch.php <username>
 * Must be run from FreshRSS context (constants.php must be loadable).
 */
if (php_sapi_name() !== 'cli') {
    die('CLI only');
}

$username = $argv[1] ?? null;
if (empty($username)) {
    die('Usage: php run_batch.php <username>' . PHP_EOL);
}

// FreshRSS bootstrap — path resolved relative to this script's location
$freshrssRoot = '/app/www';
if (!file_exists($freshrssRoot . '/constants.php')) {
    die('FreshRSS not found at ' . $freshrssRoot . PHP_EOL);
}

require $freshrssRoot . '/constants.php';
require LIB_PATH . '/lib_rss.php';
require LIB_PATH . '/lib_install.php';

Minz_Session::init('FreshRSS', true);
FreshRSS_Context::initSystem();
Minz_ExtensionManager::init();
FreshRSS_Context::$isCli = true;
FreshRSS_Context::initUser($username);

if (!FreshRSS_Context::hasUserConf()) {
    die('User not found: ' . $username . PHP_EOL);
}

/** @var RelateArticleFinderExtension|null $ext */
$ext = Minz_ExtensionManager::findExtension('RelateArticleFinder');
if (!$ext instanceof RelateArticleFinderExtension) {
    die('Extension not found' . PHP_EOL);
}

$uc        = FreshRSS_Context::$user_conf;
$baseUrl   = $uc->attributeString('RelateArticleFinder_apiBaseUrl', '');
$apiKey    = $uc->attributeString('RelateArticleFinder_apiKey', '');
$model     = $uc->attributeString('RelateArticleFinder_model', '');
$batchSize = (int)$uc->attributeInt('RelateArticleFinder_batchSize', 50);

if (empty($baseUrl) || empty($model)) {
    die('Missing config: baseUrl or model not set' . PHP_EOL);
}

$result = $ext->runBatch($baseUrl, $apiKey, $model, $batchSize);
echo json_encode($result) . PHP_EOL;
