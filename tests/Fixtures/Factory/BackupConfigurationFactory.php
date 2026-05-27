<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\BackupConfiguration;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;

/**
 * @extends PersistentProxyObjectFactory<BackupConfiguration>
 */
final class BackupConfigurationFactory extends PersistentProxyObjectFactory
{
    public static function class(): string
    {
        return BackupConfiguration::class;
    }

    public function osInstance(): static
    {
        return $this->with([
            'type' => BackupConfiguration::TYPE_OS_INSTANCE,
            'osInstance' => OSInstanceFactory::new(),
        ]);
    }

    public function mysql(): static
    {
        return $this->with([
            'type' => BackupConfiguration::TYPE_MYSQL,
            'host' => HostFactory::new(),
        ]);
    }

    public function sqlServer(): static
    {
        return $this->with([
            'type' => BackupConfiguration::TYPE_SQL_SERVER,
            'host' => HostFactory::new(),
        ]);
    }

    public function postgresql(): static
    {
        return $this->with([
            'type' => BackupConfiguration::TYPE_POSTGRESQL,
            'host' => HostFactory::new(),
        ]);
    }

    public function sshfs(): static
    {
        return $this->with([
            'type' => BackupConfiguration::TYPE_SSHFS,
            'host' => HostFactory::new(),
        ]);
    }

    public function sshRestic(): static
    {
        return $this->with([
            'type' => BackupConfiguration::TYPE_SSH_RESTIC,
            'host' => HostFactory::new(),
        ]);
    }

    public function readRestic(): static
    {
        return $this->with(['type' => BackupConfiguration::TYPE_READ_RESTIC]);
    }

    public function readKopia(): static
    {
        return $this->with(['type' => BackupConfiguration::TYPE_READ_KOPIA]);
    }

    public function sshCmd(): static
    {
        return $this->with([
            'type' => BackupConfiguration::TYPE_SSH_CMD,
            'host' => HostFactory::new(),
        ]);
    }

    public function sftp(): static
    {
        return $this->with([
            'type' => BackupConfiguration::TYPE_SFTP,
            'host' => HostFactory::new(),
        ]);
    }

    public function rclone(): static
    {
        return $this->with([
            'type' => BackupConfiguration::TYPE_RCLONE,
            'storage' => StorageFactory::new()->rclone(),
        ]);
    }

    public function kubeconfig(): static
    {
        return $this->with([
            'type' => BackupConfiguration::TYPE_KUBECONFIG,
            'kubeconfig' => KubeconfigFactory::new(),
        ]);
    }

    public function daily(): static
    {
        return $this->with(['periodicity' => BackupConfiguration::PERIODICITY_DAILY]);
    }

    protected function defaults(): array
    {
        return [
            'name' => self::faker()->unique()->word(),
            'type' => BackupConfiguration::TYPE_RCLONE,
            'periodicity' => BackupConfiguration::PERIODICITY_DAILY,
            'storage' => StorageFactory::new()->rclone(),
            'osInstance' => OSInstanceFactory::new(),
            'keepDaily' => 7,
            'keepWeekly' => 4,
            'enabled' => true,
            'skipRcloneCheck' => false,
            'notifyEvery' => 1,
        ];
    }
}
