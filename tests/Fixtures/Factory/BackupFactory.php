<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\Backup;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;

/**
 * @extends PersistentProxyObjectFactory<Backup>
 */
final class BackupFactory extends PersistentProxyObjectFactory
{
    public static function class(): string
    {
        return Backup::class;
    }

    public function success(): static
    {
        return $this->with(['currentPlace' => 'backuped']);
    }

    public function failed(): static
    {
        return $this->with(['currentPlace' => 'failed']);
    }

    public function running(): static
    {
        return $this->with(['currentPlace' => 'dump']);
    }

    protected function defaults(): array
    {
        return [
            'currentPlace' => 'initialized',
            'backupConfiguration' => BackupConfigurationFactory::new(),
        ];
    }
}
