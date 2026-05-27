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
    /**
     * Pre-computed bcrypt hash of the literal string "password".
     * Avoids needing the UserPasswordHasher service inside the factory
     * (factories cannot easily access protected KernelTestCase::getContainer()).
     * Tests that need to authenticate should use KernelBrowser::loginUser(),
     * which bypasses password verification.
     */
    private const PASSWORD_HASH = '$2y$13$Q1FUqHl4PvFb1Y5J4lFcJOQpFvKxN4VrDS3uH3uG4l9wXyZ9pX0qK';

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
            'password' => self::PASSWORD_HASH,
        ];
    }
}
