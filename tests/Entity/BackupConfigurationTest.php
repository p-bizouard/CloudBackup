<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Host;
use App\Entity\OSInstance;
use App\Entity\OSProject;
use App\Entity\Storage;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BackupConfigurationTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function resticForgetArgsProvider(): iterable
    {
        yield 'both kept' => [7, 4, '--keep-daily 7 --keep-weekly 4'];
        yield 'weekly only' => [0, 4, ' --keep-weekly 4'];
        yield 'daily only' => [7, 0, '--keep-daily 7 '];
        yield 'none' => [0, 0, ' '];
    }

    #[DataProvider('resticForgetArgsProvider')]
    public function testResticForgetArgsKeepsEachPeriodOnItsOwnSetting(int $keepDaily, int $keepWeekly, string $expected): void
    {
        $config = new BackupConfiguration()->setKeepDaily($keepDaily)->setKeepWeekly($keepWeekly);

        self::assertSame($expected, $config->getResticForgetArgs());
    }

    public function testSkipRcloneCheckDefaultsToFalse(): void
    {
        $config = new BackupConfiguration();

        self::assertFalse($config->isSkipRcloneCheck());
    }

    public function testSkipRcloneCheckSetterReturnsSelfAndPersistsValue(): void
    {
        $config = new BackupConfiguration();

        $result = $config->setSkipRcloneCheck(true);

        self::assertSame($config, $result);
        self::assertTrue($config->isSkipRcloneCheck());

        $config->setSkipRcloneCheck(false);
        self::assertFalse($config->isSkipRcloneCheck());
    }

    public function testGetKopiaEnvReturnsExpectedShape(): void
    {
        $storage = new Storage()
            ->setType(Storage::TYPE_KOPIA)
            ->setKopiaPassword('secret');

        $config = new BackupConfiguration()
            ->setStorage($storage);

        self::assertSame(['KOPIA_PASSWORD' => 'secret'], $config->getKopiaEnv());
    }

    public function testGetKopiaEnvReturnsEmptyArrayWhenNoStorage(): void
    {
        $config = new BackupConfiguration();

        self::assertSame([], $config->getKopiaEnv());
    }

    public function testGetKopiaEnvReturnsEmptyArrayWhenPasswordMissing(): void
    {
        $storage = new Storage()
            ->setType(Storage::TYPE_KOPIA);

        $config = new BackupConfiguration()
            ->setStorage($storage);

        self::assertSame([], $config->getKopiaEnv());
    }

    public function testKopiaCheckTagsRoundTrip(): void
    {
        $config = new BackupConfiguration();

        self::assertNull($config->getKopiaCheckTags());

        $result = $config->setKopiaCheckTags('workload:db');

        self::assertSame($config, $result);
        self::assertSame('workload:db', $config->getKopiaCheckTags());

        $config->setKopiaCheckTags(null);
        self::assertNull($config->getKopiaCheckTags());
    }
    public function testToStringUsesName(): void
    {
        $this->assertSame('', (string) new BackupConfiguration());
        $this->assertSame('db prod', (string) new BackupConfiguration()->setName('db prod'));
    }

    public function testBackupDateFormatIsOnlyDefinedForDailyPeriodicity(): void
    {
        $this->assertSame('Y-m-d', new BackupConfiguration()->setPeriodicity(BackupConfiguration::PERIODICITY_DAILY)->getBackupDateFormat());

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Invalid periodicity');

        new BackupConfiguration()->setPeriodicity('hourly')->getBackupDateFormat();
    }

    public function testAvailableChoices(): void
    {
        $this->assertSame([BackupConfiguration::PERIODICITY_DAILY], BackupConfiguration::getAvailablePeriodicity());
        $this->assertCount(12, BackupConfiguration::getAvailableTypes());
        $this->assertSame(
            [
                0 => BackupConfiguration::TYPE_OS_INSTANCE,
                1 => BackupConfiguration::TYPE_MYSQL,
                2 => BackupConfiguration::TYPE_SQL_SERVER,
                3 => BackupConfiguration::TYPE_POSTGRESQL,
                4 => BackupConfiguration::TYPE_SSHFS,
                5 => BackupConfiguration::TYPE_SSH_RESTIC,
                6 => BackupConfiguration::TYPE_READ_RESTIC,
                7 => BackupConfiguration::TYPE_READ_KOPIA,
                8 => BackupConfiguration::TYPE_SSH_CMD,
                11 => BackupConfiguration::TYPE_KUBECONFIG,
            ],
            BackupConfiguration::getAvailableTypesExept([BackupConfiguration::TYPE_RCLONE, BackupConfiguration::TYPE_SFTP]),
        );
    }

    /**
     * @return iterable<string, array{string, ?string, ?string}>
     */
    public static function extensionProvider(): iterable
    {
        yield 'os instance' => [BackupConfiguration::TYPE_OS_INSTANCE, null, 'qcow2'];
        yield 'mysql' => [BackupConfiguration::TYPE_MYSQL, null, 'sql'];
        yield 'sql server' => [BackupConfiguration::TYPE_SQL_SERVER, null, 'bak'];
        yield 'postgresql' => [BackupConfiguration::TYPE_POSTGRESQL, null, 'sqlc'];
        yield 'ssh command' => [BackupConfiguration::TYPE_SSH_CMD, null, 'dump'];
        yield 'sshfs has none' => [BackupConfiguration::TYPE_SSHFS, null, null];
        yield 'custom extension wins' => [BackupConfiguration::TYPE_MYSQL, 'sql.gz', 'sql.gz'];
    }

    #[DataProvider('extensionProvider')]
    public function testExtensionByType(string $type, ?string $customExtension, ?string $expected): void
    {
        $configuration = new BackupConfiguration()->setType($type)->setCustomExtension($customExtension);

        $this->assertSame($expected, $configuration->getExtension());
    }

    public function testResticEnvJoinsRepositoryAndSubPath(): void
    {
        $storage = new Storage()->setType(Storage::TYPE_RESTIC)->setResticRepo('s3:https://s3.example.test/bucket/')->setResticPassword('pw');

        $this->assertSame([], new BackupConfiguration()->getResticEnv());
        $this->assertSame([], new BackupConfiguration()->setStorage(new Storage())->getResticEnv());
        $this->assertSame(
            ['RESTIC_PASSWORD' => 'pw', 'RESTIC_REPOSITORY' => 's3:https://s3.example.test/bucket/web/files'],
            new BackupConfiguration()->setStorage($storage)->setStorageSubPath('/web/files/')->getResticEnv(),
        );
    }

    public function testBackupsAssociationAndLastBackup(): void
    {
        $configuration = new BackupConfiguration();
        $other = new BackupConfiguration();
        $first = new Backup();
        $second = new Backup();

        $this->assertNull($configuration->getLastBackup());
        $this->assertNull($configuration->getLatestBackup());

        $configuration->addBackup($first)->addBackup($first)->addBackup($second);
        $this->assertCount(2, $configuration->getBackups());
        $this->assertSame($configuration, $first->getBackupConfiguration());
        $this->assertSame($first, $configuration->getLastBackup());
        $this->assertSame($first, $configuration->getLatestBackup());

        $configuration->removeBackup($first);
        $this->assertNull($first->getBackupConfiguration());

        $second->setBackupConfiguration($other);
        $configuration->removeBackup($second);
        $this->assertSame($other, $second->getBackupConfiguration());
        $this->assertCount(0, $configuration->getBackups());
    }

    public function testEnabledFlag(): void
    {
        $configuration = new BackupConfiguration()->setEnabled(false);

        $this->assertFalse($configuration->getEnabled());
        $this->assertFalse($configuration->isEnabled());
    }

    public function testSecretsGatherEveryCredentialHandedToACommand(): void
    {
        $configuration = new BackupConfiguration()
            ->setHost(new Host()->setPassword('host-pass')->setPrivateKey('host-key'))
            ->setStorage(new Storage()
                ->setResticPassword('restic-pass')
                ->setAwsSecretAccessKey('aws-secret')
                ->setKopiaPassword('kopia-pass')
                ->setKopiaConnectArgs('--key=b2-secret')
                ->setOsProject(new OSProject()->setPassword('storage-os-pass')))
            ->setOsInstance(new OSInstance()->setOSProject(new OSProject()->setPassword('instance-os-pass')));

        $this->assertSame(
            ['host-pass', 'host-key', 'restic-pass', 'aws-secret', 'kopia-pass', '--key=b2-secret', 'storage-os-pass', 'instance-os-pass'],
            $configuration->getSecrets(),
        );
    }

    public function testSecretsAreEmptyWithoutCredentials(): void
    {
        $this->assertSame([], new BackupConfiguration()->setHost(new Host())->getSecrets());
        $this->assertSame([], new BackupConfiguration()->getSecrets());
    }
}
