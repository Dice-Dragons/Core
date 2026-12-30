<?php

declare(strict_types=1);

namespace cv6\Core\Helper;

use cv6\Core\Helper\Config as Cv6Config;
use XF\App;

use function get_class;
use function in_array;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_object;
use function is_string;
use function json_encode;
use function mb_strlen;
use function mb_substr;
use function method_exists;
use function preg_match;
use function preg_replace;
use function str_starts_with;
use function strtolower;
use function strtr;
use function trim;

/**
 * Dual-compatible PSR-3-style structured logger for cv6 add-ons.
 *
 * - On XenForo 2.4+ (`method_exists(\XF::class, 'logger')`), delegates directly to
 *   XenForo's native Monolog application logger (`\XF::logger()->channel($channel)`).
 * - On XenForo 2.3, degrades cleanly: `debug`/`info`/`notice` are no-ops, while
 *   `error`/`critical` (and optionally `warning` when `$config['cv6']['logLevel'] = 'warning'`)
 *   interpolate PSR-3 `{placeholder}` context safely (with sensitive key redaction) and log
 *   via `\XF::logError()`; `exception()` delegates to `\XF::logException()`.
 *
 * Standardized channel naming convention: `cv6-<slug>` (e.g. `cv6-core`, `cv6-gemini`,
 * `cv6-social-poster`, `cv6-sumup`, `cv6-license`, `cv6-char-edit`).
 */
class Logger
{
    public const DEFAULT_CHANNEL = 'cv6-core';

    public const LEVEL_DEBUG = 'debug';
    public const LEVEL_INFO = 'info';
    public const LEVEL_NOTICE = 'notice';
    public const LEVEL_WARNING = 'warning';
    public const LEVEL_ERROR = 'error';
    public const LEVEL_CRITICAL = 'critical';

    /** @var array<string, int> */
    protected const LEVEL_WEIGHTS = [
        self::LEVEL_DEBUG => 100,
        self::LEVEL_INFO => 200,
        self::LEVEL_NOTICE => 250,
        self::LEVEL_WARNING => 300,
        self::LEVEL_ERROR => 400,
        self::LEVEL_CRITICAL => 500,
        'none' => 999,
    ];

    protected const SENSITIVE_KEY_REGEX = '/api[_-]?key|token|secret|password|passwd|pwd|authorization|auth[_-]?header|cookie|credential|private[_-]?key|access[_-]?key|bearer|signature/i';

    protected const MAX_SANITIZE_DEPTH = 5;
    protected const MAX_INTERPOLATED_VALUE_LENGTH = 256;

    /**
     * Returns a scoped channel proxy for repeated logging within a service, job, or controller.
     */
    public static function channel(string $channel): LoggerChannel
    {
        return new LoggerChannel(static::normalizeChannel($channel));
    }

    /**
     * Returns true when running on XenForo 2.4+ with native Monolog application logging.
     */
    public static function hasNativeLogger(): bool
    {
        return method_exists(\XF::class, 'logger');
    }

    /**
     * Normalizes a channel name to the standardized `cv6-<slug>` format.
     */
    public static function normalizeChannel(string $channel): string
    {
        $slug = strtolower(trim($channel));
        $slug = (string) preg_replace('/[\s_\/]+/', '-', $slug);
        $slug = (string) preg_replace('/[^a-z0-9-]+/', '', $slug);
        $slug = (string) preg_replace('/-+/', '-', $slug);
        $slug = trim($slug, '-');

        if ($slug === '' || $slug === 'cv6') {
            return self::DEFAULT_CHANNEL;
        }

        if (!str_starts_with($slug, 'cv6-')) {
            $slug = 'cv6-' . $slug;
        }

        return $slug;
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function debug(string $channel, string $message, array $context = []): void
    {
        static::log(self::LEVEL_DEBUG, $channel, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function info(string $channel, string $message, array $context = []): void
    {
        static::log(self::LEVEL_INFO, $channel, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function notice(string $channel, string $message, array $context = []): void
    {
        static::log(self::LEVEL_NOTICE, $channel, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function warning(string $channel, string $message, array $context = []): void
    {
        static::log(self::LEVEL_WARNING, $channel, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function error(string $channel, string $message, array $context = []): void
    {
        static::log(self::LEVEL_ERROR, $channel, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function critical(string $channel, string $message, array $context = []): void
    {
        static::log(self::LEVEL_CRITICAL, $channel, $message, $context);
    }

    /**
     * Logs a message at the given PSR-3 level to the normalized `cv6-<slug>` channel.
     *
     * @param array<string, mixed> $context
     */
    public static function log(string $level, string $channel, string $message, array $context = []): void
    {
        $normalizedLevel = strtolower(trim($level));
        if (!isset(self::LEVEL_WEIGHTS[$normalizedLevel]) || $normalizedLevel === 'none') {
            $normalizedLevel = self::LEVEL_ERROR;
        }

        $normalizedChannel = static::normalizeChannel($channel);

        if (static::hasNativeLogger()) {
            $cleanMessage = static::scrubSecretStrings($message);
            $safeContext = static::sanitizeContext($context);
            if (static::dispatchNative($normalizedLevel, $normalizedChannel, $cleanMessage, $safeContext)) {
                return;
            }
        }

        if (!static::shouldLogOnFallback($normalizedLevel)) {
            return;
        }

        $formatted = static::formatFallbackMessage($normalizedLevel, $normalizedChannel, $message, $context);
        \XF::logError($formatted);
    }

    /**
     * Logs a Throwable exception to the given channel.
     *
     * - XF 2.4+: delegates to `\XF::logger()->channel($channel)->error(..., ['exception' => $e] + $context)`.
     * - XF 2.3: delegates to `\XF::logException($e, $rollback, "[{$channel}] ...")`.
     *
     * @param array<string, mixed> $context
     */
    public static function exception(
        string $channel,
        \Throwable $e,
        string $message = '',
        array $context = [],
        bool $rollback = false
    ): void {
        $normalizedChannel = static::normalizeChannel($channel);

        if (static::hasNativeLogger()) {
            $safeContext = static::sanitizeContext($context);
            $safeContext['exception'] = $e;
            $resolvedMessage = static::scrubSecretStrings(trim($message) !== '' ? $message : $e->getMessage());

            if (static::dispatchNative(self::LEVEL_ERROR, $normalizedChannel, $resolvedMessage, $safeContext)) {
                return;
            }
        }

        $prefix = "[{$normalizedChannel}] ";
        if (trim($message) !== '') {
            $prefix .= static::interpolate($message, $context) . ' - ';
        }

        \XF::logException($e, $rollback, $prefix);
    }

    /**
     * Recursively redacts sensitive keys and known secret patterns from a context array.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public static function sanitizeContext(array $context, int $depth = 0): array
    {
        if ($depth >= self::MAX_SANITIZE_DEPTH) {
            return ['_truncated' => true];
        }

        $sanitized = [];
        foreach ($context as $key => $value) {
            $keyStr = (string) $key;

            if ($keyStr === 'exception' && $depth === 0 && $value instanceof \Throwable) {
                $sanitized[$key] = $value;
                continue;
            }

            if (preg_match(self::SENSITIVE_KEY_REGEX, $keyStr)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = static::sanitizeContext($value, $depth + 1);
            } elseif (is_string($value)) {
                $sanitized[$key] = static::scrubSecretStrings($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    /**
     * Interpolates PSR-3 `{key}` placeholders using redacted context values.
     *
     * @param array<string, mixed> $context
     */
    public static function interpolate(string $message, array $context = []): string
    {
        $cleanMessage = static::scrubSecretStrings($message);
        if ($context === []) {
            return $cleanMessage;
        }

        $safeContext = static::sanitizeContext($context);
        $replace = [];

        foreach ($safeContext as $key => $value) {
            $replace['{' . $key . '}'] = static::stringifyContextValue($value);
        }

        return strtr($cleanMessage, $replace);
    }

    /**
     * Formats a log line for the XenForo 2.3 `\XF::logError()` fallback.
     *
     * @param array<string, mixed> $context
     */
    public static function formatFallbackMessage(
        string $level,
        string $channel,
        string $message,
        array $context = []
    ): string {
        $normalizedChannel = static::normalizeChannel($channel);
        $normalizedLevel = strtolower(trim($level));
        $interpolated = static::interpolate($message, $context);

        return "[{$normalizedChannel}] [{$normalizedLevel}] {$interpolated}";
    }

    /**
     * Determines whether a level should be written to `\XF::logError()` on XenForo 2.3.
     *
     * `debug`, `info`, and `notice` are always no-ops on XF 2.3 to avoid `xf_error_log` overhead.
     * Default threshold is `error`; admins may set `$config['cv6']['logLevel'] = 'warning'` (or
     * `'critical'` / `'none'`) in `src/config.php` to tune XF 2.3 fallback verbosity.
     */
    public static function shouldLogOnFallback(string $level, ?App $app = null): bool
    {
        $normalizedLevel = strtolower(trim($level));
        $weight = self::LEVEL_WEIGHTS[$normalizedLevel] ?? 0;

        if ($weight < self::LEVEL_WEIGHTS[self::LEVEL_WARNING]) {
            return false;
        }

        $minLevel = self::LEVEL_ERROR;
        try {
            $configured = strtolower(Cv6Config::getString('logLevel', self::LEVEL_ERROR, $app));
            if (in_array($configured, [self::LEVEL_WARNING, self::LEVEL_ERROR, self::LEVEL_CRITICAL, 'none'], true)) {
                $minLevel = $configured;
            }
        } catch (\Throwable $e) {
            // Keep safe default when app/config is not bootstrapped
        }

        return $weight >= self::LEVEL_WEIGHTS[$minLevel];
    }

    /**
     * @param array<string, mixed> $context
     */
    protected static function dispatchNative(string $level, string $channel, string $message, array $context): bool
    {
        try {
            $loggerFactory = \XF::logger();
            if (!is_object($loggerFactory) || !method_exists($loggerFactory, 'channel')) {
                return false;
            }

            $channelLogger = $loggerFactory->channel($channel);
            if (!is_object($channelLogger)) {
                return false;
            }

            if (method_exists($channelLogger, $level)) {
                $channelLogger->{$level}($message, $context);
                return true;
            }

            if (method_exists($channelLogger, 'log')) {
                $channelLogger->log($level, $message, $context);
                return true;
            }
        } catch (\Throwable $e) {
            // Fall back safely without crashing the request
        }

        return false;
    }

    protected static function scrubSecretStrings(string $value): string
    {
        // Google API keys (AIza...)
        $value = (string) preg_replace('/AIza[0-9A-Za-z_-]{20,}/', '[REDACTED]', $value);
        // Bearer tokens
        $value = (string) preg_replace('/(Bearer\s+)[0-9A-Za-z._~+\/-]+=*/i', '$1[REDACTED]', $value);

        return $value;
    }

    protected static function stringifyContextValue(mixed $value): string
    {
        if (is_string($value)) {
            $str = $value;
        } elseif (is_int($value) || is_float($value)) {
            $str = (string) $value;
        } elseif (is_bool($value)) {
            $str = $value ? 'true' : 'false';
        } elseif ($value === null) {
            $str = 'null';
        } elseif ($value instanceof \Throwable) {
            $str = get_class($value) . ': ' . static::scrubSecretStrings($value->getMessage());
        } elseif (is_object($value) && method_exists($value, '__toString')) {
            $str = static::scrubSecretStrings((string) $value);
        } elseif (is_array($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $str = is_string($encoded) ? $encoded : '[array]';
        } elseif (is_object($value)) {
            $str = '[' . get_class($value) . ']';
        } else {
            $str = '[value]';
        }

        if (mb_strlen($str) > self::MAX_INTERPOLATED_VALUE_LENGTH) {
            $str = mb_substr($str, 0, self::MAX_INTERPOLATED_VALUE_LENGTH) . '...';
        }

        return $str;
    }
}
