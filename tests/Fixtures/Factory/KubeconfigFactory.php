<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use Zenstruck\Foundry\Persistence\PersistentObjectFactory;
use App\Entity\Kubeconfig;

/**
 * @extends PersistentObjectFactory<Kubeconfig>
 */
final class KubeconfigFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Kubeconfig::class;
    }

    protected function defaults(): array
    {
        return [
            'name' => self::faker()->unique()->word(),
        ];
    }
}
