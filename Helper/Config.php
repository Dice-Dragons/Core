<?php

declare(strict_types=1);

namespace cv6\Core\Helper;

use XF\App;

use function array_key_exists;
use function is_array;
use function is_string;
use function trim;

/**
 * Central accessor for nested $config['cv6'][...] entries in src/config.php.
 */
class Config
{
    public static function get(string $key, mixed $default = null, ?App $app = null): mixed
    {
        $app = $app ?? \XF::app();
        $cv6Config = $app->config('cv6');
        if (is_array($cv6Config) && array_key_exists($key, $cv6Config)) {
            return $cv6Config[$key];
        }

        return $default;
    }

    public static function getString(string $key, string $default = '', ?App $app = null): string
    {
        $value = static::get($key, null, $app);
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        return $default;
    }
}
