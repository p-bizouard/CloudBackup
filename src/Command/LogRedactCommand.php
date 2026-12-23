<?php

namespace App\Command;

use App\Backup\Logging\SecretRedactor;
use App\Entity\BackupConfiguration;
use App\Entity\Log;
use Doctrine\ORM\EntityManagerInterface;
use SortDirection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: LogRedactCommand::NAME,
    description: 'Mask the credentials left in the backup logs stored before secrets were masked',
)]
class LogRedactCommand extends Command
{
    final public const string NAME = 'app:logs:redact';
    final public const int BATCH_SIZE = 500;

    /** @var array<int, list<string>> */
    private array $secretsByConfiguration = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SecretRedactor $secretRedactor = new SecretRedactor(),
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count the logs to mask without changing them');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $symfonyStyle = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        $query = $this->entityManager->createQueryBuilder()
            ->select('log', 'backup', 'configuration')
            ->from(Log::class, 'log')
            ->leftJoin('log.backup', 'backup')
            ->leftJoin('backup.backupConfiguration', 'configuration')
            ->orderBy('log.id', SortDirection::Ascending)
            ->getQuery();

        $scanned = 0;
        $masked = 0;
        /** @var Log $log */
        foreach ($query->toIterable() as $log) {
            ++$scanned;
            $message = (string) $log->getMessage();
            $redacted = $this->secretRedactor->redact($message, $this->secretsOf($log->getBackup()?->getBackupConfiguration()));

            if ($redacted !== $message) {
                ++$masked;
                if (!$dryRun) {
                    $log->setMessage($redacted);
                }
            }

            if (0 === $scanned % self::BATCH_SIZE) {
                $this->flushAndClear($dryRun);
            }
        }
        $this->flushAndClear($dryRun);

        $symfonyStyle->success(\sprintf(
            $dryRun ? '%d of %d logs hold a credential to mask (dry run, nothing changed)' : '%d of %d logs masked',
            $masked,
            $scanned,
        ));

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function secretsOf(?BackupConfiguration $configuration): array
    {
        if (!$configuration instanceof BackupConfiguration || null === $configuration->getId()) {
            return [];
        }

        return $this->secretsByConfiguration[$configuration->getId()] ??= $configuration->getSecrets();
    }

    private function flushAndClear(bool $dryRun): void
    {
        if (!$dryRun) {
            $this->entityManager->flush();
        }
        $this->entityManager->clear();
    }
}
