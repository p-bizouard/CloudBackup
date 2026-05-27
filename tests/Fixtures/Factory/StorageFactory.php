<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\Storage;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;

/**
 * @extends PersistentProxyObjectFactory<Storage>
 */
final class StorageFactory extends PersistentProxyObjectFactory
{
    public static function class(): string
    {
        return Storage::class;
    }

    public function restic(): static
    {
        return $this->with(['type' => Storage::TYPE_RESTIC]);
    }

    public function rclone(): static
    {
        return $this->with(['type' => Storage::TYPE_RCLONE]);
    }

    public function kopia(): static
    {
        return $this->with(['type' => Storage::TYPE_KOPIA]);
    }

    protected function defaults(): array
    {
        return [
            'name' => self::faker()->unique()->word(),
            'type' => self::faker()->randomElement(Storage::getAvailableTypes()),
        ];
    }
}
