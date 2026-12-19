<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Tests\Fixtures\Factory\BackupFactory;
use App\Tests\Fixtures\Factory\LogFactory;
use App\Tests\WebTestCase;

final class LogCrudControllerTest extends WebTestCase
{
    use VisitsCrudPages;

    public function testListAndDetailRenderWithoutEditLinks(): void
    {
        $client = $this->createAdminClient();
        $log = LogFactory::createOne(['backup' => BackupFactory::createOne(), 'message' => 'restic check passed']);

        $this->assertCrudPagesRender($client, 'log', (int) $log->getId(), ['index', 'detail']);
        $this->assertSelectorTextContains('body', 'restic check passed');
        $this->assertSelectorNotExists(\sprintf('a[href*="%s"]', $this->crudUrl('log', 'edit', (int) $log->getId())));
    }
}
