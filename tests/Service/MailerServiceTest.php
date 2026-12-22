<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Backup\Reporting\FailureLogDigest;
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
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class MailerServiceTest extends TestCase
{
    private function twig(): Environment
    {
        return new Environment(new FilesystemLoader(\dirname(__DIR__, 2).'/templates'), ['strict_variables' => true]);
    }

    private function failedBackup(): Backup
    {
        $backup = new Backup()->setBackupConfiguration(new BackupConfiguration()->setSlug('db-prod'));
        $backup->setCreatedAt(new DateTimeImmutable('2026-02-03'));
        $backup->addLog(new Log()->setLevel(Log::LOG_INFO)->setMessage('Run `pg_dump`'));
        $backup->addLog(new Log()->setLevel(Log::LOG_ERROR)->setMessage('disk <full>'));
        $backup->addLog(new Log()->setLevel(Log::LOG_ERROR)->setMessage('disk <full>'));
        $backup->addLog(new Log()->setLevel(Log::LOG_ERROR)->setMessage('Backup failed'));

        return $backup;
    }

    private function send(Backup $backup, ?string $failedStep, int $consecutiveFailures): Email
    {
        $sent = null;
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send')->willReturnCallback(static function (RawMessage $rawMessage) use (&$sent): void {
            $sent = $rawMessage;
        });

        new MailerService('backup@example.test', ['ops@example.test', 'dev@example.test'], $mailer, new NullLogger(), $this->twig())
            ->sendFailedBackupReport($backup, $failedStep, $consecutiveFailures);

        $this->assertInstanceOf(Email::class, $sent);

        return $sent;
    }

    public function testSendsADigestOfErrorsAndWarningsToEveryAddress(): void
    {
        $sent = $this->send($this->failedBackup(), 'download', 3);

        $this->assertSame('[CloudBackup] db-prod-2026-02-03 failed', $sent->getSubject());
        $this->assertSame(['backup@example.test'], array_map(static fn (Address $address): string => $address->getAddress(), $sent->getFrom()));
        $this->assertSame('backup@example.test', $sent->getReturnPath()?->getAddress());
        $this->assertSame(['ops@example.test', 'dev@example.test'], array_map(static fn (Address $address): string => $address->getAddress(), $sent->getTo()));

        $html = (string) $sent->getHtmlBody();
        $this->assertStringContainsString('Backup <strong>db-prod-2026-02-03</strong> failed at step <strong>download</strong>.', $html);
        $this->assertStringContainsString('3 failed backups in a row', $html);
        $this->assertSame(1, substr_count($html, '<pre'));
        $this->assertStringContainsString('>disk &lt;full&gt; (×2)</pre>', $html);
        $this->assertStringNotContainsString('pg_dump', $html);
        $this->assertStringNotContainsString('Backup failed', $html);
    }

    public function testFirstFailureWithoutStepOrErrorsSaysSo(): void
    {
        $backup = new Backup()->setBackupConfiguration(new BackupConfiguration()->setSlug('db-prod'));
        $backup->setCreatedAt(new DateTimeImmutable('2026-02-03'));

        $html = (string) $this->send($backup, null, 1)->getHtmlBody();

        $this->assertStringContainsString('Backup <strong>db-prod-2026-02-03</strong> failed.', $html);
        $this->assertStringNotContainsString('in a row', $html);
        $this->assertStringContainsString('No error or warning was logged', $html);
    }

    public function testSaysHowManyOlderEntriesWereLeftOutOnlyWhenSomeWere(): void
    {
        $atLimit = new Backup()->setBackupConfiguration(new BackupConfiguration()->setSlug('db-prod'));
        $atLimit->setCreatedAt(new DateTimeImmutable('2026-02-03'));
        for ($i = 1; $i <= FailureLogDigest::MAX_ENTRIES; ++$i) {
            $atLimit->addLog(new Log()->setId($i)->setLevel(Log::LOG_WARNING)->setMessage('warning '.$i));
        }

        $this->assertStringNotContainsString('left out', (string) $this->send($atLimit, 'upload', 1)->getHtmlBody());

        $atLimit->addLog(new Log()->setId(FailureLogDigest::MAX_ENTRIES + 1)->setLevel(Log::LOG_ERROR)->setMessage('disk full'));
        $html = (string) $this->send($atLimit, 'upload', 1)->getHtmlBody();

        $this->assertStringContainsString('Errors and warnings, oldest first (1 older left out) :', $html);
        $this->assertStringNotContainsString('>warning 1</pre>', $html);
        $this->assertStringContainsString('<pre style="color:red;white-space:pre-wrap">disk full</pre>', $html);
    }

    public function testLogsInsteadOfThrowingWhenSendingFails(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new RuntimeException('SMTP down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with('Cannot send email [SMTP down]');

        new MailerService('backup@example.test', ['ops@example.test'], $mailer, $logger, $this->twig())->sendFailedBackupReport($this->failedBackup());
    }
}
