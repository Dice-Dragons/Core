<?php

declare(strict_types=1);

namespace cv6\Core\XF;

class CssRenderer extends XFCP_CssRenderer
{
    protected function processIconVariables(string $contents): string
    {
        $contents = parent::processIconVariables($contents);

        $providerRepo = null;
        $replaceCallback = function (array $matches) use (&$providerRepo): string {
            $prefix = strtolower($matches['prefix']);
            if ($prefix === 'fa') {
                return $matches[0];
            }

            if ($providerRepo === null) {
                /** @var \cv6\Core\Repository\IconProvider $providerRepo */
                $providerRepo = $this->app->repository(\cv6\Core\Repository\IconProvider::class);
            }

            $provider = $providerRepo->getProviderByPrefix($prefix . '-');
            if (!$provider) {
                return $matches[0];
            }

            $rest = $matches['rest'];
            $variant = null;
            $name = $rest;

            $styles = array_keys($provider->getStyles());
            usort($styles, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));

            foreach ($styles as $styleKey) {
                $stylePrefix = $styleKey . '-';
                if (stripos($rest, $stylePrefix) === 0 && strlen($rest) > strlen($stylePrefix)) {
                    $variant = $styleKey;
                    $name = substr($rest, strlen($stylePrefix));
                    break;
                }
            }

            $maskUrl = $provider->getMaskUrl($name, $variant);
            return $maskUrl ?? $matches[0];
        };

        $pattern = '/@(?P<prefix>[a-z0-9]+)-var-(?P<rest>[a-z0-9_-]+)/i';
        $contents = (string) preg_replace_callback($pattern, $replaceCallback, $contents);

        $interpPattern = '/"[^"]*@\{(?P<prefix>[a-z0-9]+)-var-(?P<rest>[a-z0-9_-]+)\}[^"]*"/i';
        $contents = (string) preg_replace_callback($interpPattern, $replaceCallback, $contents);

        return $contents;
    }
}
