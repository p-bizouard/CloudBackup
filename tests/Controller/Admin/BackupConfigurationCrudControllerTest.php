<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\BackupConfiguration;
use App\Tests\Fixtures\Factory\BackupConfigurationFactory;
use App\Tests\Fixtures\Factory\BackupFactory;
use App\Tests\Fixtures\Factory\LogFactory;
use App\Tests\Fixtures\Factory\StorageFactory;
use App\Tests\WebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

final class BackupConfigurationCrudControllerTest extends WebTestCase
{
    use VisitsCrudPages;

    public function testPagesRenderWithBackupsAndLogs(): void
    {
        $client = $this->createAdminClient();
        $configuration = BackupConfigurationFactory::new()->mysql()->create(['name' => 'billing-db']);
        $backup = BackupFactory::new()->failed()->create(['backupConfiguration' => $configuration]);
        LogFactory::createOne(['backup' => $backup, 'message' => 'mysqldump: access denied']);

        $this->assertCrudPagesRender($client, 'backup_configuration', (int) $configuration->getId());
        $this->assertSelectorTextContains('body', 'billing-db');
    }

    public function testDuplicatesAConfigurationAsADisabledCopy(): void
    {
        $client = $this->createAdminClient();
        $configuration = BackupConfigurationFactory::new()->mysql()->create(['name' => 'billing-db', 'dumpCommand' => 'mysqldump billing']);

        $client->request('GET', $this->crudUrl('backup_configuration', 'copy_entity', (int) $configuration->getId()));

        $copy = $this->repository(BackupConfiguration::class)->findOneBy(['name' => 'Copy billing-db']);
        $this->assertNotNull($copy);
        $this->assertFalse($copy->isEnabled());
        $this->assertSame('copy-billing-db', $copy->getSlug());
        $this->assertSame('mysqldump billing', $copy->getDumpCommand());
        $this->assertResponseRedirects($this->crudUrl('backup_configuration', 'edit', (int) $copy->getId()));
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function detailFieldsByType(): iterable
    {
        yield 'rclone' => ['rclone', ['Remote Path', 'Rclone Flags', 'Std Err Ignore'], ['Host', 'Dump Command', 'Os Instance', 'Kubeconfig', 'Custom Extension']];
        yield 'mysql' => ['mysql', ['Host', 'Dump Command', 'Custom Extension'], ['Remote Path', 'Rclone Flags', 'Std Err Ignore', 'Remote Clean Command', 'Os Instance']];
        yield 'sql-server' => ['sqlServer', ['Host', 'Dump Command'], ['Remote Path', 'Kubeconfig']];
        yield 'sftp' => ['sftp', ['Host', 'Remote Path'], ['Dump Command', 'Rclone Flags']];
        yield 'ssh-restic' => ['sshRestic', ['Host', 'Remote Path'], ['Dump Command', 'Custom Extension']];
        yield 'kubeconfig' => ['kubeconfig', ['Kubeconfig', 'Kube Namespace', 'Dump Command', 'Custom Extension'], ['Host', 'Remote Path']];
        yield 'read-kopia' => ['readKopia', ['Kopia Check Tags'], ['Host', 'Dump Command', 'Remote Path', 'Restic Check Tags']];
    }

    /**
     * @param list<string> $shown
     * @param list<string> $hidden
     */
    #[DataProvider('detailFieldsByType')]
    public function testDetailShowsOnlyTheFieldsOfTheType(string $state, array $shown, array $hidden): void
    {
        $client = $this->createAdminClient();
        $configuration = BackupConfigurationFactory::new()->{$state}()->create();

        $crawler = $client->request('GET', $this->crudUrl('backup_configuration', 'detail', (int) $configuration->getId()));
        $this->assertResponseIsSuccessful();

        $labels = $crawler->filter('.field-group .field-label')->each(static fn (Crawler $node): string => trim($node->text()));
        foreach ($shown as $label) {
            $this->assertContains($label, $labels, \sprintf('"%s" should be shown for %s', $label, $state));
        }
        foreach ($hidden as $label) {
            $this->assertNotContains($label, $labels, \sprintf('"%s" should be hidden for %s', $label, $state));
        }
    }

    public function testFormShowsHostAndDumpCommandForSqlServerAndStdErrIgnoreOnlyForRclone(): void
    {
        $client = $this->createAdminClient();

        $crawler = $client->request('GET', $this->crudUrl('backup_configuration', 'new'));
        $this->assertResponseIsSuccessful();

        $rowClass = static fn (string $field): string => (string) $crawler->filter('#BackupConfiguration_'.$field)->closest('.form-group')?->attr('class');

        $this->assertStringContainsString('sql-server', $rowClass('host'));
        $this->assertStringContainsString('sql-server', $rowClass('dumpCommand'));
        $this->assertStringNotContainsString('sftp', $rowClass('dumpCommand'));
        $this->assertStringNotContainsString('ssh-restic', $rowClass('dumpCommand'));
        $this->assertStringContainsString('backupConfigurationType-field rclone', $rowClass('stdErrIgnore'));
        $this->assertStringNotContainsString('backupConfigurationType-field', $rowClass('keepWeekly'));
    }

    public function testDetailHidesRetentionForKopiaStorage(): void
    {
        $client = $this->createAdminClient();
        $configuration = BackupConfigurationFactory::new()->readKopia()->create([
            'storage' => StorageFactory::new()->kopia(),
        ]);

        $crawler = $client->request('GET', $this->crudUrl('backup_configuration', 'detail', (int) $configuration->getId()));

        $labels = $crawler->filter('.field-group .field-label')->each(static fn (Crawler $node): string => trim($node->text()));
        $this->assertNotContains('Keep Daily', $labels);
        $this->assertNotContains('Keep Weekly', $labels);
    }
}
