<?php

declare(strict_types=1);

namespace cv6\Core\Option;

use cv6\Core\Service\Gemini\Client as GeminiClient;
use XF\Entity\Option;
use XF\Option\AbstractOption;

class Gemini extends AbstractOption
{
    /**
     * Renders the Gemini API key option with config.php override detection.
     *
     * @param array<string, mixed> $htmlParams
     */
    public static function renderApiKey(Option $option, array $htmlParams): string
    {
        /** @var GeminiClient $client */
        $client = \XF::app()->service(GeminiClient::class);

        return static::getTemplate('admin:cv6_options_template_gemini_key', $option, $htmlParams, [
            'hasConfigOverride' => ($client->getConfigSource() === 'config'),
        ]);
    }

    /**
     * Renders the Gemini connector test option row with current credential source status.
     *
     * @param array<string, mixed> $htmlParams
     */
    public static function renderConnectorTest(Option $option, array $htmlParams): string
    {
        /** @var GeminiClient $client */
        $client = \XF::app()->service(GeminiClient::class);

        return static::getTemplate('admin:cv6_options_template_gemini_test', $option, $htmlParams, [
            'configSource' => $client->getConfigSource(),
        ]);
    }

    /**
     * @param string|null $value
     */
    public static function verifyApiKey(&$value, Option $option): bool
    {
        if ($option->isInsert()) {
            return true;
        }

        $value = trim((string) $value);
        return true;
    }

    /**
     * @param string|null $value
     */
    public static function verifyModel(&$value, Option $option): bool
    {
        if ($option->isInsert()) {
            return true;
        }

        $value = trim((string) $value);
        if ($value === '') {
            $value = (string) ($option->default_value ?: GeminiClient::DEFAULT_MODEL);
            return true;
        }

        if (!preg_match('/^[a-z0-9][a-z0-9._-]{1,127}$/i', $value)) {
            $option->error(\XF::phrase('cv6_core_gemini_invalid_model'), $option->option_id);
            return false;
        }

        return true;
    }

    /**
     * @param string|null $value
     */
    public static function verifyApiVersion(&$value, Option $option): bool
    {
        if ($option->isInsert()) {
            return true;
        }

        $value = trim((string) $value);
        if (!in_array($value, GeminiClient::ALLOWED_API_VERSIONS, true)) {
            $value = GeminiClient::DEFAULT_API_VERSION;
        }

        return true;
    }
}
