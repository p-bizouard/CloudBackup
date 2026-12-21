<?php

declare(strict_types=1);

namespace App\Tests\Backup\Support;

use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Host;
use App\Entity\Storage;
use DateTimeImmutable;
use Symfony\Component\Filesystem\Filesystem;

trait BuildsSshBackups
{
    private ?string $workDir = null;

    private function workDir(): string
    {
        if (null === $this->workDir) {
            $this->workDir = sys_get_temp_dir().'/cloudbkp-test-'.bin2hex(random_bytes(6));
            new Filesystem()->mkdir($this->workDir);
        }

        return $this->workDir;
    }

    protected function tearDown(): void
    {
        if (null !== $this->workDir) {
            new Filesystem()->remove($this->workDir);
            $this->workDir = null;
        }
        parent::tearDown();
    }

    private function sshHost(?string $privateKey = null, ?string $password = null, ?int $port = null, ?string $sshOptions = null): Host
    {
        return new Host()
            ->setName('web-01')
            ->setSlug('web-01')
            ->setIp('127.0.0.1')
            ->setLogin('backup')
            ->setPort($port)
            ->setPrivateKey($privateKey)
            ->setPassword($password)
            ->setSshOptions($sshOptions);
    }

    private function sshBackup(string $type, Host $host, string $storageType = Storage::TYPE_RESTIC): Backup
    {
        $configuration = new BackupConfiguration()
            ->setName('web files')
            ->setSlug('web-files')
            ->setType($type)
            ->setHost($host)
            ->setRemotePath('/var/www')
            ->setStorage(new Storage()->setType($storageType));

        $backup = new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('download');
        $backup->setCreatedAt(new DateTimeImmutable('2026-02-03'));

        return $backup;
    }
}
