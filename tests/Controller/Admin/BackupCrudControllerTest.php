<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Tests\Fixtures\Factory\BackupConfigurationFactory;
use App\Tests\Fixtures\Factory\BackupFactory;
use App\Tests\Fixtures\Factory\LogFactory;
use App\Tests\WebTestCase;

final class BackupCrudControllerTest extends WebTestCase
{
    use VisitsCrudPages;

    public function testPagesRenderWithoutCreationPage(): void
    {
        $client = $this->createAdminClient();
        $backup = BackupFactory::new()->success()->create([
            'backupConfiguration' => BackupConfigurationFactory::new()->mysql()->create(['name' => 'billing-db']),
            'resticSize' => 2048,
        ]);
        LogFactory::createOne(['backup' => $backup, 'message' => 'Last backup : today']);

        $this->assertCrudPagesRender($client, 'backup', (int) $backup->getId(), ['index', 'detail', 'edit']);
        $this->assertSelectorTextContains('body', 'billing-db');

        $client->request('GET', $this->crudUrl('backup', 'new'));
        $this->assertResponseStatusCodeSame(403);
    }

    public function testIndexFiltersByStatus(): void
    {
        $client = $this->createAdminClient();
        BackupFactory::new()->failed()->create(['backupConfiguration' => BackupConfigurationFactory::new()->mysql()->create(['name' => 'broken-db'])]);
        BackupFactory::new()->success()->create(['backupConfiguration' => BackupConfigurationFactory::new()->mysql()->create(['name' => 'healthy-db'])]);

        $crawler = $client->request('GET', $this->crudUrl('backup', 'index'), ['filters' => ['currentPlace' => ['comparison' => '=', 'value' => 'failed']]]);

        $this->assertResponseIsSuccessful();
        $table = $crawler->filter('table')->text();
        $this->assertStringContainsString('broken-db', $table);
        $this->assertStringNotContainsString('healthy-db', $table);
    }
}
