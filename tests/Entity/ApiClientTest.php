<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\ApiClient;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ApiClientTest extends TestCase
{
    public function testDefaults(): void
    {
        $client = new ApiClient();

        $this->assertNull($client->getId());
        $this->assertNull($client->getName());
        $this->assertNull($client->getClientId());
        $this->assertNull($client->getSecret());
        $this->assertTrue($client->isEnabled());
        $this->assertNull($client->getLastUsedAt());
        $this->assertNull($client->getPlainSecret());
        $this->assertSame('', (string) $client);
        $this->assertSame('', $client->getUserIdentifier());
    }

    public function testAccessorsRoundTrip(): void
    {
        $lastUsedAt = new DateTimeImmutable('2026-03-04 05:06:07');
        $client = (new ApiClient())
            ->setName('inventory-bot')
            ->setClientId('cid-7f3a')
            ->setSecret('$2y$13$hashedsecret')
            ->setEnabled(false)
            ->setLastUsedAt($lastUsedAt)
            ->setPlainSecret('plain-s3cret');

        $this->assertSame('inventory-bot', $client->getName());
        $this->assertSame('cid-7f3a', $client->getClientId());
        $this->assertSame('$2y$13$hashedsecret', $client->getSecret());
        $this->assertFalse($client->isEnabled());
        $this->assertSame($lastUsedAt, $client->getLastUsedAt());
        $this->assertSame('plain-s3cret', $client->getPlainSecret());
        $this->assertSame('inventory-bot', (string) $client);
    }

    public function testSecurityContract(): void
    {
        $client = (new ApiClient())->setClientId('cid-7f3a')->setSecret('hashed');

        $this->assertSame('hashed', $client->getPassword());
        $this->assertSame(['ROLE_API'], $client->getRoles());
        $this->assertSame('cid-7f3a', $client->getUserIdentifier());
    }

    public function testEraseCredentialsClearsOnlyPlainSecret(): void
    {
        $client = (new ApiClient())->setSecret('hashed')->setPlainSecret('plain');

        $client->eraseCredentials();

        $this->assertNull($client->getPlainSecret());
        $this->assertSame('hashed', $client->getSecret());
    }
}
