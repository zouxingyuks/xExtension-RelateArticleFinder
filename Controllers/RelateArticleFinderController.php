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

            $result = $ext->runBatch($baseUrl, $apiKey, $model, $batchSize);
            header('Content-Type: application/json');
            echo json_encode(['count' => $result['processed'], 'deferred' => $result['deferred'], 'done' => ($result['processed'] === 0 && !$result['deferred'])]);
        } catch (Throwable $e) {
            Minz_Log::error('RelateArticleFinder embedAction failed: ' . $e->getMessage());
            http_response_code(503);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'db_unavailable', 'count' => 0]);
        }

        exit;
    }
}
