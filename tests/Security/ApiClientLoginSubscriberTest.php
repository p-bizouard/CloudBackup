<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\ApiClient;
use App\Entity\User;
use App\Security\ApiClientLoginSubscriber;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

final class ApiClientLoginSubscriberTest extends TestCase
{
    use LoginSuccessEvents;

    public function testListensToLoginSuccess(): void
    {
        $this->assertSame([LoginSuccessEvent::class => 'onLoginSuccess'], ApiClientLoginSubscriber::getSubscribedEvents());
    }

    public function testStampsTheLastUseOfAnApiClient(): void
    {
        $client = new ApiClient();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('flush');
        $before = new DateTimeImmutable();

        new ApiClientLoginSubscriber($em)->onLoginSuccess($this->loginSuccessEvent($client, new UsernamePasswordToken($client, 'api', ['ROLE_API'])));

        $this->assertGreaterThanOrEqual($before, $client->getLastUsedAt());
    }

    public function testIgnoresAdminUsers(): void
    {
        $user = new User()->setEmail('admin@example.test');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');

        new ApiClientLoginSubscriber($em)->onLoginSuccess($this->loginSuccessEvent($user, new UsernamePasswordToken($user, 'main', ['ROLE_ADMIN'])));
    }
}
