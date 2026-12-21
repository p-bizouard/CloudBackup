<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use Zenstruck\Foundry\Persistence\PersistentObjectFactory;
use App\Entity\OSInstance;

/**
 * @extends PersistentObjectFactory<OSInstance>
 */
final class OSInstanceFactory extends PersistentObjectFactory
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
