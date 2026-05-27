<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\ApiClient;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;

/**
 * @extends PersistentProxyObjectFactory<ApiClient>
 */
final class ApiClientFactory extends PersistentProxyObjectFactory
{
    /**
     * Pre-computed bcrypt hash of the literal string "secret".
     * Avoids needing the PasswordHasher service inside the factory.
     */
    private const SECRET_HASH = '$2y$13$Q1FUqHl4PvFb1Y5J4lFcJOQpFvKxN4VrDS3uH3uG4l9wXyZ9pX0qK';

    public static function class(): string
    {
        return ApiClient::class;
    }

    protected function defaults(): array
    {
        return [
            'name' => self::faker()->unique()->word(),
            'clientId' => self::faker()->unique()->bothify('client-########'),
            'secret' => self::SECRET_HASH,
            'enabled' => true,
        ];
    }
}
