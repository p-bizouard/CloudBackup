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
        $this->assertTrue(password_verify(UserFactory::PLAIN_PASSWORD, $user->_real()->getPassword()));
    }
}
