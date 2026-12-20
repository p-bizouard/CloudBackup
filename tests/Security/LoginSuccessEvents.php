<?php

declare(strict_types=1);

namespace App\Tests\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

trait LoginSuccessEvents
{
    private function loginSuccessEvent(UserInterface $user, TokenInterface $token, ?Request $request = null): LoginSuccessEvent
    {
        if (null === $request) {
            $request = new Request();
            $request->setSession(new Session(new MockArraySessionStorage()));
        }

        return new LoginSuccessEvent(
            $this->createStub(AuthenticatorInterface::class),
            new SelfValidatingPassport(new UserBadge('someone', static fn (): UserInterface => $user)),
            $token,
            $request,
            null,
            'main',
        );
    }
}
