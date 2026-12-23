<?php

declare(strict_types=1);

namespace cv6\Core\Cron;

use cv6\Core\Service\Asset\Manager as AssetManager;

class AssetCleanup
{
    public static function runDaily(): void
    {
        /** @var AssetManager $assetManager */
        $assetManager = \XF::app()->service(AssetManager::class);
        $assetManager->cleanupOrphanedTempFiles();
    }
}
