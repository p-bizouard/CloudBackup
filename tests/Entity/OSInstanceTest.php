<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\BackupConfiguration;
use App\Entity\OSInstance;
use App\Entity\OSProject;
use PHPUnit\Framework\TestCase;

final class OSInstanceTest extends TestCase
{
    public function testAccessorsRoundTrip(): void
    {
        $project = new OSProject();
        $instance = (new OSInstance())
            ->setId('0b6a1b2e-4f7c-4a51-9d2e-3c0f6e9a1d42')
            ->setName('vm-01')
            ->setSlug('vm-01')
            ->setOSRegionName('RegionOne')
            ->setOSProject($project);

        $this->assertSame('0b6a1b2e-4f7c-4a51-9d2e-3c0f6e9a1d42', $instance->getId());
        $this->assertSame('vm-01', $instance->getName());
        $this->assertSame('vm-01', $instance->getSlug());
        $this->assertSame('RegionOne', $instance->getOSRegionName());
        $this->assertSame($project, $instance->getOSProject());
        $this->assertSame('vm-01', (string) $instance);
        $this->assertCount(0, $instance->getBackupConfigurations());
    }

    public function testToStringWithoutName(): void
    {
        $this->assertSame('', (string) new OSInstance());
    }

    public function testOsEnvCombinesProjectCredentialsAndRegion(): void
    {
        $project = (new OSProject())
            ->setAuthUrl('https://keystone.example.test:5000/v3')
            ->setIdentityApiVersion(3)
            ->setUserDomainName('UserDomain')
            ->setProjectDomainName('ProjectDomain')
            ->setTenantId('a1b2c3')
            ->setTenantName('tenant-a')
            ->setUsername('svc-backup')
            ->setPassword('pw');
        $instance = (new OSInstance())->setOSProject($project)->setOSRegionName('RegionOne');

        $this->assertSame([
            'OS_AUTH_URL' => 'https://keystone.example.test:5000/v3',
            'OS_IDENTITY_API_VERSION' => 3,
            'OS_USER_DOMAIN_NAME' => 'UserDomain',
            'OS_PROJECT_DOMAIN_NAME' => 'ProjectDomain',
            'OS_TENANT_ID' => 'a1b2c3',
            'OS_TENANT_NAME' => 'tenant-a',
            'OS_USERNAME' => 'svc-backup',
            'OS_PASSWORD' => 'pw',
            'OS_REGION_NAME' => 'RegionOne',
        ], $instance->getOSEnv());
    }

    public function testBackupConfigurationBidirectionalAssociation(): void
    {
        $instance = new OSInstance();
        $other = new OSInstance();
        $kept = new BackupConfiguration();
        $moved = new BackupConfiguration();

        $instance->addBackupConfiguration($kept)->addBackupConfiguration($kept)->addBackupConfiguration($moved);
        $this->assertCount(2, $instance->getBackupConfigurations());
        $this->assertSame($instance, $kept->getOsInstance());

        $instance->removeBackupConfiguration($kept);
        $this->assertNull($kept->getOsInstance());

        $moved->setOsInstance($other);
        $instance->removeBackupConfiguration($moved);
        $this->assertSame($other, $moved->getOsInstance());
        $this->assertCount(0, $instance->getBackupConfigurations());
    }
}
