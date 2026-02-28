<?php

/**
 * RelateArticleFinder FreshRSS Extension
 *
 * Finds and displays related articles using OpenAI-compatible embedding API
 * with local SQLite storage.
 */
class RelateArticleFinderExtension extends Minz_Extension
{
    /** @var PDO|null */
    private $db = null;

    // -------------------------------------------------------------------------
    // Lifecycle
    // -------------------------------------------------------------------------

    public function init(): void
    {
        parent::init();
        $this->registerTranslates();
        $this->registerHook('entry_before_display', [$this, 'injectRelatedArticles']);
        $this->registerHook('freshrss_user_maintenance', [$this, 'maintenanceHook']);
        $this->registerController('RelateArticleFinder');
        Minz_View::appendStyle($this->getFileUrl('style.css', 'css'));
        Minz_View::appendScript($this->getFileUrl('script.js', 'js'));
    }

    public function install(): bool
    {
        return true;
    }

    public function uninstall(): bool
    {
        $this->deleteDatabase();
        return true;
    }

    public function handleConfigureAction(): void
    {
        $this->registerTranslates();

        if (!Minz_Request::isPost()) {
            return;
        }

        $conf = FreshRSS_Context::$user_conf;

        $newModel = Minz_Request::param('RelateArticleFinder_model', '');
        $oldModel = $conf->attributeString('RelateArticleFinder_model', '');

        $conf->_attribute('RelateArticleFinder_apiBaseUrl', Minz_Request::param('RelateArticleFinder_apiBaseUrl', 'https://api.openai.com'));
        $conf->_attribute('RelateArticleFinder_apiKey',     Minz_Request::param('RelateArticleFinder_apiKey', ''));
        $conf->_attribute('RelateArticleFinder_model',      $newModel);
        $conf->_attribute('RelateArticleFinder_batchSize',  (int)Minz_Request::param('RelateArticleFinder_batchSize', 50));
        $conf->_attribute('RelateArticleFinder_recommendCount', (int)Minz_Request::param('RelateArticleFinder_recommendCount', 5));
        $conf->save();

        // If model changed, invalidate all stored embeddings and recommendations
        if ($newModel !== $oldModel && !empty($oldModel)) {
            try {
                $this->clearAllEmbeddingsAndRecommendations();
            } catch (Throwable $e) {
                Minz_Log::warning('RelateArticleFinder handleConfigureAction degraded: ' . $e->getMessage());
            }
        }
    }

    // -------------------------------------------------------------------------
    // Database helpers (Phase 2)
    // -------------------------------------------------------------------------

    private function getDb(): PDO
    {
        if ($this->db === null) {
            $path = $this->getExtensionUserPath() . '/RelateArticleFinder.sqlite';
            $this->ensureDatabaseDirectory($path);

            try {
                $this->db = new PDO('sqlite:' . $path);
                $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $this->db->exec('PRAGMA journal_mode=WAL');
                $this->initSchema();
            } catch (PDOException $e) {
                Minz_Log::error('RelateArticleFinder: cannot open sqlite ' . $path . ' : ' . $e->getMessage());
                throw $e;
            }
        }

        return $this->db;
    }

    private function ensureDatabaseDirectory(string $databasePath): void
    {
        $directory = dirname($databasePath);

        if (!is_dir($directory)) {
            if (!mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new RuntimeException('RelateArticleFinder: failed to create sqlite directory: ' . $directory);
            }
        }

        if (!is_writable($directory)) {
            throw new RuntimeException('RelateArticleFinder: sqlite directory is not writable: ' . $directory);
        }
    }

    private function initSchema(): void
    {
        $this->db->exec('
            CREATE TABLE IF NOT EXISTS embeddings (
                entry_id   INTEGER PRIMARY KEY,
                content_hash TEXT NOT NULL,
                model_name   TEXT NOT NULL,
                embedding    TEXT NOT NULL,
                updated_at   INTEGER NOT NULL
            )
        ');
        $this->db->exec('
            CREATE TABLE IF NOT EXISTS recommendations (
                entry_id         INTEGER NOT NULL,
                related_entry_id INTEGER NOT NULL,
                score            REAL NOT NULL,
                title            TEXT NOT NULL DEFAULT \'\',
                link             TEXT NOT NULL DEFAULT \'\',
                feed_name        TEXT NOT NULL DEFAULT \'\',
                PRIMARY KEY (entry_id, related_entry_id)
            )
        ');
        // Migrate existing DBs: add columns if absent
        foreach (['title', 'link', 'feed_name'] as $col) {
            try {
                $this->db->exec("ALTER TABLE recommendations ADD COLUMN $col TEXT NOT NULL DEFAULT ''");
            } catch (Exception $e) {
                // Column already exists — ignore
            }
        }
    }
    private function deleteDatabase(): void
    {
        $path = $this->getExtensionUserPath() . '/RelateArticleFinder.sqlite';

        $this->db = null;

        foreach ([$path, $path . '-wal', $path . '-shm'] as $filePath) {
            if (file_exists($filePath) && !unlink($filePath)) {
                Minz_Log::warning('RelateArticleFinder: failed to delete sqlite file: ' . $filePath);
            }
        }
    }

    public function saveEmbedding(int $entryId, string $contentHash, string $modelName, string $embeddingJson): void
    {
        $db = $this->getDb();
        $stmt = $db->prepare('
            INSERT INTO embeddings (entry_id, content_hash, model_name, embedding, updated_at)
            VALUES (:entry_id, :content_hash, :model_name, :embedding, :updated_at)
            ON CONFLICT(entry_id) DO UPDATE SET
                content_hash = excluded.content_hash,
                model_name   = excluded.model_name,
                embedding    = excluded.embedding,
                updated_at   = excluded.updated_at
        ');
        $stmt->execute([
            ':entry_id'     => $entryId,
            ':content_hash' => $contentHash,
            ':model_name'   => $modelName,
            ':embedding'    => $embeddingJson,
            ':updated_at'   => time(),
        ]);
    }

    public function getEmbedding(int $entryId): ?array
    {
        $stmt = $this->getDb()->prepare('SELECT * FROM embeddings WHERE entry_id = ?');
        $stmt->execute([$entryId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false ? $row : null;
    }

    public function getContentHash(int $entryId): ?string
    {
        $row = $this->getEmbedding($entryId);
        return $row ? $row['content_hash'] : null;
    }

    public function getAllEmbeddings(): array
    {
        $stmt = $this->getDb()->query('SELECT entry_id, embedding FROM embeddings');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getRecommendations(int $entryId, int $limit = 5): array
    {
        $stmt = $this->getDb()->prepare('
            SELECT related_entry_id, score, title, link, feed_name
            FROM recommendations
            WHERE entry_id = ?
            ORDER BY score DESC
            LIMIT ?
        ');
        $stmt->execute([$entryId, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function replaceRecommendations(int $entryId, array $rows): void
    {
        $db = $this->getDb();
        $db->beginTransaction();
        try {
            $del = $db->prepare('DELETE FROM recommendations WHERE entry_id = ?');
            $del->execute([$entryId]);
            $ins = $db->prepare('
                INSERT INTO recommendations (entry_id, related_entry_id, score, title, link, feed_name)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            foreach ($rows as $row) {
                $ins->execute([$entryId, $row['related_entry_id'], $row['score'], $row['title'] ?? '', $row['link'] ?? '', $row['feed_name'] ?? '']);
            }
            $db->commit();
        } catch (Exception $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public function clearAllEmbeddingsAndRecommendations(): void
    {
        $db = $this->getDb();
        $db->exec('DELETE FROM embeddings');
        $db->exec('DELETE FROM recommendations');
    }

    public function getEmbeddingStats(): array
    {
        try {
            $total = (int)FreshRSS_Factory::createEntryDao()->count();
        } catch (Throwable $e) {
            $total = 0;
        }
        try {
            $db = $this->getDb();
            $embedded = (int)$db->query('SELECT COUNT(*) FROM embeddings')->fetchColumn();
        } catch (Throwable $e) {
            $embedded = 0;
        }
        return [
            'embedded' => $embedded,
            'total'    => $total,
            'pending'  => max(0, $total - $embedded),
        ];
    }

    public function cleanupOrphans(array $activeEntryIds): void
    {
        if (empty($activeEntryIds)) {
            return;
        }
        $db = $this->getDb();
        $placeholders = implode(',', array_fill(0, count($activeEntryIds), '?'));
        $db->prepare("DELETE FROM embeddings WHERE entry_id NOT IN ($placeholders)")
           ->execute($activeEntryIds);
        $db->prepare("DELETE FROM recommendations WHERE entry_id NOT IN ($placeholders) OR related_entry_id NOT IN ($placeholders)")
           ->execute(array_merge($activeEntryIds, $activeEntryIds));
    }

    // -------------------------------------------------------------------------
    // Embedding compute helpers (Phase 3)
    // -------------------------------------------------------------------------

    public function prepareText(string $title, string $content): string
    {
        $text = $title . ' ' . strip_tags($content);
        return mb_substr($text, 0, 32000);
    }

    public function contentHash(string $title, string $content): string
    {
        return md5($title . $content);
    }

    /**
     * @return array|null Decoded JSON response or null on error
     */
    public function fetchEmbedding(string $baseUrl, string $apiKey, string $model, string $text): ?array
    {
        $payload = json_encode(['model' => $model, 'input' => $text]);
        $ch = curl_init(rtrim($baseUrl, '/'). '/embeddings');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_TIMEOUT        => 30,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            Minz_Log::warning(json_encode(['event' => 'curl_error', 'method' => 'fetchEmbedding']));
            return null;
        }
        $decoded = json_decode($response, true);
        if ($httpCode === 429) {
            return ['error' => 'rate_limited', 'http_code' => 429];
        }
        if ($httpCode !== 200 || !isset($decoded['data'][0]['embedding'])) {
            Minz_Log::warning(json_encode(['event' => 'api_error', 'method' => 'fetchEmbedding', 'http_code' => $httpCode]));
            return null;
        }
        return $decoded;
    }

    /**
     * @param array<int, array{id:int, text:string}> $items
     * @return array{deferred: bool, results: array<int, array{id:int, vec:array}>, error?: string}
     */
    private function fetchEmbeddingsBatch(string $baseUrl, string $apiKey, string $model, array $items, int $maxRetries = 3): array
    {
        if (empty($items)) {
            return ['deferred' => false, 'results' => []];
        }

        $payload = json_encode([
            'model' => $model,
            'input' => array_column($items, 'text'),
        ]);
        $payloadSize = strlen($payload);

        // Retry loop for transient network errors
        $attempt = 0;
        while ($attempt < $maxRetries) {
            $attempt++;

            $ch = curl_init(rtrim($baseUrl, '/') . '/embeddings');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $apiKey,
                ],
                CURLOPT_TIMEOUT        => 120,
            ]);
            $response  = curl_exec($ch);
            $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            // Handle curl errors (network/TLS issues)
            if ($response === false) {
                $isRetryable = strpos($curlError, 'SSL') !== false ||
                               strpos($curlError, 'TLS') !== false ||
                               strpos($curlError, 'timeout') !== false ||
                               strpos($curlError, 'Connection') !== false;

                if ($isRetryable && $attempt < $maxRetries) {
                    $backoff = pow(2, $attempt - 1); // 1s, 2s, 4s
                    Minz_Log::warning(json_encode([
                        'event' => 'curl_error_retry',
                        'method' => 'fetchEmbeddingsBatch',
                        'error' => $curlError,
                        'attempt' => $attempt,
                        'backoff_sec' => $backoff,
                        'payload_size' => $payloadSize,
                    ]));
                    sleep($backoff);
                    continue;
                }

                Minz_Log::warning(json_encode([
                    'event' => 'curl_error',
                    'method' => 'fetchEmbeddingsBatch',
                    'error' => $curlError,
                    'attempts' => $attempt,
                    'payload_size' => $payloadSize,
                ]));
                return ['deferred' => false, 'results' => [], 'error' => 'network'];
            }

            $decoded = json_decode($response, true);

            // Handle rate limiting
            if ($httpCode === 429) {
                return ['deferred' => true, 'results' => []];
            }

            // Handle payload too large - signal caller to reduce chunk size
            if ($httpCode === 413) {
                Minz_Log::warning(json_encode([
                    'event' => 'api_error_413',
                    'method' => 'fetchEmbeddingsBatch',
                    'http_code' => 413,
                    'item_count' => count($items),
                    'payload_size' => $payloadSize,
                ]));
                return ['deferred' => false, 'results' => [], 'error' => '413'];
            }

            // Handle other API errors
            if ($httpCode !== 200 || !isset($decoded['data']) || !is_array($decoded['data'])) {
                Minz_Log::warning(json_encode([
                    'event' => 'api_error',
                    'method' => 'fetchEmbeddingsBatch',
                    'http_code' => $httpCode,
                    'payload_size' => $payloadSize,
                ]));
                return ['deferred' => false, 'results' => [], 'error' => 'api'];
            }

            // Success - extract results
            $results = [];
            foreach ($items as $index => $item) {
                if (!isset($decoded['data'][$index]['embedding']) || !is_array($decoded['data'][$index]['embedding'])) {
                    continue;
                }
                $results[] = [
                    'id'  => (int)$item['id'],
                    'vec' => $decoded['data'][$index]['embedding'],
                ];
            }

            return ['deferred' => false, 'results' => $results];
        }

        // Should not reach here, but just in case
        return ['deferred' => false, 'results' => [], 'error' => 'max_retries'];
    }

    public function parseEmbeddingResponse(?array $response): ?array
    {
        if ($response === null || !isset($response['data'][0]['embedding'])) {
            return null;
        }
        $vec = $response['data'][0]['embedding'];
        if (!is_array($vec)) {
            return null;
        }
        return $vec;
    }

    public function cosineSimilarity(array $a, array $b): float
    {
        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        $len = count($a);
        for ($i = 0; $i < $len; $i++) {
            $dot   += $a[$i] * $b[$i];
            $normA += $a[$i] * $a[$i];
            $normB += $b[$i] * $b[$i];
        }
        $denom = sqrt($normA) * sqrt($normB);
        if ($denom == 0.0) {
            return 0.0;
        }
        return (float)($dot / $denom);
    }

    /**
     * Run one batch of embedding computation.
     *
     * @return array{processed: int, skipped: int, deferred: bool}
     */
    public function runBatch(string $baseUrl, string $apiKey, string $model, int $batchSize): array
    {
        $processed = 0;
        $skipped   = 0;
        $deferred  = false;

        // Fetch candidates across all feeds, newest first
        $entryDAO = FreshRSS_Factory::createEntryDao();
        $entries  = $entryDAO->listWhere('A', 0, FreshRSS_Entry::STATE_ALL, null, '0', '0', 'id', 'DESC', '0', [], $batchSize + 10000);

        $batch = [];
        foreach ($entries as $entry) {
            if (count($batch) >= $batchSize) {
                continue;
            }
            $id      = (int)$entry->id();
            $title   = $entry->title();
            $content = $entry->content();
            $hash    = $this->contentHash($title, $content);

            if ($this->getContentHash($id) === $hash) {
                $skipped++;
                continue;
            }

            $batch[] = [
                'id'   => $id,
                'hash' => $hash,
                'text' => $this->prepareText($title, $content),
            ];
        }

        unset($entries);
        Minz_Log::warning(json_encode(['event' => 'runBatch_candidates', 'batch_count' => count($batch), 'skipped' => $skipped]));

        if (empty($batch)) {
            return ['processed' => 0, 'skipped' => $skipped, 'deferred' => false];
        }

        // Dynamic chunking with adaptive size reduction on 413 errors
        $hashById     = [];
        $processedIds = [];
        foreach ($batch as $item) {
            $hashById[(int)$item['id']] = (string)$item['hash'];
        }

        // Process batch with dynamic chunk size adjustment
        $remainingBatch = $batch;
        $globalChunkIndex = 0;

        while (!empty($remainingBatch)) {
            // Start with chunk size 20, reduce on 413
            $chunkSize = 20;
            $chunkProcessed = false;

            while (!$chunkProcessed && $chunkSize >= 1) {
                $chunk = array_slice($remainingBatch, 0, $chunkSize);

                Minz_Log::warning(json_encode([
                    'event' => 'runBatch_chunk_attempt',
                    'chunk_index' => $globalChunkIndex,
                    'chunk_size' => $chunkSize,
                    'remaining' => count($remainingBatch),
                ]));

                $result = $this->fetchEmbeddingsBatch($baseUrl, $apiKey, $model, $chunk);

                // Handle rate limiting
                if (!empty($result['deferred'])) {
                    $deferred = true;
                    Minz_Log::warning(json_encode([
                        'event' => 'runBatch_rate_limited',
                        'chunk_index' => $globalChunkIndex,
                    ]));
                    break 2; // Exit both loops
                }

                // Handle 413 - reduce chunk size and retry
                if (isset($result['error']) && $result['error'] === '413') {
                    $chunkSize = max(1, intval($chunkSize / 2));
                    Minz_Log::warning(json_encode([
                        'event' => 'runBatch_413_retry',
                        'chunk_index' => $globalChunkIndex,
                        'new_chunk_size' => $chunkSize,
                    ]));
                    continue; // Retry with smaller chunk
                }

                // Handle other errors - try single items if chunk > 1
                if (empty($result['results']) && count($chunk) > 1 && !isset($result['error'])) {
                    Minz_Log::warning(json_encode([
                        'event' => 'runBatch_chunk_fallback',
                        'chunk_index' => $globalChunkIndex,
                        'fallback_count' => count($chunk),
                    ]));

                    // Try each item individually
                    $rows = [];
                    foreach ($chunk as $singleIndex => $singleItem) {
                        $singleResult = $this->fetchEmbeddingsBatch($baseUrl, $apiKey, $model, [$singleItem]);
                        if (!empty($singleResult['deferred'])) {
                            $deferred = true;
                            break 3; // Exit all loops
                        }
                        if (!empty($singleResult['results'])) {
                            $rows = array_merge($rows, $singleResult['results']);
                        }
                    }
                    $result['results'] = $rows;
                }

                // Success - process results
                $rows = $result['results'] ?? [];
                Minz_Log::warning(json_encode([
                    'event' => 'runBatch_chunk_success',
                    'chunk_index' => $globalChunkIndex,
                    'chunk_size' => count($chunk),
                    'result_count' => count($rows),
                ]));

                $chunkProcessed = true;
                $remainingBatch = array_slice($remainingBatch, count($chunk));
                $globalChunkIndex++;

                // Save embeddings from this chunk
                foreach ($rows as $row) {
                    $id  = (int)$row['id'];
                    $vec = is_array($row['vec']) ? $row['vec'] : null;
                    if ($vec === null || !isset($hashById[$id])) {
                        continue;
                    }
                    $this->saveEmbedding($id, $hashById[$id], $model, json_encode($vec));
                    $processedIds[] = $id;
                    $processed++;
                }
            }

            // If we couldn't process even with chunk_size=1, skip this chunk
            if (!$chunkProcessed) {
                Minz_Log::warning(json_encode([
                    'event' => 'runBatch_chunk_skip',
                    'chunk_index' => $globalChunkIndex,
                    'reason' => 'failed_at_size_1',
                ]));
                $remainingBatch = array_slice($remainingBatch, 1); // Skip first item
                $globalChunkIndex++;
            }
        }

        // Bulk recompute recommendations once after all embeddings saved (avoids O(n²) per-entry calls)
        if (!empty($processedIds)) {
            $this->recomputeRecommendationsBulk($processedIds);
        }

        Minz_Log::warning(json_encode(['event' => 'runBatch_done', 'processed' => $processed, 'skipped' => $skipped, 'deferred' => $deferred]));

        return ['processed' => $processed, 'skipped' => $skipped, 'deferred' => $deferred];
    }

    public function recomputeRecommendationsForEntry(int $targetId): void
    {
        $all = $this->getAllEmbeddings();
        if (count($all) < 2) {
            return;
        }

        // Build lookup map
        $vectors = [];
        foreach ($all as $row) {
            $vectors[(int)$row['entry_id']] = json_decode($row['embedding'], true);
        }

        $targetVec = $vectors[$targetId] ?? null;
        if ($targetVec === null) {
            return;
        }

        $scores = [];
        foreach ($vectors as $id => $vec) {
            if ($id === $targetId) {
                continue;
            }
            $scores[] = [
                'related_entry_id' => $id,
                'score'            => $this->cosineSimilarity($targetVec, $vec),
            ];
        }

        usort($scores, fn($a, $b) => $b['score'] <=> $a['score']);
        $topN = array_slice($scores, 0, 10); // store top 10; display limit applied at read time
        $this->replaceRecommendations($targetId, $topN);
    }

    public function recomputeRecommendationsBulk(array $targetIds): void
    {
        $db = $this->getDb();

        $count = (int)$db->query('SELECT COUNT(*) FROM embeddings')->fetchColumn();
        if ($count < 2) {
            return;
        }

        $entryDAO = FreshRSS_Factory::createEntryDao();
        $feedDAO  = FreshRSS_Factory::createFeedDao();

        // Process targets in small chunks to limit transient memory.
        $targetChunks = array_chunk($targetIds, 20);
        foreach ($targetChunks as $chunk) {
            $allTopN   = [];
            $neededIds = [];

            foreach ($chunk as $targetId) {
                $targetRow = $this->getEmbedding((int)$targetId);
                if ($targetRow === null) {
                    continue;
                }

                $targetVec = json_decode((string)$targetRow['embedding'], true);
                if (!is_array($targetVec) || empty($targetVec)) {
                    continue;
                }

                $topN = [];
                $minScore = null;
                $minIndex = null;

                $stmt = $db->query('SELECT entry_id, embedding FROM embeddings');
                while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                    $id = (int)$row['entry_id'];
                    if ($id === (int)$targetId) {
                        continue;
                    }

                    $vec = json_decode((string)$row['embedding'], true);
                    if (!is_array($vec) || empty($vec)) {
                        continue;
                    }

                    $score = $this->cosineSimilarity($targetVec, $vec);

                    if (count($topN) < 10) {
                        $topN[] = [
                            'related_entry_id' => $id,
                            'score'            => $score,
                        ];

                        $idx = count($topN) - 1;
                        if ($minScore === null || $score < $minScore) {
                            $minScore = $score;
                            $minIndex = $idx;
                        }
                    } elseif ($minScore !== null && $score > $minScore) {
                        $topN[$minIndex] = [
                            'related_entry_id' => $id,
                            'score'            => $score,
                        ];

                        $minScore = $topN[0]['score'];
                        $minIndex = 0;
                        foreach ($topN as $idx => $item) {
                            if ($item['score'] < $minScore) {
                                $minScore = $item['score'];
                                $minIndex = $idx;
                            }
                        }
                    }
                }
                $stmt->closeCursor();
                unset($stmt);

                usort($topN, fn($a, $b) => $b['score'] <=> $a['score']);
                $allTopN[$targetId] = $topN;
                foreach ($topN as $scoreRow) {
                    $neededIds[$scoreRow['related_entry_id']] = true;
                }

                unset($targetVec, $topN);
            }

            // Batch-fetch metadata for needed IDs
            $metaCache = [];
            if (!empty($neededIds)) {
                try {
                    foreach (array_keys($neededIds) as $eid) {
                        $relEntry = $entryDAO->searchById((int)$eid);
                        if ($relEntry !== null) {
                            $feed = $feedDAO->searchById($relEntry->feedId());
                            $metaCache[$eid] = [
                                'title'     => $relEntry->title() ?? '',
                                'link'      => $relEntry->link() ?? '',
                                'feed_name' => $feed ? ($feed->name() ?? '') : '',
                            ];
                        } else {
                            $metaCache[$eid] = ['title' => '', 'link' => '', 'feed_name' => ''];
                        }
                    }
                } catch (Throwable $e) {
                    // Metadata fetch failed — store empty strings
                }
            }

            // Save recommendations for this chunk
            foreach ($allTopN as $entryId => $topN) {
                foreach ($topN as &$scoreRow) {
                    $eid = $scoreRow['related_entry_id'];
                    $scoreRow['title']     = $metaCache[$eid]['title'] ?? '';
                    $scoreRow['link']      = $metaCache[$eid]['link'] ?? '';
                    $scoreRow['feed_name'] = $metaCache[$eid]['feed_name'] ?? '';
                }
                unset($scoreRow);
                $this->replaceRecommendations((int)$entryId, $topN);
            }

            unset($allTopN, $neededIds, $metaCache);
        }
    }

    // -------------------------------------------------------------------------
    // Related articles display (Phase 4)
    // -------------------------------------------------------------------------

    public function injectRelatedArticles(FreshRSS_Entry $entry): ?FreshRSS_Entry
    {
        $apiKey = FreshRSS_Context::$user_conf->attributeString('RelateArticleFinder_apiKey', '');
        if (empty($apiKey)) {
            return $entry;
        }

        try {
            $id    = (int)$entry->id();
            $limit = (int)FreshRSS_Context::$user_conf->attributeInt('RelateArticleFinder_recommendCount', 5);
            $recs  = $this->getRecommendations($id, $limit);

            if (empty($recs)) {
                return $entry;
            }

            $html = $this->buildRelatedHtml($recs);
            $entry->_content($entry->content() . $html);

            return $entry;
        } catch (Throwable $e) {
            Minz_Log::warning('RelateArticleFinder injectRelatedArticles degraded: ' . $e->getMessage());
            return $entry;
        }
    }

    private function buildRelatedHtml(array $recs): string
    {
        $items = '';
        foreach ($recs as $rec) {
            $title    = htmlspecialchars($rec['title'] ?? '');
            $link     = htmlspecialchars($rec['link'] ?? '');
            $feedName = htmlspecialchars($rec['feed_name'] ?? '');
            if ($title === '' || $link === '') {
                continue;
            }
            $items .= '<li class="relate-article-finder__item">'
                    . '<a href="' . $link . '" target="_blank" rel="noopener">' . $title . '</a>'
                    . ($feedName ? ' <span class="relate-article-finder__feed">— ' . $feedName . '</span>' : '')
                    . '</li>';
        }

        if ($items === '') {
            return '';
        }

        return '<div class="relate-article-finder">'
             . '<h4 class="relate-article-finder__title">' . _t('ext.RelateArticleFinder.related_articles') . '</h4>'
             . '<ul class="relate-article-finder__list">' . $items . '</ul>'
             . '</div>';
    }

    // -------------------------------------------------------------------------
    // Maintenance hook (Phase 7)
    // -------------------------------------------------------------------------

    public function maintenanceHook(): void
    {
        $apiKey = FreshRSS_Context::$user_conf->attributeString('RelateArticleFinder_apiKey', '');
        if (empty($apiKey)) {
            return;
        }

        try {
            $entryDAO  = FreshRSS_Factory::createEntryDao();
            $entries   = $entryDAO->listWhere('A', 0, FreshRSS_Entry::STATE_ALL, null, '0', '0', 'id', 'DESC', '0', [], 10000);
            $activeIds = [];

            foreach ($entries as $entry) {
                $activeIds[] = (int)$entry->id();
            }

            $this->cleanupOrphans($activeIds);
        } catch (Throwable $e) {
            Minz_Log::warning('RelateArticleFinder maintenanceHook degraded: ' . $e->getMessage());
        }
    }

}
