<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\OSInstance;
use App\Entity\OSProject;
use App\Entity\Storage;
use PHPUnit\Framework\TestCase;

final class OSProjectTest extends TestCase
{
    public function testAccessorsRoundTrip(): void
    {
        $project = (new OSProject())
            ->setName('tenant-a')
            ->setSlug('tenant-a')
            ->setAuthUrl('https://keystone.example.test:5000/v3')
            ->setIdentityApiVersion(3)
            ->setUserDomainName('Default')
            ->setProjectDomainName('Default')
            ->setTenantId('a1b2c3')
            ->setTenantName('tenant-a')
            ->setUsername('svc-backup')
            ->setPassword('pw');

        $this->assertNull($project->getId());
        $this->assertSame('tenant-a', $project->getName());
        $this->assertSame('tenant-a', $project->getSlug());
        $this->assertSame('https://keystone.example.test:5000/v3', $project->getAuthUrl());
        $this->assertSame(3, $project->getIdentityApiVersion());
        $this->assertSame('Default', $project->getUserDomainName());
        $this->assertSame('Default', $project->getProjectDomainName());
        $this->assertSame('a1b2c3', $project->getTenantId());
        $this->assertSame('tenant-a', $project->getTenantName());
        $this->assertSame('svc-backup', $project->getUsername());
        $this->assertSame('pw', $project->getPassword());
        $this->assertSame('tenant-a', (string) $project);
        $this->assertCount(0, $project->getOsInstances());
        $this->assertCount(0, $project->getStorages());
    }

    public function testToStringWithoutName(): void
    {
        $this->assertSame('', (string) new OSProject());
    }

    public function testOsInstanceBidirectionalAssociation(): void
    {
        $project = new OSProject();
        $other = new OSProject();
        $kept = new OSInstance();
        $moved = new OSInstance();

        $project->addOSInstance($kept)->addOSInstance($kept)->addOSInstance($moved);
        $this->assertCount(2, $project->getOsInstances());
        $this->assertSame($project, $kept->getOSProject());

        $project->removeOSInstance($kept);
        $this->assertNull($kept->getOSProject());

        $moved->setOSProject($other);
        $project->removeOSInstance($moved);
        $this->assertSame($other, $moved->getOSProject());
        $this->assertCount(0, $project->getOsInstances());
    }

    public function testStorageBidirectionalAssociation(): void
    {
        $project = new OSProject();
        $other = new OSProject();
        $kept = new Storage();
        $moved = new Storage();

        $project->addStorage($kept)->addStorage($kept)->addStorage($moved);
        $this->assertCount(2, $project->getStorages());
        $this->assertSame($project, $kept->getOsProject());

        $project->removeStorage($kept);
        $this->assertNull($kept->getOsProject());

        $moved->setOsProject($other);
        $project->removeStorage($moved);
        $this->assertSame($other, $moved->getOsProject());
        $this->assertCount(0, $project->getStorages());
    }
}
