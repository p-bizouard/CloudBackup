<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Controller\Admin\UserCrudController;
use App\Entity\User;
use App\Tests\Fixtures\Factory\UserFactory;
use App\Tests\WebTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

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
    public function testCreationWithoutPasswordIsRefusedWithAFormError(): void
    {
        $client = $this->createAdminClient();
        $client->request('GET', $this->crudUrl('user', 'new'));

        $client->submitForm('saveAndReturn', ['User[email]' => 'no-password@example.test', 'User[plainPassword]' => '']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorExists('.invalid-feedback, .form-error-message');
        $this->assertNull($this->repository(User::class)->findOneBy(['email' => 'no-password@example.test']));
    }

    public function testPersistingAUserWithoutPasswordStoresAnUnknownHash(): void
    {
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->expects($this->once())
            ->method('hashPassword')
            ->with($this->isInstanceOf(User::class), $this->matchesRegularExpression('/^[0-9a-f]{64}$/'))
            ->willReturn('random-hash');
        $user = new User()->setEmail('cas-user@example.test');

        new UserCrudController($hasher)->persistEntity($this->createStub(EntityManagerInterface::class), $user);

        $this->assertSame('random-hash', $user->getPassword());
    }

    public function testPersistingKeepsAPasswordAlreadyHashed(): void
    {
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->expects($this->never())->method('hashPassword');
        $user = new User()->setEmail('local@example.test')->setPassword('existing-hash');

        new UserCrudController($hasher)->persistEntity($this->createStub(EntityManagerInterface::class), $user);

        $this->assertSame('existing-hash', $user->getPassword());
    }
}
