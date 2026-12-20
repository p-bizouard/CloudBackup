<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\Kubeconfig;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;

/**
 * @extends PersistentProxyObjectFactory<Kubeconfig>
 */
final class KubeconfigFactory extends PersistentProxyObjectFactory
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
