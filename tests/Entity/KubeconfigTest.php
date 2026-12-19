<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\BackupConfiguration;
use App\Entity\Kubeconfig;
use PHPUnit\Framework\TestCase;

final class KubeconfigTest extends TestCase
{
    public function testAccessorsRoundTrip(): void
    {
        $kubeconfig = (new Kubeconfig())
            ->setName('prod-cluster')
            ->setSlug('prod-cluster')
            ->setKubeconfig("apiVersion: v1\nkind: Config\n");

        $this->assertNull($kubeconfig->getId());
        $this->assertSame('prod-cluster', $kubeconfig->getName());
        $this->assertSame('prod-cluster', $kubeconfig->getSlug());
        $this->assertSame("apiVersion: v1\nkind: Config\n", $kubeconfig->getKubeconfig());
        $this->assertSame('prod-cluster', (string) $kubeconfig);
        $this->assertCount(0, $kubeconfig->getBackupConfigurations());
    }

    public function testToStringWithoutName(): void
    {
        $this->assertSame('', (string) new Kubeconfig());
    }

    public function testAddBackupConfigurationSetsOwningSideOnce(): void
    {
        $kubeconfig = new Kubeconfig();
        $configuration = new BackupConfiguration();

        $kubeconfig->addBackupConfiguration($configuration);
        $kubeconfig->addBackupConfiguration($configuration);

        $this->assertCount(1, $kubeconfig->getBackupConfigurations());
        $this->assertSame($kubeconfig, $configuration->getKubeconfig());
    }

    public function testRemoveBackupConfigurationClearsOwningSide(): void
    {
        $kubeconfig = new Kubeconfig();
        $configuration = new BackupConfiguration();
        $kubeconfig->addBackupConfiguration($configuration);

        $kubeconfig->removeBackupConfiguration($configuration);

        $this->assertCount(0, $kubeconfig->getBackupConfigurations());
        $this->assertNull($configuration->getKubeconfig());
    }

    public function testRemoveKeepsOwningSideWhenReassigned(): void
    {
        $kubeconfig = new Kubeconfig();
        $other = new Kubeconfig();
        $configuration = new BackupConfiguration();
        $kubeconfig->addBackupConfiguration($configuration);
        $configuration->setKubeconfig($other);

        $kubeconfig->removeBackupConfiguration($configuration);

        $this->assertSame($other, $configuration->getKubeconfig());
    }
}
