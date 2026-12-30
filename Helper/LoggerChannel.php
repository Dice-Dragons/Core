<?php

declare(strict_types=1);

namespace cv6\Core\Helper;

/**
 * Immutable channel-scoped logger proxy returned by `Logger::channel('cv6-<slug>')`.
 */
class LoggerChannel
{
    private readonly string $channel;

    public function __construct(string $channel)
    {
        $this->channel = Logger::normalizeChannel($channel);
    }

    public function getChannel(): string
    {
        return $this->channel;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function debug(string $message, array $context = []): void
    {
        Logger::debug($this->channel, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void
    {
        Logger::info($this->channel, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function notice(string $message, array $context = []): void
    {
        Logger::notice($this->channel, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        Logger::warning($this->channel, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void
    {
        Logger::error($this->channel, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function critical(string $message, array $context = []): void
    {
        Logger::critical($this->channel, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function log(string $level, string $message, array $context = []): void
    {
        Logger::log($level, $this->channel, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function exception(\Throwable $e, string $message = '', array $context = [], bool $rollback = false): void
    {
        Logger::exception($this->channel, $e, $message, $context, $rollback);
    }
}
