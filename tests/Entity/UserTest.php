<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testDefaults(): void
    {
        $user = new User();

        $this->assertNull($user->getId());
        $this->assertNull($user->getEmail());
        $this->assertSame('', (string) $user);
        $this->assertSame('', $user->getUsername());
        $this->assertSame('', $user->getUserIdentifier());
        $this->assertSame('', $user->getPassword());
        $this->assertSame(['ROLE_USER'], $user->getRoles());
        $this->assertNull($user->getSalt());
        $this->assertNull($user->getPlainPassword());
    }

    public function testAccessorsRoundTrip(): void
    {
        $user = (new User())
            ->setEmail('admin@example.test')
            ->setPassword('$2y$13$hashed');
        $user->setPlainPassword('plain');

        $this->assertSame('admin@example.test', $user->getEmail());
        $this->assertSame('admin@example.test', (string) $user);
        $this->assertSame('admin@example.test', $user->getUsername());
        $this->assertSame('admin@example.test', $user->getUserIdentifier());
        $this->assertSame('$2y$13$hashed', $user->getPassword());
        $this->assertSame('plain', $user->getPlainPassword());
    }

    public function testRolesAlwaysContainRoleUserWithoutDuplicates(): void
    {
        $user = (new User())->setRoles(['ROLE_ADMIN', 'ROLE_USER']);

        $this->assertEqualsCanonicalizing(['ROLE_ADMIN', 'ROLE_USER'], array_values($user->getRoles()));
        $this->assertCount(2, $user->getRoles());
    }

    public function testEraseCredentialsClearsPlainPassword(): void
    {
        $user = (new User())->setPassword('hashed');
        $user->setPlainPassword('plain');

        $user->eraseCredentials();

        $this->assertNull($user->getPlainPassword());
        $this->assertSame('hashed', $user->getPassword());
    }
}
