<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\Host;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;

/**
 * @extends PersistentProxyObjectFactory<Host>
 */
final class HostFactory extends PersistentProxyObjectFactory
{
    public static function class(): string
    {
        return Host::class;
    }

    protected function defaults(): array
    {
        return [
            'name' => self::faker()->unique()->domainName(),
            'ip' => '127.0.0.1',
            'login' => 'root',
        ];
    }
}
