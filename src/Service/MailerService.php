<?php

namespace App\Service;

use App\Backup\Reporting\FailureLogDigest;
use App\Entity\Backup;
use Exception;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

class MailerService
{
    public function __construct(
        private readonly string $from_address,
        /** @var string[] */
        private readonly array $report_addresses,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly Environment $twig,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly FailureLogDigest $failureLogDigest = new FailureLogDigest(),
    ) {
    }

    public function sendFailedBackupReport(Backup $backup, ?string $failedStep = null, int $consecutiveFailures = 1): void
    {
        try {
            $configuration = $backup->getBackupConfiguration();
            $email = new Email();
            $email
                ->from(new Address($this->from_address))
                ->returnPath($this->from_address)
                ->subject(\sprintf('[CloudBackup] %s failed', $backup->getName()))
                ->html($this->twig->render('email/backup_failed.html.twig', [
                    'backup_name' => $backup->getName(),
                    'configuration_name' => $configuration?->getName(),
                    'failed_step' => $failedStep,
                    'consecutive_failures' => $consecutiveFailures,
                    'digest' => $this->failureLogDigest->digest($backup),
                    'backup_url' => $this->adminUrl('admin_dashboard_backup_detail', $backup->getId()),
                    'configuration_url' => $this->adminUrl('admin_dashboard_backup_configuration_detail', $configuration?->getId()),
                ]))
            ;

            foreach ($this->report_addresses as $report_address) {
                $email->addTo($report_address);
            }

            $this->mailer->send($email);
        } catch (Exception $e) {
            $this->logger->error(\sprintf('Cannot send email [%s]', $e->getMessage()));
        }
    }

    private function adminUrl(string $route, ?int $entityId): ?string
    {
        if (null === $entityId) {
            return null;
        }

        return $this->urlGenerator->generate($route, ['entityId' => $entityId], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
