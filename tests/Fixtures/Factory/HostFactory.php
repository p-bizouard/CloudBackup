<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use Zenstruck\Foundry\Persistence\PersistentObjectFactory;
use App\Entity\Host;

/**
 * @extends PersistentObjectFactory<Host>
 */
final class HostFactory extends PersistentObjectFactory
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
