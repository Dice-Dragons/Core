<?php

declare(strict_types=1);

namespace cv6\Core\XF\Admin\Controller;

use cv6\Core\Service\Asset\Manager as AssetManager;

use function array_merge;

class AssetController extends XFCP_AssetController
{
    public function actionUpload()
    {
        $type = $this->filter('type', 'str');

        /** @var AssetManager $assetManager */
        $assetManager = $this->service(AssetManager::class);
        $resolved = $assetManager->resolveType($type);

        if ($resolved === null) {
            return parent::actionUpload();
        }

        $this->assertPostOnly();

        if (!\XF::visitor()->hasAdminPermission($resolved['permission'])) {
            return $this->noPermission();
        }

        $asset = $this->request->getFile('upload');
        if (!$asset) {
            return $this->error(\XF::phrase('please_complete_required_fields'));
        }

        $result = $assetManager->upload($type, $asset);
        if (!$result['ok']) {
            return $this->error($result['error'] ?: \XF::phrase('new_asset_could_not_be_processed'));
        }

        $message = $this->message(\XF::phrase('asset_uploaded_successfully'));
        $message->setJsonParam('path', $result['url']);
        $message->setJsonParam('width', $result['width']);
        $message->setJsonParam('height', $result['height']);
        return $message;
    }

    protected function getAssetPermissionMap(): array
    {
        /** @var AssetManager $assetManager */
        $assetManager = $this->service(AssetManager::class);

        return array_merge(
            $assetManager->getStaticPermissionMap(),
            parent::getAssetPermissionMap()
        );
    }
}
