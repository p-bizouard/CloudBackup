<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\BackupConfiguration;
use App\Repository\BackupConfigurationRepository;
use App\Tests\Fixtures\Factory\BackupConfigurationFactory;
use App\Tests\Fixtures\Factory\BackupFactory;
use App\Tests\KernelTestCase;

final class BackupConfigurationRepositoryTest extends KernelTestCase
{
    public function testEnabledConfigurationsComeWithTheirLatestBackupOnlyOrderedByTypeThenName(): void
    {
        $withBackups = BackupConfigurationFactory::new()->mysql()->create(['name' => 'zeta'])->_real();
        $withoutBackup = BackupConfigurationFactory::new()->mysql()->create(['name' => 'alpha'])->_real();
        $rclone = BackupConfigurationFactory::new()->rclone()->create(['name' => 'beta'])->_real();
        BackupConfigurationFactory::new()->mysql()->create(['name' => 'disabled', 'enabled' => false]);
        BackupFactory::createOne(['backupConfiguration' => $withBackups, 'currentPlace' => 'backuped']);
        $latest = BackupFactory::createOne(['backupConfiguration' => $withBackups, 'currentPlace' => 'failed'])->_real();
        BackupFactory::createOne(['backupConfiguration' => $rclone]);
        $this->em()->clear();

        $configurations = self::getContainer()->get(BackupConfigurationRepository::class)->findEnabledWithLatestBackupOnly();

        $this->assertSame(
            [[BackupConfiguration::TYPE_MYSQL, 'alpha'], [BackupConfiguration::TYPE_MYSQL, 'zeta'], [BackupConfiguration::TYPE_RCLONE, 'beta']],
            array_map(static fn (BackupConfiguration $configuration): array => [$configuration->getType(), $configuration->getName()], $configurations),
        );
        $this->assertSame($withoutBackup->getId(), $configurations[0]->getId());
        $this->assertCount(0, $configurations[0]->getBackups());
        $this->assertSame([$latest->getId()], $configurations[1]->getBackups()->map(static fn ($backup) => $backup->getId())->getValues());
        $this->assertCount(1, $configurations[2]->getBackups());
    }
}
