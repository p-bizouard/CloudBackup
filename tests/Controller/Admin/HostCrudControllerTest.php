<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Host;
use App\Tests\Fixtures\Factory\HostFactory;
use App\Tests\WebTestCase;

final class HostCrudControllerTest extends WebTestCase
{
    use VisitsCrudPages;

    public function testPagesRender(): void
    {
        $client = $this->createAdminClient();
        $host = HostFactory::createOne(['name' => 'web-01']);

        $this->assertCrudPagesRender($client, 'host', (int) $host->getId());
        $this->assertSelectorTextContains('body', 'web-01');
    }

    public function testCreatesAHostFromTheForm(): void
    {
        $client = $this->createAdminClient();
        $client->request('GET', $this->crudUrl('host', 'new'));

        $client->submitForm('saveAndReturn', [
            'Host[name]' => 'db-02',
            'Host[ip]' => '127.0.0.2',
            'Host[login]' => 'backup',
            'Host[port]' => '2222',
        ]);

        $this->assertResponseRedirects();
        $host = $this->repository(Host::class)->findOneBy(['name' => 'db-02']);
        $this->assertNotNull($host);
        $this->assertSame(2222, $host->getPort());
        $this->assertSame('db-02', $host->getSlug());
    }

    public function testDuplicatesAHostAndOpensTheCopy(): void
    {
        $client = $this->createAdminClient();
        $host = HostFactory::createOne(['name' => 'web-01', 'login' => 'deploy']);

        $client->request('GET', $this->crudUrl('host', 'admin_host_copy_entity', (int) $host->getId()));

        $copy = $this->repository(Host::class)->findOneBy(['name' => 'Copy web-01']);
        $this->assertNotNull($copy);
        $this->assertNotSame($host->getId(), $copy->getId());
        $this->assertSame('deploy', $copy->getLogin());
        $this->assertSame('copy-web-01', $copy->getSlug());
        $this->assertResponseRedirects($this->crudUrl('host', 'edit', (int) $copy->getId()));
    }
}
