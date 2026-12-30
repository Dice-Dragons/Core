<?php

declare(strict_types=1);

namespace cv6\Core\Service\Gemini;

use cv6\Core\Helper\Config as Cv6Config;
use cv6\Core\Helper\Logger;
use XF\App;
use XF\Service\AbstractService;

/**
 * Shared Google Gemini REST client (Interactions API) for cv6 add-ons.
 */
class Client extends AbstractService
{
    public const BASE_URL = 'https://generativelanguage.googleapis.com';
    public const DEFAULT_MODEL = 'gemini-4-hydrogen';
    public const DEFAULT_API_VERSION = 'v1beta';

    /** @var list<string> */
    public const ALLOWED_API_VERSIONS = ['v1', 'v1beta'];

    public function __construct(App $app)
    {
        parent::__construct($app);
    }

    /**
     * Resolves the active API key source: 'config', 'option', or 'none'.
     */
    public function getConfigSource(): string
    {
        if (Cv6Config::getString('GeminiApiKey', '', $this->app) !== '') {
            return 'config';
        }

        $optionKey = $this->app->options()->cv6GeminiApiKey ?? '';
        if (is_string($optionKey) && trim($optionKey) !== '') {
            return 'option';
        }

        return 'none';
    }

    public function isConfigured(?string $apiKeyOverride = null): bool
    {
        return $this->resolveApiKey($apiKeyOverride) !== '';
    }

    /**
     * Checks whether the given user (or current visitor) holds the master cv6Ai.useAi permission.
     */
    public function canUseAi(?\XF\Entity\User $visitor = null): bool
    {
        $user = $visitor ?? \XF::visitor();
        return $user->hasPermission('cv6Ai', 'useAi');
    }

    public function getDefaultModel(?string $override = null): string
    {
        $candidate = is_string($override) ? trim($override) : '';
        if ($candidate !== '') {
            return $candidate;
        }

        $optionModel = $this->app->options()->cv6GeminiDefaultModel ?? '';
        if (is_string($optionModel) && trim($optionModel) !== '') {
            return trim($optionModel);
        }

        return self::DEFAULT_MODEL;
    }

    public function getApiVersion(?string $override = null): string
    {
        $candidate = is_string($override) ? trim($override) : '';
        if ($candidate !== '' && in_array($candidate, self::ALLOWED_API_VERSIONS, true)) {
            return $candidate;
        }

        $optionVersion = $this->app->options()->cv6GeminiApiVersion ?? '';
        if (is_string($optionVersion) && in_array(trim($optionVersion), self::ALLOWED_API_VERSIONS, true)) {
            return trim($optionVersion);
        }

        return self::DEFAULT_API_VERSION;
    }

    public function resolveApiKey(?string $apiKeyOverride = null): string
    {
        $explicit = is_string($apiKeyOverride) ? trim($apiKeyOverride) : '';
        if ($explicit !== '') {
            return $explicit;
        }

        $configKey = Cv6Config::getString('GeminiApiKey', '', $this->app);
        if ($configKey !== '') {
            return $configKey;
        }

        $optionKey = $this->app->options()->cv6GeminiApiKey ?? '';
        if (is_string($optionKey) && trim($optionKey) !== '') {
            return trim($optionKey);
        }

        return '';
    }

    /**
     * Validates a Gemini model identifier.
     */
    public function isValidModelId(string $model): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9._-]{1,127}$/i', trim($model));
    }

    /**
     * Calls POST /{apiVersion}/interactions on the Gemini REST API.
     *
     * @param string|array<int, array<string, mixed>> $input
     * @param array<string, mixed> $options
     *
     * @return array{
     *     ok: bool,
     *     status: int,
     *     model: string,
     *     api_version: string,
     *     text: string,
     *     data: array<string, mixed>,
     *     error: string,
     *     error_code: string,
     *     latency_ms: int
     * }
     */
    public function createInteraction(string|array $input, array $options = []): array
    {
        $apiKey = $this->resolveApiKey(isset($options['api_key']) && is_string($options['api_key']) ? $options['api_key'] : null);
        $model = $this->getDefaultModel(isset($options['model']) && is_string($options['model']) ? $options['model'] : null);
        $apiVersion = $this->getApiVersion(isset($options['api_version']) && is_string($options['api_version']) ? $options['api_version'] : null);

        if ($apiKey === '') {
            return $this->buildErrorResult(0, $model, $apiVersion, 'missing_key', \XF::phrase('cv6_core_gemini_test_missing_key')->render('raw'), 0);
        }

        if (!$this->isValidModelId($model)) {
            return $this->buildErrorResult(0, $model, $apiVersion, 'invalid_model', \XF::phrase('cv6_core_gemini_invalid_model')->render('raw'), 0);
        }

        $payload = [
            'model' => $model,
            'input' => $input,
        ];

        $passthroughKeys = [
            'system_instruction',
            'generation_config',
            'response_format',
            'response_modalities',
            'tools',
            'store',
            'previous_interaction_id',
            'background',
        ];
        foreach ($passthroughKeys as $key) {
            if (array_key_exists($key, $options)) {
                $payload[$key] = $options[$key];
            }
        }

        $timeout = isset($options['timeout']) ? (int) $options['timeout'] : 30;
        $timeout = max(5, min(300, $timeout));

        $url = self::BASE_URL . '/' . $apiVersion . '/interactions';
        $startedAt = microtime(true);

        try {
            $response = $this->app->http()->client()->post($url, [
                'headers' => [
                    'x-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ],
                'json' => $payload,
                'timeout' => $timeout,
                'connect_timeout' => 10,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
            $message = $this->sanitizeError($e->getMessage(), $apiKey);
            Logger::warning('cv6-gemini', 'Gemini network error ({model}, {api_version}, {latency_ms}ms): {error}', [
                'model' => $model,
                'api_version' => $apiVersion,
                'latency_ms' => $latencyMs,
                'error' => $message,
            ]);
            return $this->buildErrorResult(0, $model, $apiVersion, 'network_error', $message, $latencyMs);
        }

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
        $status = (int) $response->getStatusCode();
        $rawBody = (string) $response->getBody();
        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded)) {
            $decoded = [];
        }

        if ($status < 200 || $status >= 300) {
            $errorMsg = $this->extractApiErrorMessage($decoded, $rawBody);
            $errorMsg = $this->sanitizeError($errorMsg, $apiKey);
            $logLevel = $status >= 500 ? Logger::LEVEL_ERROR : Logger::LEVEL_WARNING;
            Logger::log($logLevel, 'cv6-gemini', 'Gemini API error HTTP {status} ({model}, {api_version}, {latency_ms}ms): {error}', [
                'status' => $status,
                'model' => $model,
                'api_version' => $apiVersion,
                'latency_ms' => $latencyMs,
                'error' => $errorMsg,
            ]);
            return $this->buildErrorResult($status, $model, $apiVersion, 'api_error', $errorMsg, $latencyMs, $decoded);
        }

        if ($decoded === []) {
            Logger::error('cv6-gemini', 'Gemini returned empty or invalid JSON response (HTTP {status}, {model}, {api_version})', [
                'status' => $status,
                'model' => $model,
                'api_version' => $apiVersion,
                'latency_ms' => $latencyMs,
            ]);
            return $this->buildErrorResult(
                $status,
                $model,
                $apiVersion,
                'invalid_response',
                \XF::phrase('cv6_core_gemini_test_invalid_response')->render('raw'),
                $latencyMs
            );
        }

        $resolvedModel = (isset($decoded['model']) && is_string($decoded['model']) && $decoded['model'] !== '')
            ? $decoded['model']
            : $model;

        Logger::debug('cv6-gemini', 'Gemini interaction succeeded ({model}, {api_version}, {latency_ms}ms)', [
            'model' => $resolvedModel,
            'api_version' => $apiVersion,
            'latency_ms' => $latencyMs,
        ]);

        return [
            'ok' => true,
            'status' => $status,
            'model' => $resolvedModel,
            'api_version' => $apiVersion,
            'text' => $this->extractOutputText($decoded),
            'data' => $decoded,
            'error' => '',
            'error_code' => '',
            'latency_ms' => $latencyMs,
        ];
    }

    /**
     * Runs a minimal connectivity & model check without storing conversation state.
     *
     * @return array{
     *     ok: bool,
     *     status: int,
     *     model: string,
     *     api_version: string,
     *     source: string,
     *     reply: string,
     *     error: string,
     *     error_code: string,
     *     latency_ms: int
     * }
     */
    public function testConnection(
        ?string $apiKeyOverride = null,
        ?string $modelOverride = null,
        ?string $apiVersionOverride = null
    ): array {
        $hasOverride = is_string($apiKeyOverride) && trim($apiKeyOverride) !== '';
        $source = $hasOverride ? 'input' : $this->getConfigSource();

        $result = $this->createInteraction('Reply with exactly: OK', [
            'api_key' => $apiKeyOverride,
            'model' => $modelOverride,
            'api_version' => $apiVersionOverride,
            'store' => false,
            'timeout' => 20,
        ]);

        $reply = trim($result['text']);
        if (mb_strlen($reply) > 120) {
            $reply = mb_substr($reply, 0, 120) . '...';
        }

        return [
            'ok' => $result['ok'],
            'status' => $result['status'],
            'model' => $result['model'],
            'api_version' => $result['api_version'],
            'source' => $source,
            'reply' => $reply,
            'error' => $result['error'],
            'error_code' => $result['error_code'],
            'latency_ms' => $result['latency_ms'],
        ];
    }

    /**
     * Extracts trailing model_output text parts from an Interactions REST response.
     *
     * @param array<string, mixed> $response
     */
    public function extractOutputText(array $response): string
    {
        if (isset($response['output_text']) && is_string($response['output_text'])) {
            return $response['output_text'];
        }

        $steps = $response['steps'] ?? null;
        if (!is_array($steps)) {
            return '';
        }

        $chunks = [];
        for ($i = count($steps) - 1; $i >= 0; $i--) {
            $step = $steps[$i];
            if (!is_array($step)) {
                continue;
            }
            if (($step['type'] ?? '') !== 'model_output') {
                if ($chunks !== []) {
                    break;
                }
                continue;
            }

            $stepTexts = [];
            $content = $step['content'] ?? null;
            if (is_array($content)) {
                foreach ($content as $item) {
                    if (is_array($item) && ($item['type'] ?? '') === 'text' && isset($item['text']) && is_string($item['text'])) {
                        $stepTexts[] = $item['text'];
                    }
                }
            }

            if ($stepTexts !== []) {
                array_unshift($chunks, implode('', $stepTexts));
            }
        }

        return implode('', $chunks);
    }

    /**
     * @param array<string, mixed> $decoded
     */
    protected function extractApiErrorMessage(array $decoded, string $rawBody): string
    {
        if (isset($decoded['error']['message']) && is_string($decoded['error']['message'])) {
            return $decoded['error']['message'];
        }
        if (isset($decoded[0]['error']['message']) && is_string($decoded[0]['error']['message'])) {
            return $decoded[0]['error']['message'];
        }
        if (isset($decoded['message']) && is_string($decoded['message'])) {
            return $decoded['message'];
        }
        if (isset($decoded[0]['message']) && is_string($decoded[0]['message'])) {
            return $decoded[0]['message'];
        }

        $trimmed = trim(strip_tags($rawBody));
        if ($trimmed !== '') {
            return mb_strlen($trimmed) > 300 ? mb_substr($trimmed, 0, 300) . '...' : $trimmed;
        }

        return \XF::phrase('cv6_core_gemini_test_invalid_response')->render('raw');
    }

    protected function sanitizeError(string $message, string $apiKey): string
    {
        $clean = trim($message);
        if ($apiKey !== '') {
            $clean = str_replace($apiKey, '[REDACTED]', $clean);
        }
        if (mb_strlen($clean) > 400) {
            $clean = mb_substr($clean, 0, 400) . '...';
        }
        return $clean;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{
     *     ok: bool,
     *     status: int,
     *     model: string,
     *     api_version: string,
     *     text: string,
     *     data: array<string, mixed>,
     *     error: string,
     *     error_code: string,
     *     latency_ms: int
     * }
     */
    protected function buildErrorResult(
        int $status,
        string $model,
        string $apiVersion,
        string $errorCode,
        string $error,
        int $latencyMs,
        array $data = []
    ): array {
        return [
            'ok' => false,
            'status' => $status,
            'model' => $model,
            'api_version' => $apiVersion,
            'text' => '',
            'data' => $data,
            'error' => $error,
            'error_code' => $errorCode,
            'latency_ms' => $latencyMs,
        ];
    }
}
