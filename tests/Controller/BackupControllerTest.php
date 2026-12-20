<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\WebTestCase;

final class BackupControllerTest extends WebTestCase
{
    public function testStartRunsTheBackupCommandAndReturnsToTheReferer(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/command/backup/start', server: ['HTTP_REFERER' => '/backup-configuration']);

        $this->assertResponseRedirects('/backup-configuration');
        $client->followRedirect();
        $this->assertSelectorTextContains('body', 'Backup done');
    }

    public function testStartWithoutRefererReturnsToTheBackupList(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/command/backup/start');

        $this->assertResponseRedirects('/backup');
    }
}
