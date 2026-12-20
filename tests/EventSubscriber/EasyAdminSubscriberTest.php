<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Entity\Host;
use App\Entity\User;
use App\EventSubscriber\EasyAdminSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Event\BeforeEntityPersistedEvent;
use EasyCorp\Bundle\EasyAdminBundle\Event\BeforeEntityUpdatedEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class EasyAdminSubscriberTest extends TestCase
{
    private function subscriber(EntityManagerInterface $em): EasyAdminSubscriber
    {
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturnCallback(static fn (User $user, string $plain): string => 'hashed:'.$plain);

        return new EasyAdminSubscriber($em, $hasher);
    }

    /** @return BeforeEntityPersistedEvent<object> */
    private function persisted(object $entity): BeforeEntityPersistedEvent
    {
        return new BeforeEntityPersistedEvent($entity);
    }

    /** @return BeforeEntityUpdatedEvent<object> */
    private function updated(object $entity): BeforeEntityUpdatedEvent
    {
        return new BeforeEntityUpdatedEvent($entity);
    }

    public function testSubscribesToEasyAdminPersistAndUpdate(): void
    {
        $this->assertSame([
            BeforeEntityPersistedEvent::class => ['addUser'],
            BeforeEntityUpdatedEvent::class => ['updateUser'],
        ], EasyAdminSubscriber::getSubscribedEvents());
    }

    public function testHashesThePlainPasswordOfANewUser(): void
    {
        $user = new User();
        $user->setPlainPassword('s3cret-pass');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist')->with($user);
        $em->expects($this->once())->method('flush');

        $this->subscriber($em)->addUser($this->persisted($user));

        $this->assertSame('hashed:s3cret-pass', $user->getPassword());
        $this->assertNull($user->getPlainPassword());
        $this->assertStringNotContainsString('s:11:"s3cret-pass"', serialize($user));
    }

    public function testHashesTheNewPlainPasswordOnUpdate(): void
    {
        $user = new User();
        $user->setPlainPassword('rotated-pass');

        $this->subscriber($this->createStub(EntityManagerInterface::class))->updateUser($this->updated($user));

        $this->assertSame('hashed:rotated-pass', $user->getPassword());
        $this->assertNull($user->getPlainPassword());
        $this->assertStringNotContainsString('s:12:"rotated-pass"', serialize($user));
    }

    public function testKeepsThePasswordWhenNoPlainPasswordWasTyped(): void
    {
        $user = new User()->setPassword('existing-hash');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');

        $this->subscriber($em)->updateUser($this->updated($user));

        $this->assertSame('existing-hash', $user->getPassword());
    }

    public function testNewUserWithoutPasswordGetsTheHashOfARandomSecret(): void
    {
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->expects($this->once())
            ->method('hashPassword')
            ->with($this->isInstanceOf(User::class), $this->matchesRegularExpression('/^[0-9a-f]{64}$/'))
            ->willReturn('random-hash');
        $user = new User()->setEmail('cas-user@example.test');

        new EasyAdminSubscriber($this->createStub(EntityManagerInterface::class), $hasher)->addUser($this->persisted($user));

        $this->assertSame('random-hash', $user->getPassword());
    }

    public function testNewUserKeepsAPasswordAlreadyHashed(): void
    {
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->expects($this->never())->method('hashPassword');
        $user = new User()->setEmail('local@example.test')->setPassword('existing-hash');

        new EasyAdminSubscriber($this->createStub(EntityManagerInterface::class), $hasher)->addUser($this->persisted($user));

        $this->assertSame('existing-hash', $user->getPassword());
    }

    public function testIgnoresOtherEntities(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('persist');
        $subscriber = $this->subscriber($em);

        $subscriber->addUser($this->persisted(new Host()));
        $subscriber->updateUser($this->updated(new Host()));
    }
}
