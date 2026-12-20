<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\OSInstance;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;

/**
 * @extends PersistentProxyObjectFactory<OSInstance>
 */
final class OSInstanceFactory extends PersistentProxyObjectFactory
{
    public static function class(): string
    {
        return OSInstance::class;
    }

    protected function defaults(): array
    {
        return [
            'id' => self::faker()->uuid(),
            'name' => self::faker()->unique()->word(),
            'osRegionName' => self::faker()->randomElement(['GRA', 'SBG', 'BHS', 'DE']),
            'osProject' => OSProjectFactory::new(),
        ];
    }
}
