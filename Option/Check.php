<?php

namespace cv6\Core\Option;

use XF\Option\AbstractOption;
use XF\Entity\Option;
use XF\Repository\IconRepository;
use cv6\Core\Helper\Icon as IconHelper;

class Check extends AbstractOption
{
    /**
     * @param string $value
     *
     * @return bool
     */
    public static function verifyDefault(&$value, Option $option)
    {
        if ($option->isInsert())
        {
            // always allow a new value to be submitted so we don't blow up installation
            return true;
        }

        $displayStyles = array_keys((array) (\XF::app()->options()->cv6EnableSettingDisplay ?? []));

        if (!empty($displayStyles) && !in_array($value, $displayStyles))
        {
            $value=$displayStyles[0];
        }
        return true;
    }

    /**
     * @param array $values
     *
     * @return bool
     */
    public static function verifyActive(&$value, Option $option)
    {
        if ($option->isInsert())
        {
            // always allow a new value to be submitted so we don't blow up installation
            return true;
        }
        
        return !empty($value);
    }

    public static function defaultWhenEmpty(&$value, Option $option)
    {
        if ($option->isInsert())
        {
            // always allow a new value to be submitted so we don't blow up installation
            return true;
        }

        if (empty($value)) {
            $value = $option['default_value'];
        }
        return true;
    }

    public static function parseIconString(string $value): array
    {
        $parts = array_filter(explode(' ', trim($value)));
        
        $blocklistRegex = IconRepository::ICON_CLASS_BLOCKLIST_REGEX;
        
        $options = \XF::options();
        $allowedStyles = (array) ($options->cv6CoreFaStyle ?? []);
        $allowedRotations = (array) ($options->cv6CoreFaRotation ?? []);
        $allowedAnimations = (array) ($options->cv6CoreFaAnimation ?? []);

        $rotationClasses = ['fa-rotate-90', 'fa-rotate-180', 'fa-rotate-270', 'fa-flip-vertical', 'fa-flip-horizontal'];
        $animationClasses = ['fa-spin', 'fa-pulse'];

        /** @var \cv6\Core\Repository\IconProvider $providerRepo */
        $providerRepo = \XF::repository(\cv6\Core\Repository\IconProvider::class);
        $activeProviders = $providerRepo->getActiveProviders();

        $allProviderStyles = [];
        foreach ($activeProviders as $pId => $provider) {
            foreach (array_keys($provider->getStyles()) as $sKey) {
                $allProviderStyles[$sKey] = $pId;
            }
        }

        $foundIcons = [];
        $foundModifiers = [];
        $unknownClasses = [];
        $disallowedClasses = [];
        
        foreach ($parts as $part) {
            $partLower = strtolower($part);
            
            // Provider styles (e.g. fas, far, gmo, gmr, gms, gmf)
            if (isset($allProviderStyles[$partLower])) {
                $pId = $allProviderStyles[$partLower];
                if ($pId === 'fa') {
                    if (empty($allowedStyles[$partLower])) {
                        $disallowedClasses[] = $part;
                    } else {
                        $foundModifiers[] = $partLower;
                    }
                } else {
                    $foundModifiers[] = $partLower;
                }
                continue;
            }

            if (in_array($partLower, $rotationClasses, true)) {
                if (empty($allowedRotations[$partLower])) {
                    $disallowedClasses[] = $part;
                } else {
                    $foundModifiers[] = $partLower;
                }
                continue;
            }

            if (in_array($partLower, $animationClasses, true)) {
                if (empty($allowedAnimations[$partLower])) {
                    $disallowedClasses[] = $part;
                } else {
                    $foundModifiers[] = $partLower;
                }
                continue;
            }
            
            if (preg_match("/{$blocklistRegex}/i", $partLower)) {
                $foundModifiers[] = $partLower;
                continue;
            }
            
            // Check against active icon providers
            $matchedIcon = false;
            foreach ($activeProviders as $pId => $provider) {
                $prefix = $provider->getPrefix();
                if ($prefix !== '' && str_starts_with($partLower, $prefix)) {
                    if ($provider->isValidIcon($partLower)) {
                        $foundIcons[] = $partLower;
                        $matchedIcon = true;
                        break;
                    }
                }
            }

            if ($matchedIcon) {
                continue;
            }
            
            $unknownClasses[] = $part;
        }
        
        return [
            'icons' => $foundIcons,
            'modifiers' => $foundModifiers,
            'unknown' => $unknownClasses,
            'disallowed' => $disallowedClasses,
        ];
    }

    public static function verifyValidIconMandatory(&$value, Option $option, $option_id)
    {
        if ($option->isInsert())
        {
            return true;
        }

        $parsed = static::parseIconString($value);

        if (!empty($parsed['disallowed']))
        {
            $option->error(\XF::phrase('cv6_please_remove_disallowed_icon_classes_x', [
                'items' => implode(', ', $parsed['disallowed'])
            ]), $option->option_id);
            return false;
        }

        if (!empty($parsed['unknown']))
        {
            $option->error(\XF::phrase('cv6_please_remove_unknown_icon_classes_x', [
                'items' => implode(', ', $parsed['unknown'])
            ]), $option->option_id);
            return false;
        }

        if (empty($parsed['icons']))
        {
            $option->error(\XF::phrase('cv6_please_enter_valid_icon_classes'), $option->option_id);
            return false;
        }

        if (count($parsed['icons']) > 1)
        {
            $option->error(\XF::phrase('cv6_please_enter_only_one_icon_class'), $option->option_id);
            return false;
        }

        return true;
    }

    public static function verifyValidIconOptional(&$value, Option $option, $option_id)
    {
        if ($option->isInsert())
        {
            return true;
        }

        if (trim($value) === '')
        {
            return true;
        }

        $parsed = static::parseIconString($value);

        if (!empty($parsed['disallowed']))
        {
            $option->error(\XF::phrase('cv6_please_remove_disallowed_icon_classes_x', [
                'items' => implode(', ', $parsed['disallowed'])
            ]), $option->option_id);
            return false;
        }

        if (!empty($parsed['unknown']))
        {
            $option->error(\XF::phrase('cv6_please_remove_unknown_icon_classes_x', [
                'items' => implode(', ', $parsed['unknown'])
            ]), $option->option_id);
            return false;
        }

        if (empty($parsed['icons']))
        {
            // Valid modifiers specified but no icon -> clear value
            $value = '';
            return true;
        }

        if (count($parsed['icons']) > 1)
        {
            $option->error(\XF::phrase('cv6_please_enter_only_one_icon_class'), $option->option_id);
            return false;
        }

        return true;
    }

    public static function verifyValidFrontendIconOptional(&$value, Option $option, $option_id)
    {
        if ($option->isInsert()) {
            return true;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return true;
        }

        /** @var \cv6\Core\Service\Icon\FrontendPicker $pickerService */
        $pickerService = \XF::app()->service(\cv6\Core\Service\Icon\FrontendPicker::class);
        $validated = $pickerService->validateIcon($value, false, false);

        if ($validated === null) {
            $option->error(\XF::phrase('cv6_core_icon_picker_invalid_frontend_icon'), $option->option_id);
            return false;
        }

        $value = $validated;
        return true;
    }

    public static function verifyValidIcon(&$value, Option $option, $option_id, $mandatory = false)
    {
        if ($mandatory)
        {
            return static::verifyValidIconMandatory($value, $option, $option_id);
        }
        else
        {
            return static::verifyValidIconOptional($value, $option, $option_id);
        }
    }

    /**
     * Normalizes a view-matrix option array into a clean canonical structure:
     * `[$enabledKey => ['key' => true, ...], $defaultKey => 'key']`.
     *
     * Guarantees that when at least one key is known (from input, `$allowedKeys`, or `$fallbackDefault`),
     * `enabled` contains at least one active key and `default` points to an active key.
     *
     * @param mixed $value Raw option value
     * @param string[]|null $allowedKeys Optional whitelist of valid view keys
     * @param string|null $fallbackDefault Optional fallback key when input has no active keys
     * @param string $enabledKey Sub-key name for active flags (default: `enabled`)
     * @param string $defaultKey Sub-key name for default view (default: `default`)
     *
     * @return array<string, mixed>
     */
    public static function normalizeViewMatrix(
        $value,
        ?array $allowedKeys = null,
        ?string $fallbackDefault = null,
        string $enabledKey = 'enabled',
        string $defaultKey = 'default'
    ): array {
        $data = is_array($value) ? $value : [];

        $allowedMap = null;
        if ($allowedKeys !== null) {
            $allowedMap = [];
            foreach ($allowedKeys as $key) {
                $keyStr = trim((string) $key);
                if ($keyStr !== '') {
                    $allowedMap[$keyStr] = true;
                }
            }
        }

        $rawEnabled = isset($data[$enabledKey]) && is_array($data[$enabledKey])
            ? $data[$enabledKey]
            : [];

        $enabled = [];
        foreach ($rawEnabled as $key => $flag) {
            if (empty($flag)) {
                continue;
            }

            $keyStr = trim((string) $key);
            if ($keyStr === '') {
                continue;
            }

            if ($allowedMap !== null && !isset($allowedMap[$keyStr])) {
                continue;
            }

            $enabled[$keyStr] = true;
        }

        $rawDefault = isset($data[$defaultKey]) && is_scalar($data[$defaultKey])
            ? trim((string) $data[$defaultKey])
            : '';

        if (empty($enabled)) {
            if ($rawDefault !== '' && ($allowedMap === null || isset($allowedMap[$rawDefault]))) {
                $enabled[$rawDefault] = true;
            } elseif (
                $fallbackDefault !== null
                && trim($fallbackDefault) !== ''
                && ($allowedMap === null || isset($allowedMap[trim($fallbackDefault)]))
            ) {
                $enabled[trim($fallbackDefault)] = true;
            } elseif ($allowedMap !== null && !empty($allowedMap)) {
                $firstAllowed = (string) array_key_first($allowedMap);
                $enabled[$firstAllowed] = true;
            }
        }

        $default = $rawDefault;
        if ($default === '' || empty($enabled[$default])) {
            $default = !empty($enabled) ? (string) array_key_first($enabled) : '';
        }

        return [
            $enabledKey => $enabled,
            $defaultKey => $default,
        ];
    }

    /**
     * Option validation callback for view-matrix options (`['enabled' => [...], 'default' => '...']`).
     *
     * Ensures at least one view remains active (falling back to the submitted default or option's
     * default_value if possible, or reporting an error if no valid key can be determined) and forces
     * `default` to reference an active view.
     *
     * Can be registered directly as `cv6\Core\Option\Check::verifyViewMatrix` or invoked from an
     * add-on's own validation callback with an explicit `$allowedKeys` whitelist.
     *
     * @param mixed $value
     * @param Option $option
     * @param string|null $optionId
     * @param string[]|null $allowedKeys
     * @param string $enabledKey
     * @param string $defaultKey
     *
     * @return bool
     */
    public static function verifyViewMatrix(
        &$value,
        Option $option,
        ?string $optionId = null,
        ?array $allowedKeys = null,
        string $enabledKey = 'enabled',
        string $defaultKey = 'default'
    ): bool {
        if ($option->isInsert()) {
            return true;
        }

        $fallbackDefault = null;
        $optionDefault = $option->default_value;
        if (is_array($optionDefault)) {
            if (isset($optionDefault[$defaultKey]) && is_scalar($optionDefault[$defaultKey])) {
                $candidate = trim((string) $optionDefault[$defaultKey]);
                if ($candidate !== '') {
                    $fallbackDefault = $candidate;
                }
            }

            if (
                $fallbackDefault === null
                && isset($optionDefault[$enabledKey])
                && is_array($optionDefault[$enabledKey])
            ) {
                foreach ($optionDefault[$enabledKey] as $k => $v) {
                    if (!empty($v) && trim((string) $k) !== '') {
                        $fallbackDefault = trim((string) $k);
                        break;
                    }
                }
            }
        }

        $normalized = static::normalizeViewMatrix(
            $value,
            $allowedKeys,
            $fallbackDefault,
            $enabledKey,
            $defaultKey
        );

        if (empty($normalized[$enabledKey])) {
            $resolvedOptionId = ($optionId !== null && $optionId !== '') ? $optionId : $option->option_id;
            $option->error(
                \XF::phrase('cv6_core_view_matrix_at_least_one'),
                $resolvedOptionId
            );
            return false;
        }

        $value = $normalized;
        return true;
    }
}