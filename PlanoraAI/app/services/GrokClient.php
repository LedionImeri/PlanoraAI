<?php
declare(strict_types=1);

/**
 * Minimal xAI Grok API client (OpenAI-compatible Chat Completions) using PHP cURL.
 * The API key never leaves the server.
 */
final class GrokClient
{
    private string $apiKey;
    private string $baseUrl;
    private string $model;

    public function __construct(?string $apiKey = null, ?string $model = null)
    {
        $this->apiKey  = trim((string) ($apiKey ?? config('grok.api_key')));
        $this->baseUrl = rtrim((string) config('grok.base_url'), '/');
        $this->model   = $model ?? self::resolvedModel();
    }

    public static function isConfigured(): bool
    {
        $k = trim((string) config('grok.api_key'));
        return $k !== '' && !str_contains($k, 'REPLACE_WITH');
    }

    public function model(): string
    {
        return $this->model;
    }

    /**
     * @param array<int,array{role:string,content:string}> $messages
     * @return array{content:string, model:string, usage:array, duration_ms:int}
     */
    public function chat(array $messages, array $options = []): array
    {
        if ($this->apiKey === '' || str_contains($this->apiKey, 'REPLACE_WITH')) {
            throw new GrokException('Missing API key', 0, 'The Grok API key is not configured. Add it to app/config/config.local.php.');
        }
        $payload = [
            'model'       => $this->model,
            'messages'    => $messages,
            'temperature' => $options['temperature'] ?? (float) config('grok.temperature'),
            'max_tokens'  => $options['max_tokens'] ?? (int) config('grok.max_tokens'),
            'stream'      => false,
        ];
        if (!empty($options['json'])) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $tried = [];
        $attempt = 0;
        while (true) {
            $attempt++;
            $tried[] = $payload['model'];
            try {
                $res = $this->request('POST', '/chat/completions', $payload);
            } catch (GrokException $e) {
                // Configured model unknown for this key → try the next one.
                if ($this->isModelError($e) && ($next = $this->nextModel($tried)) !== null) {
                    app_log('warning', 'Grok model unavailable, falling back', ['from' => $payload['model'], 'to' => $next]);
                    $payload['model'] = $next;
                    continue;
                }
                // Transient failures: one retry with a short back-off.
                $transient = $e->httpStatus === 0 || $e->httpStatus >= 500 || ($e->httpStatus === 429 && ($e->retryAfter ?? 99) <= 5);
                if ($transient && $attempt < 3) {
                    usleep((int) (($e->retryAfter ?? $attempt) * 1_000_000));
                    continue;
                }
                throw $e;
            }

            $content = $res['body']['choices'][0]['message']['content'] ?? null;
            if (!is_string($content) || trim($content) === '') {
                throw new GrokException('Empty completion', $res['status'], 'Grok returned an empty answer. Please try again.');
            }
            if ($payload['model'] !== $this->model) {
                self::rememberModel($payload['model']);
                $this->model = $payload['model'];
            }
            return [
                'content'     => $content,
                'model'       => (string) ($res['body']['model'] ?? $payload['model']),
                'usage'       => (array) ($res['body']['usage'] ?? []),
                'duration_ms' => $res['duration_ms'],
            ];
        }
    }

    /** Model ids available to this API key. */
    public function listModels(): array
    {
        $res = $this->request('GET', '/models');
        return array_values(array_filter(array_map(static fn($m) => $m['id'] ?? null, $res['body']['data'] ?? [])));
    }

    /**
     * @return array{status:int, body:array, duration_ms:int}
     */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $ch = curl_init($this->baseUrl . $path);
        $headers = [];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => (int) config('grok.timeout'),
            CURLOPT_SSL_VERIFYPEER => (bool) config('grok.verify_ssl'),
            CURLOPT_SSL_VERIFYHOST => config('grok.verify_ssl') ? 2 : 0,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ];
        if (($ca = (string) config('grok.ca_bundle')) !== '' && is_file($ca)) {
            $opts[CURLOPT_CAINFO] = $ca;
        }
        if ($payload !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE);
        }
        curl_setopt_array($ch, $opts);

        $t0 = microtime(true);
        $raw = curl_exec($ch);
        $ms = (int) round((microtime(true) - $t0) * 1000);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        unset($ch); // handle is freed automatically (curl_close() is deprecated in PHP 8.5)

        if ($raw === false || $errno) {
            $hint = in_array($errno, [CURLE_SSL_CACERT, 60, 77], true)
                ? 'SSL certificate check failed. Set grok.ca_bundle to a cacert.pem file (see README).'
                : 'Could not reach the Grok API. Check your internet connection.';
            if ($errno === CURLE_OPERATION_TIMEDOUT) {
                $hint = 'The Grok API took too long to answer. Please try again.';
            }
            throw new GrokException("cURL error $errno: $err", 0, $hint);
        }

        $body = json_decode((string) $raw, true);
        if (!is_array($body)) {
            $body = [];
        }
        if ($status >= 400) {
            $apiMsg = is_string($body['error'] ?? null) ? $body['error'] : (string) ($body['error']['message'] ?? $body['message'] ?? substr((string) $raw, 0, 300));
            $retryAfter = isset($headers['retry-after']) ? (int) $headers['retry-after'] : null;
            $user = match (true) {
                $status === 400 && stripos($apiMsg, 'api key') !== false => 'The Grok API key was rejected. Check the key in app/config/config.local.php.',
                $status === 400 =>'Grok rejected the request: ' . mb_substr($apiMsg, 0, 160),
                $status === 401, $status === 403 => 'The Grok API key was rejected. Check the key in app/config/config.local.php and your xAI account credits.',
                $status === 404 => 'The configured Grok model was not found.',
                $status === 429 => 'Grok rate limit reached. Please wait ' . ($retryAfter ? "$retryAfter seconds" : 'a moment') . ' and try again.',
                default         => 'The Grok service returned an error (' . $status . '). Please try again shortly.',
            };
            throw new GrokException("HTTP $status: $apiMsg", $status, $user, $retryAfter);
        }
        return ['status' => $status, 'body' => $body, 'duration_ms' => $ms];
    }

    private function isModelError(GrokException $e): bool
    {
        return $e->httpStatus === 404
            || (in_array($e->httpStatus, [400, 422], true) && preg_match('/model/i', $e->getMessage()) && preg_match('/not (found|exist|available)|does not exist|invalid|unknown|deprecated/i', $e->getMessage()));
    }

    private function nextModel(array $tried): ?string
    {
        foreach ((array) config('grok.fallback_models') as $m) {
            if (!in_array($m, $tried, true)) {
                return $m;
            }
        }
        // Last resort: ask the API which models this key can use.
        try {
            foreach ($this->listModels() as $id) {
                if (str_starts_with($id, 'grok') && !preg_match('/image|vision|video|imagine|embed/i', $id) && !in_array($id, $tried, true)) {
                    return $id;
                }
            }
        } catch (GrokException) {
        }
        return null;
    }

    private static function cacheFile(): string
    {
        return APP_ROOT . '/storage/cache/grok_model.json';
    }

    /** Model actually working for this key (remembered after a fallback). */
    private static function resolvedModel(): string
    {
        $configured = (string) config('grok.model');
        $file = self::cacheFile();
        if (is_file($file)) {
            $c = json_decode((string) file_get_contents($file), true);
            if (($c['configured'] ?? null) === $configured && !empty($c['model'])) {
                return (string) $c['model'];
            }
        }
        return $configured;
    }

    private static function rememberModel(string $model): void
    {
        @mkdir(dirname(self::cacheFile()), 0775, true);
        @file_put_contents(self::cacheFile(), json_encode(['configured' => config('grok.model'), 'model' => $model, 'at' => date('c')]));
    }
}
