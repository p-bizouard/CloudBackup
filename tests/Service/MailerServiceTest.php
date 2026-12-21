<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Log;
use App\Service\MailerService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class MailerServiceTest extends TestCase
{
    private function failedBackup(): Backup
    {
        $backup = new Backup()->setBackupConfiguration(new BackupConfiguration()->setSlug('db-prod'));
        $backup->setCreatedAt(new DateTimeImmutable('2026-02-03'));
        $backup->addLog(new Log()->setLevel(Log::LOG_ERROR)->setMessage('disk full'));

        return $backup;
    }

    public function testSendsReportToEveryAddressWithLastLogs(): void
    {
        $sent = null;
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send')->willReturnCallback(static function (RawMessage $rawMessage) use (&$sent): void {
            $sent = $rawMessage;
        });

        new MailerService('backup@example.test', ['ops@example.test', 'dev@example.test'], $mailer, new NullLogger())
            ->sendFailedBackupReport($this->failedBackup());

        $this->assertInstanceOf(Email::class, $sent);
        $this->assertSame('[CloudBackup] db-prod-2026-02-03 failed', $sent->getSubject());
        $this->assertSame(['backup@example.test'], array_map(static fn (Address $address): string => $address->getAddress(), $sent->getFrom()));
        $this->assertSame('backup@example.test', $sent->getReturnPath()?->getAddress());
        $this->assertSame(['ops@example.test', 'dev@example.test'], array_map(static fn (Address $address): string => $address->getAddress(), $sent->getTo()));
        $this->assertSame("Backup db-prod-2026-02-03 failed.\nLast logs : <pre style=\"color:red\">disk full</pre>", $sent->getHtmlBody());
    }

    public function testLogsInsteadOfThrowingWhenSendingFails(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new RuntimeException('SMTP down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with('Cannot send email [SMTP down]');

        new MailerService('backup@example.test', ['ops@example.test'], $mailer, $logger)->sendFailedBackupReport($this->failedBackup());
    }
}
