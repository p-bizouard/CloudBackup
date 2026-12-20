<?php

declare(strict_types=1);

namespace App\Tests\Backup\Source;

use App\Backup\Path\TemporaryPathResolver;
use App\Backup\Process\ProcessExecutionException;
use App\Backup\Source\SshResticSource;
use App\Backup\Ssh\SshKeyMaterializer;
use App\Backup\Ssh\SshOptionsBuilder;
use App\Backup\Storage\ResticStorageBackend;
use App\Backup\Storage\StorageBackendRegistry;
use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use App\Tests\Backup\Support\BuildsSshBackups;
use App\Tests\Backup\Support\RecordsBackupLogs;
use App\Tests\Backup\Support\ScriptedProcessRunner;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SshResticSourceTest extends TestCase
{
    use BuildsSshBackups;
    use RecordsBackupLogs;

    private function buildSource(ScriptedProcessRunner $runner): SshResticSource
    {
        return new SshResticSource(
            $runner,
            $this->recordingBackupLogger(),
            new TemporaryPathResolver($this->workDir()),
            new StorageBackendRegistry([]),
            new SshOptionsBuilder(),
            new SshKeyMaterializer(),
        );
    }

    private function resticBackup(?int $port = null): Backup
    {
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSH_RESTIC, $this->sshHost(privateKey: 'KEY', port: $port, sshOptions: '-o ConnectTimeout=5'));
        $configuration = $backup->getBackupConfiguration()->setStorageSubPath('/web-files/');
        $configuration->getStorage()->setResticRepo('s3:https://s3.example.test/bucket/')->setResticPassword("it's secret");

        return $backup->setCurrentPlace('upload');
    }

    /**
     * @return array{string, string}
     */
    private function uploadedScriptAndKey(ScriptedProcessRunner $runner): array
    {
        preg_match('#IdentityFile=(/tmp/key_\w+) (/tmp/env_\w+) #', $runner->calls[0]['command'], $match);

        return [$runner->calls[0]['files'][$match[2]], $runner->calls[0]['files'][$match[1]]];
    }

    public function testSupportsOnlySshRestic(): void
    {
        $source = $this->buildSource(new ScriptedProcessRunner());

        $this->assertTrue($source->supports(new BackupConfiguration()->setType(BackupConfiguration::TYPE_SSH_RESTIC)));
        $this->assertFalse($source->supports(new BackupConfiguration()->setType(BackupConfiguration::TYPE_SSHFS)));
    }

    public function testDownloadAndCleanupDoNothing(): void
    {
        $runner = new ScriptedProcessRunner();
        $backup = new Backup()->setCurrentPlace('download');

        $this->buildSource($runner)->download($backup);
        $this->buildSource($runner)->cleanupLocal($backup);

        $this->assertSame([], $runner->calls);
        $this->assertSame([['info', 'download : Nothing to do']], $this->logsOf($backup));
    }

    public function testUploadRequiresAHostWithPrivateKey(): void
    {
        $backup = $this->sshBackup(BackupConfiguration::TYPE_SSH_RESTIC, $this->sshHost());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('SSH restic upload requires a host with a private key.');

        $this->buildSource(new ScriptedProcessRunner())->upload($backup);
    }

    public function testUploadCopiesScriptRunsItThenRemovesItEverywhere(): void
    {
        $runner = new ScriptedProcessRunner()
            ->on('scp')
            ->onContaining('sudo rm -f', output: 'removed')
            ->onContaining('sudo chmod 700', output: 'snapshot 9f8e saved');
        $backup = $this->resticBackup(port: 2222);

        $this->buildSource($runner)->upload($backup);

        [$script, $key] = $this->uploadedScriptAndKey($runner);
        $this->assertSame("KEY\n", $key);
        $this->assertStringStartsWith("#!/bin/bash\n", $script);
        $this->assertStringContainsString("export RESTIC_PASSWORD='it'\\''s secret'\n", $script);
        $this->assertStringContainsString("export RESTIC_REPOSITORY='s3:https://s3.example.test/bucket/web-files'\n", $script);
        $this->assertStringEndsWith("restic backup --tag host=web-01 --tag configuration=web-files --host cloudbackup /var/www || exit 1\n", $script);

        [$scp, $exec, $remove] = $runner->commands();
        $this->assertStringContainsString(' backup@127.0.0.1:/tmp/env_', $scp);
        $this->assertStringStartsWith('ssh backup@127.0.0.1 -p 2222 -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null -o ConnectTimeout=5 -o IdentityFile=/tmp/key_', $exec);
        $this->assertStringContainsString('sudo chown root:root /tmp/env_', $exec);
        $this->assertStringContainsString('"sudo rm -f /tmp/env_', $remove);
        foreach ($runner->calls as $call) {
            $this->assertSame(ResticStorageBackend::UPLOAD_TIMEOUT, $call['timeout']);
        }
        preg_match_all('#/tmp/(?:key|env)_\w+#', $scp, $localFiles);
        foreach ($localFiles[0] as $localFile) {
            $this->assertFileDoesNotExist($localFile);
        }
        $this->assertSame(['info', 'snapshot 9f8e saved'], $this->logsOf($backup)[array_key_last($this->logsOf($backup))]);
    }

    public function testScpFailureThrowsWithoutRunningTheScript(): void
    {
        $runner = new ScriptedProcessRunner()->on('scp', successful: false, errorOutput: 'Permission denied');

        try {
            $this->buildSource($runner)->upload($this->resticBackup());
            $this->fail('ProcessExecutionException was not thrown');
        } catch (ProcessExecutionException) {
            // Expected: the assertions below check what the failure left behind.
        }

        $this->assertCount(1, $runner->calls);
    }

    public function testRemoteScriptCleanupFailureIsOnlyAWarning(): void
    {
        $runner = new ScriptedProcessRunner()
            ->on('scp')
            ->onContaining('sudo rm -f', successful: false, errorOutput: 'rm: busy')
            ->onContaining('sudo chmod 700', output: 'ok');
        $backup = $this->resticBackup();

        $this->buildSource($runner)->upload($backup);

        $this->assertContains('warning', $this->levelsOf($backup));
        $this->assertSame('info', $this->levelsOf($backup)[array_key_last($this->levelsOf($backup))]);
    }

    public function testRemoteBackupFailureThrowsAfterRemovingTheScript(): void
    {
        $runner = new ScriptedProcessRunner()
            ->on('scp')
            ->onContaining('sudo rm -f')
            ->onContaining('sudo chmod 700', successful: false, errorOutput: 'Fatal: unable to open repository');
        $backup = $this->resticBackup();

        try {
            $this->buildSource($runner)->upload($backup);
            $this->fail('ProcessExecutionException was not thrown');
        } catch (ProcessExecutionException) {
            // Expected: the assertions below check what the failure left behind.
        }

        $this->assertCount(3, $runner->calls);
        $this->assertContains(['error', 'Error executing backup - ssh restic upload - Fatal: unable to open repository'], $this->logsOf($backup));
    }
}
