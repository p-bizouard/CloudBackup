<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\BackupConfiguration;
use App\Tests\KernelTestCase;

final class BackupConfigurationFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsBackupConfiguration(): void
    {
        $config = BackupConfigurationFactory::createOne();

        $this->assertNotNull($config->getId());
        $this->assertNotNull($config->_real()->getName());
        $this->assertNotEmpty($config->_real()->getType());
        $this->assertNotNull($config->_real()->getStorage());
    }

    public function testOsInstanceStateSetsTypeOsInstance(): void
    {
        $config = BackupConfigurationFactory::new()->osInstance()->create();

        $this->assertSame(BackupConfiguration::TYPE_OS_INSTANCE, $config->_real()->getType());
    }

    public function testMysqlStateSetsTypeMysql(): void
    {
        $config = BackupConfigurationFactory::new()->mysql()->create();

        $this->assertSame(BackupConfiguration::TYPE_MYSQL, $config->_real()->getType());
    }

    public function testSqlServerStateSetsTypeSqlServer(): void
    {
        $config = BackupConfigurationFactory::new()->sqlServer()->create();

        $this->assertSame(BackupConfiguration::TYPE_SQL_SERVER, $config->_real()->getType());
    }

    public function testPostgresqlStateSetsTypePostgresql(): void
    {
        $config = BackupConfigurationFactory::new()->postgresql()->create();

        $this->assertSame(BackupConfiguration::TYPE_POSTGRESQL, $config->_real()->getType());
    }

    public function testSshfsStateSetsTypeSshfs(): void
    {
        $config = BackupConfigurationFactory::new()->sshfs()->create();

        $this->assertSame(BackupConfiguration::TYPE_SSHFS, $config->_real()->getType());
    }

    public function testSshResticStateSetsTypeSshRestic(): void
    {
        $config = BackupConfigurationFactory::new()->sshRestic()->create();

        $this->assertSame(BackupConfiguration::TYPE_SSH_RESTIC, $config->_real()->getType());
    }

    public function testReadResticStateSetsTypeReadRestic(): void
    {
        $config = BackupConfigurationFactory::new()->readRestic()->create();

        $this->assertSame(BackupConfiguration::TYPE_READ_RESTIC, $config->_real()->getType());
    }

    public function testReadKopiaStateSetsTypeReadKopia(): void
    {
        $config = BackupConfigurationFactory::new()->readKopia()->create();

        $this->assertSame(BackupConfiguration::TYPE_READ_KOPIA, $config->_real()->getType());
    }

    public function testSshCmdStateSetsTypeSshCmd(): void
    {
        $config = BackupConfigurationFactory::new()->sshCmd()->create();

        $this->assertSame(BackupConfiguration::TYPE_SSH_CMD, $config->_real()->getType());
    }

    public function testSftpStateSetsTypeSftp(): void
    {
        $config = BackupConfigurationFactory::new()->sftp()->create();

        $this->assertSame(BackupConfiguration::TYPE_SFTP, $config->_real()->getType());
    }

    public function testRcloneStateSetsTypeRclone(): void
    {
        $config = BackupConfigurationFactory::new()->rclone()->create();

        $this->assertSame(BackupConfiguration::TYPE_RCLONE, $config->_real()->getType());
    }

    public function testKubeconfigStateSetsTypeKubeconfig(): void
    {
        $config = BackupConfigurationFactory::new()->kubeconfig()->create();

        $this->assertSame(BackupConfiguration::TYPE_KUBECONFIG, $config->_real()->getType());
    }

    public function testDailyStateSetsPeriodicityDaily(): void
    {
        $config = BackupConfigurationFactory::new()->daily()->create();

        $this->assertSame(BackupConfiguration::PERIODICITY_DAILY, $config->_real()->getPeriodicity());
    }
}
