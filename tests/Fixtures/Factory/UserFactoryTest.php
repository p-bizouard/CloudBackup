<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Tests\KernelTestCase;

final class UserFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsUser(): void
    {
        $user = UserFactory::createOne();

        $this->assertNotNull($user->getId());
        $this->assertNotNull($user->_real()->getEmail());
    }

    public function testAdminStateAssignsRoleAdmin(): void
    {
        $user = UserFactory::new()->admin()->create();

        $this->assertContains('ROLE_ADMIN', $user->_real()->getRoles());
    }
}
