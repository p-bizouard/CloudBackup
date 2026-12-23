<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\LogRedactCommand;
use App\Entity\Log;
use App\Tests\Fixtures\Factory\BackupConfigurationFactory;
use App\Tests\Fixtures\Factory\BackupFactory;
use App\Tests\Fixtures\Factory\HostFactory;
use App\Tests\Fixtures\Factory\LogFactory;
use App\Tests\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class LogRedactCommandTest extends KernelTestCase
{
    private function tester(): CommandTester
    {
        return new CommandTester(self::getContainer()->get(LogRedactCommand::class));
    }

    /**
     * @return array{int, int}
     */
    private function storedLogs(): array
    {
        $backup = BackupFactory::new()->create([
            'backupConfiguration' => BackupConfigurationFactory::new()->mysql()->create([
                'host' => HostFactory::new()->create(['password' => 'hunter22']),
            ]),
        ]);
        $leaking = LogFactory::new()->create(['backup' => $backup, 'message' => "Run `sh` with {\"DUMP_COMMAND\": \"MYSQL_PWD='s3cr3t' mysqldump app\", \"SSHPASS\": \"hunter22\"}"]);
        $clean = LogFactory::new()->create(['backup' => $backup, 'message' => 'Dump done']);

        return [(int) $leaking->getId(), (int) $clean->getId()];
    }

    private function messageOf(int $id): ?string
    {
        $this->em()->clear();

        return $this->em()->find(Log::class, $id)?->getMessage();
    }

    public function testMasksTheCredentialsOfStoredLogs(): void
    {
        [$leaking, $clean] = $this->storedLogs();

        $tester = $this->tester();
        $this->assertSame(Command::SUCCESS, $tester->execute([]));

        $this->assertSame('Run `sh` with {"DUMP_COMMAND": "MYSQL_PWD=*** mysqldump app", "SSHPASS": "***"}', $this->messageOf($leaking));
        $this->assertSame('Dump done', $this->messageOf($clean));
        $this->assertStringContainsString('1 of 2 logs masked', $tester->getDisplay());
    }

    public function testMasksTheKnownSecretsOfTheConfigurationWhereverTheyAppear(): void
    {
        $backup = BackupFactory::new()->create([
            'backupConfiguration' => BackupConfigurationFactory::new()->mysql()->create([
                'host' => HostFactory::new()->create(['password' => 'hunter22']),
            ]),
        ]);
        $log = LogFactory::new()->create(['backup' => $backup, 'message' => 'Access denied for hunter22 on db']);

        $this->assertSame(Command::SUCCESS, $this->tester()->execute([]));

        $this->assertSame('Access denied for *** on db', $this->messageOf((int) $log->getId()));
    }

    public function testDryRunCountsWithoutChangingAnything(): void
    {
        [$leaking] = $this->storedLogs();

        $tester = $this->tester();
        $this->assertSame(Command::SUCCESS, $tester->execute(['--dry-run' => true]));

        $this->assertStringContainsString('hunter22', (string) $this->messageOf($leaking));
        $this->assertStringContainsString('1 of 2 logs hold a credential to mask', $tester->getDisplay());
    }
}
