<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use Zenstruck\Foundry\Persistence\PersistentObjectFactory;
use App\Entity\Backup;

/**
 * @extends PersistentObjectFactory<Backup>
 */
final class BackupFactory extends PersistentObjectFactory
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
