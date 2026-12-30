<?php

declare(strict_types=1);

namespace cv6\Core\Service\Asset;

use cv6\Core\Helper\Logger;
use XF\App;
use XF\Http\Upload;
use XF\Service\AbstractService;
use XF\Service\Asset\UploadService;
use XF\Util\File;

use function array_key_exists;
use function array_merge;
use function bin2hex;
use function explode;
use function file_get_contents;
use function getimagesize;
use function in_array;
use function is_array;
use function is_bool;
use function is_callable;
use function is_int;
use function is_string;
use function ltrim;
use function max;
use function min;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function random_bytes;
use function round;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;
use function trim;

/**
 * Central, context-free asset upload, WebP optimization, dimension detection,
 * two-stage finalization, and orphaned temp-file cleanup service for cv6 add-ons.
 */
class Manager extends AbstractService
{
    public const DEFAULT_WEBP_QUALITY = 85;
    public const DEFAULT_TEMP_TTL = 86400;
    public const MIN_TEMP_TTL = 3600;

    /** @var list<string> */
    public const ALLOWED_EXTENSIONS = ['svg', 'png', 'jpg', 'jpeg', 'gif', 'webp'];

    /** @var array<string, array<string, mixed>>|null */
    protected ?array $registeredTypesCache = null;

    public function __construct(App $app)
    {
        parent::__construct($app);
    }

    /**
     * Returns all raw asset type definitions collected via the `cv6_asset_types` code event.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getRegisteredTypes(): array
    {
        if ($this->registeredTypesCache !== null) {
            return $this->registeredTypesCache;
        }

        $types = [];
        \XF::fire('cv6_asset_types', [&$types]);

        $normalized = [];
        foreach ($types as $key => $config) {
            if (!is_string($key) || trim($key) === '' || !is_array($config)) {
                continue;
            }
            $normalized[$key] = $config;
        }

        $this->registeredTypesCache = $normalized;
        return $this->registeredTypesCache;
    }

    /**
     * Clears the per-request registered types cache (useful in tests or dynamic contexts).
     */
    public function resetCache(): void
    {
        $this->registeredTypesCache = null;
    }

    /**
     * Returns a map of static asset types => required admin permission for AssetController::getAssetPermissionMap().
     *
     * @return array<string, string>
     */
    public function getStaticPermissionMap(): array
    {
        $map = [];
        foreach ($this->getRegisteredTypes() as $key => $config) {
            if (!empty($config['pattern'])) {
                continue;
            }
            $permission = isset($config['permission']) && is_string($config['permission']) && $config['permission'] !== ''
                ? $config['permission']
                : 'style';
            $map[$key] = $permission;
        }

        return $map;
    }

    /**
     * Resolves a concrete asset type string (e.g. 'dice' or dynamic 'cv6setting_42')
     * against all static and pattern-based `cv6_asset_types` definitions.
     *
     * @return array{
     *     type: string,
     *     definitionKey: string,
     *     permission: string,
     *     subPath: string,
     *     webp: bool|null,
     *     quality: int|null,
     *     maxWidth: int,
     *     maxHeight: int,
     *     allowSvg: bool,
     *     twoStage: bool,
     *     filePrefix: string,
     *     tempPrefix: string,
     *     tempTtl: int,
     *     cleanupDirs: callable|null
     * }|null
     */
    public function resolveType(string $type): ?array
    {
        $type = trim($type);
        if ($type === '') {
            return null;
        }

        $registered = $this->getRegisteredTypes();

        // 1. Exact static match
        if (isset($registered[$type]) && empty($registered[$type]['pattern'])) {
            return $this->normalizeResolvedConfig($type, $type, $registered[$type]);
        }

        // 2. Dynamic pattern match
        foreach ($registered as $key => $config) {
            $pattern = isset($config['pattern']) && is_string($config['pattern']) ? $config['pattern'] : '';
            if ($pattern === '') {
                continue;
            }

            if (@preg_match($pattern, $type, $matches) === 1) {
                $merged = $config;
                if (isset($config['resolver']) && is_callable($config['resolver'])) {
                    $resolvedOverrides = ($config['resolver'])($type, $matches);
                    if ($resolvedOverrides === null || $resolvedOverrides === false) {
                        continue;
                    }
                    if (is_array($resolvedOverrides)) {
                        if (!empty($resolvedOverrides['disabled'])) {
                            continue;
                        }
                        $merged = array_merge($merged, $resolvedOverrides);
                    }
                }

                return $this->normalizeResolvedConfig($type, $key, $merged);
            }
        }

        return null;
    }

    /**
     * Validates, sanitizes, optionally resizes / converts to WebP, and stores an uploaded asset file.
     *
     * @param array<string, mixed>|null $overrideConfig Optional ad-hoc config overrides (or full config when type is unregistered)
     *
     * @return array{
     *     ok: bool,
     *     url: string,
     *     fileName: string,
     *     abstractedPath: string,
     *     ext: string,
     *     width: int,
     *     height: int,
     *     error: string
     * }
     */
    public function upload(string $type, Upload $upload, ?array $overrideConfig = null): array
    {
        $resolved = $this->resolveType($type);
        if ($resolved === null) {
            if ($overrideConfig === null) {
                return $this->buildUploadError(\XF::phrase('asset_type_names_may_only_contain_alphanumeric_dash_underscore')->render('raw'));
            }
            $resolved = $this->normalizeResolvedConfig($type, $type, $overrideConfig);
        } elseif ($overrideConfig !== null) {
            $resolved = $this->normalizeResolvedConfig($type, $resolved['definitionKey'], array_merge($resolved, $overrideConfig));
        }

        $subPath = $this->sanitizeSubPath($resolved['subPath']);
        if ($subPath === null) {
            return $this->buildUploadError(\XF::phrase('asset_type_names_may_only_contain_alphanumeric_dash_underscore')->render('raw'));
        }

        $uploadAssetType = UploadService::validateAssetType($type)
            ? $type
            : (string) preg_replace('/[^a-z0-9_-]+/i', '_', $type);
        if ($uploadAssetType === '' || !UploadService::validateAssetType($uploadAssetType)) {
            $uploadAssetType = 'cv6_asset';
        }

        $ext = strtolower($upload->getExtension());
        if ($ext === 'svg' && !$resolved['allowSvg']) {
            return $this->buildUploadError(\XF::phrase('cv6_core_asset_svg_not_allowed')->render('raw'));
        }

        /** @var UploadService $assetService */
        $assetService = $this->app->service(UploadService::class, $uploadAssetType);
        if (!$assetService->setImageFromUpload($upload)) {
            $err = $assetService->getError();
            return $this->buildUploadError($err instanceof \XF\Phrase ? $err->render('raw') : (string) $err);
        }

        $sourceFile = $upload->getTempFile();
        $width = 0;
        $height = 0;

        // Raster processing: optional resize + WebP conversion (SVG and GIF are preserved intact)
        if (!in_array($ext, ['svg', 'gif'], true)) {
            $needsResize = ($resolved['maxWidth'] > 0 || $resolved['maxHeight'] > 0);
            $wantsWebp = ($ext !== 'webp' && $this->shouldConvertToWebp($resolved));

            if ($needsResize || $wantsWebp) {
                $image = $this->app->imageManager()->imageFromFile($sourceFile);
                if ($image) {
                    $didResize = false;
                    $origW = (int) $image->getWidth();
                    $origH = (int) $image->getHeight();

                    if ($needsResize && $origW > 0 && $origH > 0) {
                        $targetW = $resolved['maxWidth'] > 0 ? $resolved['maxWidth'] : $origW;
                        $targetH = $resolved['maxHeight'] > 0 ? $resolved['maxHeight'] : $origH;
                        if ($origW > $targetW || $origH > $targetH) {
                            $image->resize($targetW, $targetH, false);
                            $didResize = true;
                        }
                    }

                    $width = (int) $image->getWidth();
                    $height = (int) $image->getHeight();

                    $converted = false;
                    if ($wantsWebp) {
                        $webpTemp = File::getTempFile();
                        $quality = $this->resolveWebpQuality($resolved);
                        if ($webpTemp && $image->optimizeImage($webpTemp, $quality)) {
                            $sourceFile = $webpTemp;
                            $ext = 'webp';
                            $converted = true;
                        }
                    }

                    if (!$converted && $didResize) {
                        $resizedTemp = File::getTempFile();
                        if ($resizedTemp && $image->save($resizedTemp)) {
                            $sourceFile = $resizedTemp;
                        }
                    }
                }
            }
        }

        if ($width <= 0 || $height <= 0) {
            [$width, $height] = $this->detectImageDimensions($sourceFile, $ext);
        }

        if ($ext === 'jpeg' || $ext === 'jpe') {
            $ext = 'jpg';
        }

        $prefix = $resolved['twoStage'] ? $resolved['tempPrefix'] : $resolved['filePrefix'];
        $fileName = $prefix . bin2hex(random_bytes(8)) . '.' . $ext;
        $abstractedPath = 'data://' . $subPath . '/' . $fileName;

        if (!File::copyFileToAbstractedPath($sourceFile, $abstractedPath)) {
            return $this->buildUploadError(\XF::phrase('new_asset_could_not_be_processed')->render('raw'));
        }

        $url = $this->app->applyExternalDataUrlPathed($subPath . '/' . $fileName, 'nopath');
        $url .= (str_contains($url, '?') ? '&' : '?') . 'v=' . \XF::$time;

        return [
            'ok' => true,
            'url' => $url,
            'fileName' => $fileName,
            'abstractedPath' => $abstractedPath,
            'ext' => $ext,
            'width' => $width,
            'height' => $height,
            'error' => '',
        ];
    }

    /**
     * Finalizes a two-stage temporary asset upload by renaming it to `<targetName>.<ext>`.
     * Non-temporary URLs, presets, external URLs, or missing files are returned unchanged.
     */
    public function finalizeAsset(
        string $url,
        string $type,
        string $targetName,
        bool $cleanupOldExtensions = true,
        ?array $overrideConfig = null
    ): string {
        $result = $this->finalizeAssetWithMeta($url, $type, $targetName, $cleanupOldExtensions, $overrideConfig);
        return $result['url'];
    }

    /**
     * Finalizes a two-stage temporary asset upload and returns final URL plus image dimensions.
     *
     * @param array<string, mixed>|null $overrideConfig
     *
     * @return array{
     *     url: string,
     *     finalized: bool,
     *     width: int,
     *     height: int,
     *     ext: string
     * }
     */
    public function finalizeAssetWithMeta(
        string $url,
        string $type,
        string $targetName,
        bool $cleanupOldExtensions = true,
        ?array $overrideConfig = null
    ): array {
        $unchanged = [
            'url' => $url,
            'finalized' => false,
            'width' => 0,
            'height' => 0,
            'ext' => '',
        ];

        $url = trim($url);
        $targetName = trim($targetName);
        if ($url === '' || $targetName === '' || !preg_match('/^[a-z0-9_-]+$/i', $targetName)) {
            return $unchanged;
        }

        $resolved = $this->resolveType($type);
        if ($resolved === null) {
            if ($overrideConfig === null) {
                return $unchanged;
            }
            $resolved = $this->normalizeResolvedConfig($type, $type, $overrideConfig);
        } elseif ($overrideConfig !== null) {
            $resolved = $this->normalizeResolvedConfig($type, $resolved['definitionKey'], array_merge($resolved, $overrideConfig));
        }

        $subPath = $this->sanitizeSubPath($resolved['subPath']);
        if ($subPath === null) {
            return $unchanged;
        }

        $fileName = $this->extractFileNameFromUrl($url, $subPath);
        if ($fileName === null) {
            return $unchanged;
        }

        $tempPrefixQuoted = preg_quote($resolved['tempPrefix'], '/');
        if (!preg_match('/^' . $tempPrefixQuoted . '[a-f0-9]{16}\.(svg|png|jpg|jpeg|gif|webp)$/i', $fileName, $matches)) {
            return $unchanged;
        }

        $ext = strtolower($matches[1]);
        $fs = $this->app->fs();
        $sourcePath = 'data://' . $subPath . '/' . $fileName;
        if (!$fs->has($sourcePath)) {
            return $unchanged;
        }

        $targetFileName = $targetName . '.' . $ext;
        $targetPath = 'data://' . $subPath . '/' . $targetFileName;

        $width = 0;
        $height = 0;

        try {
            $localTemp = File::copyAbstractedPathToTempFile($sourcePath);
            [$width, $height] = $this->detectImageDimensions($localTemp, $ext);

            if ($cleanupOldExtensions) {
                foreach (self::ALLOWED_EXTENSIONS as $cleanExt) {
                    $cleanPath = 'data://' . $subPath . '/' . $targetName . '.' . $cleanExt;
                    if ($cleanPath !== $sourcePath && $fs->has($cleanPath)) {
                        $fs->delete($cleanPath);
                    }
                }
            }

            if (!File::copyFileToAbstractedPath($localTemp, $targetPath)) {
                return $unchanged;
            }

            if ($sourcePath !== $targetPath && $fs->has($sourcePath)) {
                $fs->delete($sourcePath);
            }
        } catch (\Throwable $e) {
            Logger::warning('cv6-core', 'Failed to finalize temporary asset ({asset_type}, {source}): {error}', [
                'asset_type' => $assetType,
                'source' => $sourcePath,
                'error' => $e->getMessage(),
            ]);
            return $unchanged;
        }

        $finalUrl = $this->app->applyExternalDataUrlPathed($subPath . '/' . $targetFileName, 'nopath');
        $finalUrl .= (str_contains($finalUrl, '?') ? '&' : '?') . 'v=' . \XF::$time;

        return [
            'url' => $finalUrl,
            'finalized' => true,
            'width' => $width,
            'height' => $height,
            'ext' => $ext,
        ];
    }

    /**
     * Safely deletes an asset file belonging strictly to the resolved type's subPath.
     * External URLs, presets outside the type's subPath, and traversal attempts are ignored.
     *
     * @param array<string, mixed>|null $overrideConfig
     */
    public function deleteAsset(string $url, string $type, ?array $overrideConfig = null): bool
    {
        $url = trim($url);
        if ($url === '') {
            return false;
        }

        $resolved = $this->resolveType($type);
        if ($resolved === null) {
            if ($overrideConfig === null) {
                return false;
            }
            $resolved = $this->normalizeResolvedConfig($type, $type, $overrideConfig);
        } elseif ($overrideConfig !== null) {
            $resolved = $this->normalizeResolvedConfig($type, $resolved['definitionKey'], array_merge($resolved, $overrideConfig));
        }

        $subPath = $this->sanitizeSubPath($resolved['subPath']);
        if ($subPath === null) {
            return false;
        }

        $fileName = $this->extractFileNameFromUrl($url, $subPath);
        if ($fileName === null || str_contains($fileName, '/') || str_contains($fileName, '\\') || str_contains($fileName, '..')) {
            return false;
        }

        $abstractedPath = 'data://' . $subPath . '/' . $fileName;
        $fs = $this->app->fs();

        try {
            if ($fs->has($abstractedPath)) {
                return (bool) $fs->delete($abstractedPath);
            }
        } catch (\Throwable $e) {
            return false;
        }

        return false;
    }

    /**
     * Conservatively deletes orphaned temporary uploads (`tmp_*_<16-hex>.<ext>`) older than TTL
     * exclusively for registered asset types that opted into `twoStage => true`.
     */
    public function cleanupOrphanedTempFiles(?int $maxAgeSeconds = null): int
    {
        $fs = $this->app->fs();
        $deleted = 0;

        foreach ($this->getRegisteredTypes() as $key => $rawConfig) {
            if (empty($rawConfig['twoStage'])) {
                continue;
            }

            $ttl = $maxAgeSeconds !== null
                ? max(self::MIN_TEMP_TTL, $maxAgeSeconds)
                : max(self::MIN_TEMP_TTL, (int) ($rawConfig['tempTtl'] ?? self::DEFAULT_TEMP_TTL));

            $dirs = [];
            if (!empty($rawConfig['pattern'])) {
                if (isset($rawConfig['cleanupDirs']) && is_callable($rawConfig['cleanupDirs'])) {
                    $callbackDirs = ($rawConfig['cleanupDirs'])();
                    if (is_array($callbackDirs)) {
                        foreach ($callbackDirs as $dir) {
                            if (is_string($dir)) {
                                $cleanDir = $this->sanitizeSubPath($dir);
                                if ($cleanDir !== null) {
                                    $dirs[] = $cleanDir;
                                }
                            }
                        }
                    }
                }
            } else {
                $normalized = $this->normalizeResolvedConfig($key, $key, $rawConfig);
                $cleanDir = $this->sanitizeSubPath($normalized['subPath']);
                if ($cleanDir !== null) {
                    $dirs[] = $cleanDir;
                }
            }

            foreach ($dirs as $subPath) {
                $abstractedDir = 'data://' . $subPath;
                try {
                    if (!$fs->has($abstractedDir)) {
                        continue;
                    }
                    $contents = $fs->listContents($abstractedDir, false);
                } catch (\Throwable $e) {
                    Logger::debug('cv6-core', 'Skipped unreadable asset cleanup directory ({dir}): {error}', [
                        'dir' => $abstractedDir,
                        'error' => $e->getMessage(),
                    ]);
                    continue;
                }

                foreach ($contents as $entry) {
                    if (($entry['type'] ?? '') !== 'file') {
                        continue;
                    }

                    $basename = (string) ($entry['basename'] ?? '');
                    if (!preg_match('/^tmp_[a-z0-9_-]*[a-f0-9]{16}\.(svg|png|jpg|jpeg|gif|webp)$/i', $basename)) {
                        continue;
                    }

                    $timestamp = (int) ($entry['timestamp'] ?? 0);
                    if ($timestamp <= 0 || (\XF::$time - $timestamp) < $ttl) {
                        continue;
                    }

                    $filePath = $abstractedDir . '/' . $basename;
                    try {
                        if ($fs->has($filePath) && $fs->delete($filePath)) {
                            $deleted++;
                        }
                    } catch (\Throwable $e) {
                        // Conservative: skip any file that cannot be deleted cleanly
                        Logger::warning('cv6-core', 'Failed to delete orphaned temp asset ({file}): {error}', [
                            'file' => $filePath,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            }
        }

        return $deleted;
    }

    /**
     * Detects pixel width & height from a local raster or SVG image file.
     *
     * @return array{0: int, 1: int}
     */
    public function detectImageDimensions(string $localFile, string $ext = ''): array
    {
        $ext = strtolower($ext);
        if ($ext === 'svg') {
            return $this->detectSvgDimensions($localFile);
        }

        $info = @getimagesize($localFile);
        if (is_array($info) && !empty($info[0]) && !empty($info[1])) {
            return [(int) $info[0], (int) $info[1]];
        }

        return [0, 0];
    }

    /**
     * Safely parses width & height from an SVG file without XML entity expansion.
     *
     * @return array{0: int, 1: int}
     */
    protected function detectSvgDimensions(string $localFile): array
    {
        $content = @file_get_contents($localFile, false, null, 0, 8192);
        if (!is_string($content) || $content === '') {
            return [0, 0];
        }

        if (!preg_match('/<svg\b[^>]*>/i', $content, $svgMatch)) {
            return [0, 0];
        }

        $svgTag = $svgMatch[0];

        if (preg_match('/\bviewBox\s*=\s*["\']\s*[-+]?[0-9.]+\s+[-+]?[0-9.]+\s+([0-9.]+)\s+([0-9.]+)\s*["\']/i', $svgTag, $vb)) {
            $w = (int) round((float) $vb[1]);
            $h = (int) round((float) $vb[2]);
            if ($w > 0 && $h > 0) {
                return [$w, $h];
            }
        }

        $w = 0;
        $h = 0;
        if (preg_match('/\bwidth\s*=\s*["\']\s*([0-9.]+)(?:px)?\s*["\']/i', $svgTag, $wm)) {
            $w = (int) round((float) $wm[1]);
        }
        if (preg_match('/\bheight\s*=\s*["\']\s*([0-9.]+)(?:px)?\s*["\']/i', $svgTag, $hm)) {
            $h = (int) round((float) $hm[1]);
        }

        return ($w > 0 && $h > 0) ? [$w, $h] : [0, 0];
    }

    /**
     * @param array<string, mixed> $config
     */
    public function shouldConvertToWebp(array $config): bool
    {
        if (isset($config['webp']) && is_bool($config['webp'])) {
            return $config['webp'];
        }

        $mode = (string) ($this->app->options()->cv6AssetWebpMode ?? 'follow_xf');
        if ($mode === 'always') {
            return true;
        }
        if ($mode === 'never') {
            return false;
        }

        // follow_xf: honor XenForo 2.3 core imageOptimization ACP setting
        return (($this->app->options()->imageOptimization ?? '') === 'optimize');
    }

    /**
     * @param array<string, mixed> $config
     */
    public function resolveWebpQuality(array $config): int
    {
        if (isset($config['quality']) && is_int($config['quality']) && $config['quality'] >= 1) {
            return min(100, $config['quality']);
        }

        $optionQuality = (int) ($this->app->options()->cv6AssetWebpQuality ?? 0);
        if ($optionQuality >= 1 && $optionQuality <= 100) {
            return $optionQuality;
        }

        $configQuality = (int) ($this->app->config('maxImageResizeQuality') ?: self::DEFAULT_WEBP_QUALITY);
        return max(1, min(100, $configQuality));
    }

    /**
     * @param array<string, mixed> $raw
     * @return array{
     *     type: string,
     *     definitionKey: string,
     *     permission: string,
     *     subPath: string,
     *     webp: bool|null,
     *     quality: int|null,
     *     maxWidth: int,
     *     maxHeight: int,
     *     allowSvg: bool,
     *     twoStage: bool,
     *     filePrefix: string,
     *     tempPrefix: string,
     *     tempTtl: int,
     *     cleanupDirs: callable|null
     * }
     */
    protected function normalizeResolvedConfig(string $type, string $definitionKey, array $raw): array
    {
        $safeType = strtolower((string) preg_replace('/[^a-z0-9_-]+/i', '_', $type));
        if ($safeType === '') {
            $safeType = 'asset';
        }

        $permission = isset($raw['permission']) && is_string($raw['permission']) && $raw['permission'] !== ''
            ? $raw['permission']
            : 'style';

        $subPath = isset($raw['subPath']) && is_string($raw['subPath']) && trim($raw['subPath']) !== ''
            ? trim($raw['subPath'])
            : 'assets/' . $safeType;

        $filePrefix = isset($raw['filePrefix']) && is_string($raw['filePrefix']) && trim($raw['filePrefix']) !== ''
            ? strtolower((string) preg_replace('/[^a-z0-9_-]+/i', '_', trim($raw['filePrefix'])))
            : $safeType . '_';

        $rawTempPrefix = isset($raw['tempPrefix']) && is_string($raw['tempPrefix']) && trim($raw['tempPrefix']) !== ''
            ? strtolower((string) preg_replace('/[^a-z0-9_-]+/i', '_', trim($raw['tempPrefix'])))
            : $filePrefix;

        // Always enforce 'tmp_' prefix on two-stage temp files so Cron cleanup can never touch permanent files
        $tempPrefix = str_starts_with($rawTempPrefix, 'tmp_') ? $rawTempPrefix : 'tmp_' . $rawTempPrefix;

        return [
            'type' => $type,
            'definitionKey' => $definitionKey,
            'permission' => $permission,
            'subPath' => $subPath,
            'webp' => isset($raw['webp']) && is_bool($raw['webp']) ? $raw['webp'] : null,
            'quality' => isset($raw['quality']) && is_int($raw['quality']) ? max(1, min(100, $raw['quality'])) : null,
            'maxWidth' => max(0, (int) ($raw['maxWidth'] ?? 0)),
            'maxHeight' => max(0, (int) ($raw['maxHeight'] ?? 0)),
            'allowSvg' => array_key_exists('allowSvg', $raw) ? (bool) $raw['allowSvg'] : true,
            'twoStage' => !empty($raw['twoStage']),
            'filePrefix' => $filePrefix,
            'tempPrefix' => $tempPrefix,
            'tempTtl' => max(self::MIN_TEMP_TTL, (int) ($raw['tempTtl'] ?? self::DEFAULT_TEMP_TTL)),
            'cleanupDirs' => isset($raw['cleanupDirs']) && is_callable($raw['cleanupDirs']) ? $raw['cleanupDirs'] : null,
        ];
    }

    protected function sanitizeSubPath(string $subPath): ?string
    {
        $subPath = trim(str_replace('\\', '/', $subPath), '/');
        if ($subPath === '' || str_contains($subPath, '..') || str_contains($subPath, "\0")) {
            return null;
        }
        if (!preg_match('#^[a-z0-9_/-]+$#i', $subPath)) {
            return null;
        }
        return $subPath;
    }

    protected function extractFileNameFromUrl(string $url, string $subPath): ?string
    {
        $urlWithoutQuery = explode('?', $url, 2)[0];
        $prefix = $this->app->applyExternalDataUrlPathed($subPath . '/', 'nopath');
        $prefixTrimmed = ltrim($prefix, '/');

        $fileName = null;
        if ($prefix !== '' && str_starts_with($urlWithoutQuery, $prefix)) {
            $fileName = substr($urlWithoutQuery, strlen($prefix));
        } elseif ($prefixTrimmed !== '' && str_starts_with(ltrim($urlWithoutQuery, '/'), $prefixTrimmed)) {
            $fileName = substr(ltrim($urlWithoutQuery, '/'), strlen($prefixTrimmed));
        }

        if ($fileName === null || $fileName === '' || str_contains($fileName, '/')) {
            return null;
        }

        return $fileName;
    }

    /**
     * @return array{
     *     ok: bool,
     *     url: string,
     *     fileName: string,
     *     abstractedPath: string,
     *     ext: string,
     *     width: int,
     *     height: int,
     *     error: string
     * }
     */
    protected function buildUploadError(string $error): array
    {
        return [
            'ok' => false,
            'url' => '',
            'fileName' => '',
            'abstractedPath' => '',
            'ext' => '',
            'width' => 0,
            'height' => 0,
            'error' => $error,
        ];
    }
}
