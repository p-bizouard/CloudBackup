<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\BackupConfiguration;
use App\Entity\Host;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HostTest extends TestCase
{
    public function testDefaults(): void
    {
        $host = new Host();

        $this->assertNull($host->getId());
        $this->assertNull($host->getPort());
        $this->assertNull($host->getPassword());
        $this->assertNull($host->getPrivateKey());
        $this->assertNull($host->getSshOptions());
        $this->assertSame('', (string) $host);
        $this->assertCount(0, $host->getBackupConfigurations());
    }

    public function testAccessorsRoundTrip(): void
    {
        $host = (new Host())
            ->setName('web-01')
            ->setSlug('web-01')
            ->setIp('10.0.0.12')
            ->setPort(2222)
            ->setLogin('backup')
            ->setPassword('pw')
            ->setPrivateKey('-----BEGIN OPENSSH PRIVATE KEY-----')
            ->setSshOptions('-o StrictHostKeyChecking=no');

        $this->assertSame('web-01', $host->getName());
        $this->assertSame('web-01', $host->getSlug());
        $this->assertSame('10.0.0.12', $host->getIp());
        $this->assertSame(2222, $host->getPort());
        $this->assertSame('backup', $host->getLogin());
        $this->assertSame('pw', $host->getPassword());
        $this->assertSame('-----BEGIN OPENSSH PRIVATE KEY-----', $host->getPrivateKey());
        $this->assertSame('-o StrictHostKeyChecking=no', $host->getSshOptions());
        $this->assertSame('web-01', (string) $host);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function sshOptionsProvider(): iterable
    {
        yield 'empty' => ['', true];
        yield 'typical options' => ['-o StrictHostKeyChecking=no -o ConnectTimeout=10', true];
        yield 'path and comma' => ['-i /root/.ssh/id,-p 22', true];
        yield 'semicolon injection' => ['-o X=1; rm -rf /', false];
        yield 'command substitution' => ['$(whoami)', false];
        yield 'pipe' => ['a | b', false];
    }

    #[DataProvider('sshOptionsProvider')]
    public function testSshOptionsPattern(string $options, bool $valid): void
    {
        $this->assertSame($valid, 1 === preg_match(Host::SSH_OPTIONS_PATTERN, $options));
    }

    public function testAddBackupConfigurationSetsOwningSideOnce(): void
    {
        $host = new Host();
        $configuration = new BackupConfiguration();

        $host->addBackupConfiguration($configuration);
        $host->addBackupConfiguration($configuration);

        $this->assertCount(1, $host->getBackupConfigurations());
        $this->assertSame($host, $configuration->getHost());
    }

    public function testRemoveBackupConfigurationClearsOwningSide(): void
    {
        $host = new Host();
        $configuration = new BackupConfiguration();
        $host->addBackupConfiguration($configuration);

        $host->removeBackupConfiguration($configuration);

        $this->assertCount(0, $host->getBackupConfigurations());
        $this->assertNull($configuration->getHost());
    }

    public function testRemoveKeepsOwningSideWhenReassigned(): void
    {
        $host = new Host();
        $other = new Host();
        $configuration = new BackupConfiguration();
        $host->addBackupConfiguration($configuration);
        $configuration->setHost($other);

        $host->removeBackupConfiguration($configuration);

        $this->assertSame($other, $configuration->getHost());
    }
}
