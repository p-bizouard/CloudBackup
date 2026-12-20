<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\BackupConfiguration;
use App\Entity\OSProject;
use App\Entity\Storage;
use PHPUnit\Framework\TestCase;

final class StorageTest extends TestCase
{
    public function testIsKopiaTrueWhenTypeIsKopia(): void
    {
        $storage = new Storage()->setType(Storage::TYPE_KOPIA);

        self::assertTrue($storage->isKopia());
        self::assertFalse($storage->isRestic());
        self::assertFalse($storage->isRclone());
    }

    public function testIsKopiaFalseForOtherTypes(): void
    {
        $restic = new Storage()->setType(Storage::TYPE_RESTIC);
        $rclone = new Storage()->setType(Storage::TYPE_RCLONE);

        self::assertFalse($restic->isKopia());
        self::assertFalse($rclone->isKopia());
    }

    public function testGetAvailableTypesIncludesKopia(): void
    {
        self::assertContains(Storage::TYPE_KOPIA, Storage::getAvailableTypes());
    }

    public function testKopiaFieldRoundTrip(): void
    {
        $storage = new Storage();

        self::assertSame($storage, $storage->setKopiaBackend('s3'));
        self::assertSame($storage, $storage->setKopiaConnectArgs('--bucket=mybucket'));
        self::assertSame($storage, $storage->setKopiaPassword('secret'));

        self::assertSame('s3', $storage->getKopiaBackend());
        self::assertSame('--bucket=mybucket', $storage->getKopiaConnectArgs());
        self::assertSame('secret', $storage->getKopiaPassword());
    }
    public function testToStringAndDescription(): void
    {
        $storage = new Storage()->setName('s3 prod')->setDescription('Main bucket');

        $this->assertSame('s3 prod', (string) $storage);
        $this->assertSame('Main bucket', $storage->getDescription());
        $this->assertSame('', (string) new Storage());
    }

    public function testEnvIsEmptyWithoutOpenStackProjectOrAwsKey(): void
    {
        $this->assertSame([], new Storage()->getOSEnv());
        $this->assertSame([], new Storage()->getAwsEnv());
        $this->assertSame([], new Storage()->getEnv());
    }

    public function testEnvCombinesOpenStackAndAwsCredentials(): void
    {
        $project = new OSProject()
            ->setAuthUrl('https://keystone.example.test:5000/v3')
            ->setIdentityApiVersion(3)
            ->setUserDomainName('Default')
            ->setProjectDomainName('Default')
            ->setTenantId('t-1')
            ->setTenantName('tenant')
            ->setUsername('svc')
            ->setPassword('pw');
        $storage = new Storage()
            ->setOsProject($project)
            ->setOsRegionName('RegionOne')
            ->setAwsAccessKeyId('AKIAEXAMPLE')
            ->setAwsSecretAccessKey('aws-secret')
            ->setAwsDefaultRegion('eu-west-3');

        $this->assertSame('RegionOne', $storage->getOsRegionName());
        $this->assertSame([
            'OS_AUTH_URL' => 'https://keystone.example.test:5000/v3',
            'OS_IDENTITY_API_VERSION' => 3,
            'OS_USER_DOMAIN_NAME' => 'Default',
            'OS_PROJECT_DOMAIN_NAME' => 'Default',
            'OS_TENANT_ID' => 't-1',
            'OS_TENANT_NAME' => 'tenant',
            'OS_USERNAME' => 'svc',
            'OS_PASSWORD' => 'pw',
            'OS_REGION_NAME' => 'RegionOne',
            'AWS_ACCESS_KEY_ID' => 'AKIAEXAMPLE',
            'AWS_SECRET_ACCESS_KEY' => 'aws-secret',
            'AWS_DEFAULT_REGION' => 'eu-west-3',
        ], $storage->getEnv());
    }

    public function testBackupConfigurationsAssociation(): void
    {
        $storage = new Storage();
        $other = new Storage();
        $kept = new BackupConfiguration();
        $moved = new BackupConfiguration();

        $storage->addBackupConfiguration($kept)->addBackupConfiguration($kept)->addBackupConfiguration($moved);
        $this->assertCount(2, $storage->getBackupConfigurations());
        $this->assertSame($storage, $kept->getStorage());

        $storage->removeBackupConfiguration($kept);
        $this->assertNull($kept->getStorage());

        $moved->setStorage($other);
        $storage->removeBackupConfiguration($moved);
        $this->assertSame($other, $moved->getStorage());
        $this->assertCount(0, $storage->getBackupConfigurations());
    }
}
