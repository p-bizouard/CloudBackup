<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Repository\BackupRepository;
use App\Tests\Fixtures\Factory\BackupConfigurationFactory;
use App\Tests\Fixtures\Factory\BackupFactory;
use App\Tests\KernelTestCase;
use DateTime;

final class BackupRepositoryTest extends KernelTestCase
{
    private const string TWO_DAYS_AGO = '-2 days';
    private const string YESTERDAY = '-1 day';

    private BackupRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(BackupRepository::class);
    }

    private function backup(BackupConfiguration $configuration, string $place, string $createdAt): Backup
    {
        return BackupFactory::createOne([
            'backupConfiguration' => $configuration,
            'currentPlace' => $place,
            'createdAt' => new DateTime($createdAt),
        ])->_real();
    }

    public function testCountsOnlyFailuresSinceTheLastSuccessOfTheSameConfiguration(): void
    {
        $configuration = BackupConfigurationFactory::createOne()->_real();
        $other = BackupConfigurationFactory::createOne()->_real();
        $this->backup($configuration, 'failed', '-5 days');
        $this->backup($configuration, 'backuped', '-3 days');
        $this->backup($configuration, 'failed', self::TWO_DAYS_AGO);
        $this->backup($configuration, 'failed', self::YESTERDAY);
        $this->backup($other, 'failed', self::YESTERDAY);
        $current = $this->backup($configuration, 'initialized', 'now');

        $this->assertSame(2, $this->repository->countFailedBackupsSinceLastSuccess($current));
    }

    public function testCountsEveryFailureWhenThereWasNeverASuccess(): void
    {
        $configuration = BackupConfigurationFactory::createOne()->_real();
        $this->backup($configuration, 'failed', self::TWO_DAYS_AGO);
        $this->backup($configuration, 'failed', self::YESTERDAY);
        $current = $this->backup($configuration, 'failed', 'now');

        $this->assertSame(2, $this->repository->countFailedBackupsSinceLastSuccess($current));
    }

    public function testFindLatestSuccessfulReturnsTheNewestBackupedOfTheConfiguration(): void
    {
        $configuration = BackupConfigurationFactory::createOne()->_real();
        $other = BackupConfigurationFactory::createOne()->_real();
        $this->backup($configuration, 'backuped', '-3 days');
        $latest = $this->backup($configuration, 'backuped', self::TWO_DAYS_AGO);
        $this->backup($configuration, 'failed', self::YESTERDAY);
        $this->backup($other, 'backuped', 'now');

        $this->assertSame($latest->getId(), $this->repository->findLatestSuccessful($configuration)?->getId());
    }

    public function testFindLatestSuccessfulReturnsNullWithoutSuccess(): void
    {
        $configuration = BackupConfigurationFactory::createOne()->_real();
        $this->backup($configuration, 'failed', self::YESTERDAY);

        $this->assertNull($this->repository->findLatestSuccessful($configuration));
    }
}
