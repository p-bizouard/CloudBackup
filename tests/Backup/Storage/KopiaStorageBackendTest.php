<?php

declare(strict_types=1);

namespace App\Tests\Backup\Storage;

use App\Backup\Process\ProcessExecutionException;
use App\Backup\Storage\KopiaStorageBackend;
use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Entity\Storage;
use App\Tests\Backup\Support\RecordsBackupLogs;
use App\Tests\Backup\Support\ScriptedProcessRunner;
use DateTimeImmutable;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class KopiaStorageBackendTest extends TestCase
{
    use RecordsBackupLogs;

    private function kopiaBackup(string $subPath = 'web-files', string $checkTags = 'app:web env:prod', string $minimum = '100'): Backup
    {
        $storage = new Storage()
            ->setType(Storage::TYPE_KOPIA)
            ->setKopiaBackend('s3')
            ->setKopiaConnectArgs('--bucket=backups --endpoint=s3.example.test')
            ->setKopiaPassword('kopia-pass');
        $configuration = new BackupConfiguration()
            ->setStorage($storage)
            ->setStorageSubPath($subPath)
            ->setKopiaCheckTags($checkTags)
            ->setMinimumBackupSize($minimum);

        return new Backup()->setBackupConfiguration($configuration)->setCurrentPlace('health_check');
    }

    /**
     * @param list<array{string, int}> $snapshots endTime and totalSize
     */
    private function runner(array $snapshots, string $blobStats = "Count: 12\nTotal: 900\n"): ScriptedProcessRunner
    {
        $json = json_encode(array_map(
            static fn (array $snapshot): array => ['endTime' => $snapshot[0], 'stats' => ['totalSize' => $snapshot[1]]],
            $snapshots,
        ));

        return new ScriptedProcessRunner(['KOPIA_CONFIG'])
            ->onContaining('repository connect', output: 'Connected')
            ->onContaining('snapshot verify', output: 'Verified')
            ->onContaining('snapshot list', output: (string) $json)
            ->onContaining('blob stats', output: $blobStats);
    }

    private function recent(string $modifier = '-1 hour'): string
    {
        return new DateTimeImmutable($modifier)->format('Y-m-d\TH:i:s').'.123456Z';
    }

    private function backend(ScriptedProcessRunner $runner): KopiaStorageBackend
    {
        return new KopiaStorageBackend($runner, $this->recordingBackupLogger());
    }

    public function testSupportsOnlyKopiaStoragesAndHasNoInitOrPrune(): void
    {
        $runner = new ScriptedProcessRunner();
        $backend = $this->backend($runner);
        $backup = $this->kopiaBackup();

        $backend->initRepository($backup);
        $backend->prune($backup);

        $this->assertTrue($backend->supports(new Storage()->setType(Storage::TYPE_KOPIA)));
        $this->assertFalse($backend->supports(new Storage()->setType(Storage::TYPE_RESTIC)));
        $this->assertSame([], $runner->calls);
    }

    public function testHealthCheckConnectsVerifiesListsAndRecordsSizes(): void
    {
        $runner = $this->runner([[$this->recent('-3 days'), 150], [$this->recent(), 180]]);
        $backup = $this->kopiaBackup();

        $this->backend($runner)->healthCheck($backup);

        [$connect, $verify, $list, $stats] = $runner->calls;
        $this->assertSame("kopia repository connect 's3' --bucket=backups --endpoint=s3.example.test --prefix=\"\${KOPIA_PREFIX}\" --config-file=\"\${KOPIA_CONFIG}\"", $connect['command']);
        $this->assertSame('web-files', $connect['env']['KOPIA_PREFIX']);
        $this->assertSame('kopia-pass', $connect['env']['KOPIA_PASSWORD']);
        $this->assertSame(KopiaStorageBackend::CHECK_TIMEOUT, $connect['timeout']);
        $this->assertStringContainsString('snapshot verify --verify-files-percent=0', $verify['command']);
        $this->assertStringEndsWith('snapshot list --json --tags "${KOPIA_CHECK_TAG_0}" --tags "${KOPIA_CHECK_TAG_1}"', $list['command']);
        $this->assertSame('app:web', $list['env']['KOPIA_CHECK_TAG_0']);
        $this->assertSame('env:prod', $list['env']['KOPIA_CHECK_TAG_1']);
        $this->assertArrayNotHasKey('KOPIA_CHECK_TAG_0', $stats['env']);
        $this->assertFileDoesNotExist((string) $connect['env']['KOPIA_CONFIG']);

        $this->assertSame(180, $backup->getKopiaSize());
        $this->assertSame(330, $backup->getKopiaTotalSize());
        $this->assertSame(900, $backup->getKopiaTotalDedupSize());
        $this->assertSame(180, $backup->getSize());
        $this->assertSame('100', $backup->getBackupConfiguration()->getMinimumBackupSize());
    }

    public function testHealthCheckWithoutPrefixOrTagsKeepsKnownSize(): void
    {
        $runner = $this->runner([[$this->recent(), 180]]);
        $backup = $this->kopiaBackup(subPath: '  ', checkTags: '')->setSize(42);

        $this->backend($runner)->healthCheck($backup);

        $this->assertStringNotContainsString('--prefix', $runner->calls[0]['command']);
        $this->assertStringEndsWith('snapshot list --json', $runner->calls[2]['command']);
        $this->assertSame(42, $backup->getSize());
    }

    public function testConnectFailureStopsTheCheck(): void
    {
        $runner = new ScriptedProcessRunner()->onContaining('repository connect', successful: false, errorOutput: 'invalid credentials');
        $backup = $this->kopiaBackup();

        try {
            $this->backend($runner)->healthCheck($backup);
            $this->fail('ProcessExecutionException was not thrown');
        } catch (ProcessExecutionException) {
            // Expected: the assertions below check what the failure left behind.
        }

        $this->assertCount(1, $runner->calls);
        $this->assertSame('error', $this->levelsOf($backup)[array_key_last($this->levelsOf($backup))]);
    }

    /**
     * @return iterable<string, array{list<array{string, int}>, string, string}>
     */
    public static function failingCheckProvider(): iterable
    {
        yield 'empty snapshot list' => [[], "Total: 900\n", 'Cannot decode json or empty snapshot list : []'];
        yield 'last snapshot too old' => [[['2020-01-01T00:00:00.000Z', 500]], "Total: 900\n", 'Last backup older than 24h'];
        yield 'unreadable blob stats' => [[['RECENT', 500]], 'garbage', 'Cannot read total dedup size from blob stats output : garbage'];
        yield 'size under minimum' => [[['RECENT', 100]], "Total: 900\n", 'Kopia failed. Minimum backup size not met : 100B < 100B'];
    }

    /**
     * @param list<array{string, int}> $snapshots
     */
    #[DataProvider('failingCheckProvider')]
    public function testHealthCheckFailures(array $snapshots, string $blobStats, string $message): void
    {
        $snapshots = array_map(fn (array $snapshot): array => ['RECENT' === $snapshot[0] ? $this->recent() : $snapshot[0], $snapshot[1]], $snapshots);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage($message);

        $this->backend($this->runner($snapshots, $blobStats))->healthCheck($this->kopiaBackup());
    }

    public function testOversizedBackupRaisesTheExpectedMinimum(): void
    {
        $backup = $this->kopiaBackup();

        $this->backend($this->runner([[$this->recent(), 201]]))->healthCheck($backup);

        $this->assertSame('150', $backup->getBackupConfiguration()->getMinimumBackupSize());
        $this->assertContains(['notice', 'Kopia backup size 201B exceeds 2x the expected size 100B. Updating expected size to 150B.'], $this->logsOf($backup));
    }
}
