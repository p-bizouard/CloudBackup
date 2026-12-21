<?php

namespace App\Service\Inventory\Builder;

use App\ApiModel\InventoryEntry;
use App\ApiModel\OsInstanceEntry;
use App\ApiModel\OsProjectEntry;
use App\Entity\BackupConfiguration;
use App\Entity\OSInstance;
use App\Entity\OSProject;
use App\Service\Inventory\BackupConfigurationInventoryBuilderInterface;

final class OsInstanceInventoryBuilder implements BackupConfigurationInventoryBuilderInterface
{
    public function supports(BackupConfiguration $backupConfiguration): bool
    {
        return BackupConfiguration::TYPE_OS_INSTANCE === $backupConfiguration->getType()
            && $backupConfiguration->getOsInstance() instanceof OSInstance;
    }

    public function apply(BackupConfiguration $backupConfiguration, InventoryEntry $inventoryEntry): void
    {
        $osInstance = $backupConfiguration->getOsInstance();
        if (!$osInstance instanceof OSInstance) {
            return;
        }

        $osProject = $osInstance->getOSProject();
        $inventoryEntry->osInstance = new OsInstanceEntry(
            name: $osInstance->getName(),
            id: $osInstance->getId(),
            osRegionName: $osInstance->getOSRegionName(),
            osProject: $osProject instanceof OSProject ? new OsProjectEntry(
                name: $osProject->getName(),
                tenantId: $osProject->getTenantId(),
            ) : null,
        );
    }
}
