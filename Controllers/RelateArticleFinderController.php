<?php

/**
 * RelateArticleFinder extension controller.
 * Handles the manual embedding trigger endpoint.
 */
class FreshExtension_RelateArticleFinder_Controller extends Minz_ActionController
{
    public function embedAction(): void
    {
        // Auth guard
        if (!FreshRSS_Auth::hasAccess()) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'unauthorized']);
            exit;
        }

        // Method + CSRF guard
        if (!Minz_Request::isPost() || !FreshRSS_Auth::isCsrfOk()) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'invalid_csrf']);
            exit;
        }

        $conf   = FreshRSS_Context::$user_conf;
        $apiKey = $conf->attributeString('RelateArticleFinder_apiKey', '');

        if (empty($apiKey)) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'no_api_key', 'count' => 0]);
            exit;
        }

        $baseUrl   = $conf->attributeString('RelateArticleFinder_apiBaseUrl', 'https://api.openai.com');
        $model     = $conf->attributeString('RelateArticleFinder_model', 'text-embedding-ada-002');
        $batchSize = (int)$conf->attributeInt('RelateArticleFinder_batchSize', 50);

        try {
            /** @var RelateArticleFinderExtension $ext */
            $ext = Minz_ExtensionManager::findExtension('RelateArticleFinder');
            if (!$ext instanceof RelateArticleFinderExtension) {
                throw new RuntimeException('RelateArticleFinder extension instance not available');
            }
            // Run batch in a background CLI process to avoid MySQL unbuffered query conflicts
            $username  = FreshRSS_Context::$user_conf->attributeString('username', '');
            $cliScript = __DIR__ . '/../cli/run_batch.php';
            $logFile   = sys_get_temp_dir() . '/raf_batch_' . preg_replace('/[^a-z0-9_]/i', '', $username) . '.log';
            $cmd = 'php ' . escapeshellarg($cliScript) . ' ' . escapeshellarg($username)
                 . ' > ' . escapeshellarg($logFile) . ' 2>&1 &';
            exec($cmd);
            header('Content-Type: application/json');
            echo json_encode(['count' => 0, 'deferred' => false, 'done' => false, 'queued' => true]);
        } catch (Throwable $e) {
            Minz_Log::error('RelateArticleFinder embedAction failed: ' . $e->getMessage());
            http_response_code(503);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'db_unavailable', 'count' => 0]);
        }

        exit;
    }
}
