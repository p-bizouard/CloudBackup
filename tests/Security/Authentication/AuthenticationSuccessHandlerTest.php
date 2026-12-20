<?php

declare(strict_types=1);

namespace App\Tests\Security\Authentication;

use App\Entity\ApiClient;
use App\Entity\User;
use App\Security\Authentication\AuthenticationSuccessHandler;
use App\Tests\Security\LoginSuccessEvents;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class AuthenticationSuccessHandlerTest extends TestCase
{
    use LoginSuccessEvents;

    private function handler(): AuthenticationSuccessHandler
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnMap([['admin_dashboard', [], UrlGeneratorInterface::ABSOLUTE_PATH, '/admin']]);

        return new AuthenticationSuccessHandler($urlGenerator);
    }

    private function admin(): User
    {
        return new User()->setEmail('admin@example.test');
    }

    public function testRedirectsToTheDashboardWithoutTargetPath(): void
    {
        $event = $this->loginSuccessEvent($this->admin(), new UsernamePasswordToken($this->admin(), 'main', ['ROLE_ADMIN']));

        $this->handler()->onLoginSuccessEvent($event);

        $this->assertInstanceOf(RedirectResponse::class, $event->getResponse());
        $this->assertSame('/admin', $event->getResponse()->getTargetUrl());
    }

    public function testRedirectsToThePageRequestedBeforeLogin(): void
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $request->getSession()->set('_security.main.target_path', '/admin?crudAction=index');
        $event = $this->loginSuccessEvent($this->admin(), new UsernamePasswordToken($this->admin(), 'main', ['ROLE_ADMIN']), $request);

        $this->handler()->onLoginSuccessEvent($event);

        $this->assertInstanceOf(RedirectResponse::class, $event->getResponse());
        $this->assertSame('/admin?crudAction=index', $event->getResponse()->getTargetUrl());
    }

    public function testOtherTokensGoToTheDashboard(): void
    {
        $event = $this->loginSuccessEvent($this->admin(), new NullToken());

        $this->handler()->onLoginSuccessEvent($event);

        $this->assertInstanceOf(RedirectResponse::class, $event->getResponse());
        $this->assertSame('/admin', $event->getResponse()->getTargetUrl());
    }

    public function testLeavesApiClientsWithoutRedirect(): void
    {
        $client = new ApiClient();
        $event = $this->loginSuccessEvent($client, new UsernamePasswordToken($client, 'api', ['ROLE_API']));

        $this->handler()->onLoginSuccessEvent($event);

        $this->assertNull($event->getResponse());
    }
}
