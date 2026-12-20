<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\OSProject;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;

/**
 * @extends PersistentProxyObjectFactory<OSProject>
 */
final class OSProjectFactory extends PersistentProxyObjectFactory
{
    public static function class(): string
    {
        return OSProject::class;
    }

    protected function defaults(): array
    {
        return [
            'name' => self::faker()->unique()->company(),
            'authUrl' => 'https://keystone.example.test:5000/v3',
            'identityApiVersion' => 3,
            'userDomainName' => 'Default',
            'projectDomainName' => 'Default',
            'tenantId' => self::faker()->uuid(),
            'tenantName' => self::faker()->word(),
            'username' => self::faker()->userName(),
            'password' => self::faker()->password(),
        ];
    }
}
