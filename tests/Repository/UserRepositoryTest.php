<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Fixtures\Factory\UserFactory;
use App\Tests\KernelTestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

final class UserRepositoryTest extends KernelTestCase
{
    public function testUpgradePasswordStoresTheNewHash(): void
    {
        $user = UserFactory::createOne()->_real();

        self::getContainer()->get(UserRepository::class)->upgradePassword($user, 'new-hash');
        $this->em()->clear();

        $this->assertSame('new-hash', $this->em()->find(User::class, $user->getId())?->getPassword());
    }

    public function testUpgradePasswordRejectsOtherUserClasses(): void
    {
        $foreign = new class implements PasswordAuthenticatedUserInterface {
            public function getPassword(): ?string
            {
                return null;
            }
        };

        $this->expectException(UnsupportedUserException::class);
        $this->expectExceptionMessage(\sprintf('Instances of "%s" are not supported.', $foreign::class));

        self::getContainer()->get(UserRepository::class)->upgradePassword($foreign, 'new-hash');
    }
}
