<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Tests\Fixtures\Factory\UserFactory;
use App\Tests\WebTestCase;

final class UserCrudControllerTest extends WebTestCase
{
    use VisitsCrudPages;

    public function testPagesRender(): void
    {
        $client = $this->createAdminClient();
        $user = UserFactory::createOne(['email' => 'operator@example.test']);

        $this->assertCrudPagesRender($client, 'user', (int) $user->getId());
        $this->assertSelectorTextContains('body', 'operator@example.test');
    }

    public function testCreatedUsersAreAdministratorsWithAHashedPassword(): void
    {
        $client = $this->createAdminClient();
        $client->request('GET', $this->crudUrl('user', 'new'));

        $client->submitForm('saveAndReturn', ['User[email]' => 'new-admin@example.test', 'User[plainPassword]' => 'first-login-pass']);

        $this->assertResponseRedirects();
        $user = $this->repository(User::class)->findOneBy(['email' => 'new-admin@example.test']);
        $this->assertNotNull($user);
        $this->assertContains('ROLE_ADMIN', $user->getRoles());
        $this->assertTrue(password_verify('first-login-pass', (string) $user->getPassword()));
    }
}
