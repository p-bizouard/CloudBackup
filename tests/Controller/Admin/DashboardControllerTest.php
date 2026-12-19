<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Tests\Fixtures\Factory\BackupConfigurationFactory;
use App\Tests\Fixtures\Factory\BackupFactory;
use App\Tests\WebTestCase;

final class DashboardControllerTest extends WebTestCase
{
    public function testAnonymousVisitorIsSentToLogin(): void
    {
        $client = static::createClient();

        $client->request('GET', '/');

        $this->assertResponseRedirects('/login');
    }

    public function testDashboardListsEnabledConfigurationsAndTheInventory(): void
    {
        $client = $this->createAdminClient();
        $configuration = BackupConfigurationFactory::new()->mysql()->create(['name' => 'billing-db']);
        BackupFactory::new()->success()->create(['backupConfiguration' => $configuration]);
        BackupConfigurationFactory::new()->mysql()->create(['name' => 'retired-db', 'enabled' => false]);

        $crawler = $client->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'billing-db');
        $this->assertStringNotContainsString('retired-db', $crawler->filter('body')->text());
    }
}
