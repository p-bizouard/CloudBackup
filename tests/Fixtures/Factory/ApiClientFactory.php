<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use Zenstruck\Foundry\Persistence\PersistentObjectFactory;
use App\Entity\ApiClient;

/**
 * @extends PersistentObjectFactory<ApiClient>
 */
final class ApiClientFactory extends PersistentObjectFactory
{
    public const string PLAIN_SECRET = 'secret';
    private const string PLAIN_SECRET_BCRYPT_HASH = '$2y$04$HpK2zr7ZF9I0LyL4adukq.Gzd/nAhoeoR/rbAiKRWLLZj6Iktyq4C';

    public static function class(): string
    {
        return ApiClient::class;
    }

    protected function defaults(): array
    {
        return [
            'name' => self::faker()->unique()->word(),
            'clientId' => self::faker()->unique()->bothify('client-########'),
            'secret' => self::PLAIN_SECRET_BCRYPT_HASH,
            'enabled' => true,
        ];
    }
}
