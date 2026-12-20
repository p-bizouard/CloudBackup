<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\User;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;

/**
 * @extends PersistentProxyObjectFactory<User>
 */
final class UserFactory extends PersistentProxyObjectFactory
{
    public const string PLAIN_PASSWORD = 'password';
    private const string PLAIN_PASSWORD_BCRYPT_HASH = '$2y$04$aupjRdTRuC.6sPvStAIi8eW2thiF9QbS/my9XhA5dKq0Y4aujr5pa';

    public static function class(): string
    {
        return User::class;
    }

    public function admin(): static
    {
        return $this->with(['roles' => ['ROLE_ADMIN']]);
    }

    protected function defaults(): array
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'roles' => ['ROLE_USER'],
            'password' => self::PLAIN_PASSWORD_BCRYPT_HASH,
        ];
    }
}
