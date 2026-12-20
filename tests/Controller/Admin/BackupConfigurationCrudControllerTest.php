<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\BackupConfiguration;
use App\Tests\Fixtures\Factory\BackupConfigurationFactory;
use App\Tests\Fixtures\Factory\BackupFactory;
use App\Tests\Fixtures\Factory\LogFactory;
use App\Tests\WebTestCase;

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

        $client->request('GET', $this->crudUrl('backup_configuration', 'admin_backup_configuration_copy_entity', (int) $configuration->getId()));

        $copy = $this->repository(BackupConfiguration::class)->findOneBy(['name' => 'Copy billing-db']);
        $this->assertNotNull($copy);
        $this->assertFalse($copy->isEnabled());
        $this->assertSame('copy-billing-db', $copy->getSlug());
        $this->assertSame('mysqldump billing', $copy->getDumpCommand());
        $this->assertResponseRedirects($this->crudUrl('backup_configuration', 'edit', (int) $copy->getId()));
    }
}
