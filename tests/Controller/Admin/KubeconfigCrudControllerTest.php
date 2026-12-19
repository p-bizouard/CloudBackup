<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Tests\Fixtures\Factory\KubeconfigFactory;
use App\Tests\WebTestCase;

final class KubeconfigCrudControllerTest extends WebTestCase
{
    use VisitsCrudPages;

    public function testPagesRenderWithoutDetailPage(): void
    {
        $client = $this->createAdminClient();
        $kubeconfig = KubeconfigFactory::createOne(['name' => 'cluster-prod']);

        $this->assertCrudPagesRender($client, 'kubeconfig', (int) $kubeconfig->getId(), ['index', 'new', 'edit']);
        $this->assertSelectorExists('input[value="cluster-prod"]');

        $client->request('GET', $this->crudUrl('kubeconfig', 'detail', (int) $kubeconfig->getId()));
        $this->assertResponseStatusCodeSame(403);
    }
}
