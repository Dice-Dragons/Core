<?php

declare(strict_types=1);

namespace cv6\Core;

use cv6\Core\Setup\SetupTrait;
use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;

class Setup extends AbstractSetup
{
    use StepRunnerInstallTrait;
    use StepRunnerUpgradeTrait;
    use StepRunnerUninstallTrait;
    use SetupTrait;

    public function installStep1(): void
    {
        $this->applyAdminDefaultPermission('cv6Ai', 'useAi');
    }

    public function upgrade1070070Step1(): void
    {
        $this->applyAdminDefaultPermission('cv6Ai', 'useAi');
    }

    public function uninstallStep1(): void
    {
        $this->db()->delete(
            'xf_permission_entry',
            'permission_group_id = ? AND permission_id = ?',
            ['cv6Ai', 'useAi']
        );
    }
}
