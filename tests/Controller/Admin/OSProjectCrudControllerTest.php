<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Tests\Fixtures\Factory\OSProjectFactory;
use App\Tests\WebTestCase;

final class OSProjectCrudControllerTest extends WebTestCase
{
    use VisitsCrudPages;

    public function testPagesRender(): void
    {
        $client = $this->createAdminClient();
        $project = OSProjectFactory::createOne(['name' => 'tenant-prod']);

        $this->assertCrudPagesRender($client, 'o_s_project', (int) $project->getId());
        $this->assertSelectorTextContains('body', 'tenant-prod');
    }

    public function testNewProjectIsPrefilledWithTheConfiguredKeystoneSettings(): void
    {
        $client = $this->createAdminClient();
        $crawler = $client->request('GET', $this->crudUrl('o_s_project', 'new'));
        $form = $crawler->selectButton('saveAndReturn')->form();

        $this->assertSame('https://keystone.test:5000/v3', $form['OSProject[authUrl]']->getValue());
        $this->assertSame('3', $form['OSProject[identityApiVersion]']->getValue());
        $this->assertSame('test-users', $form['OSProject[userDomainName]']->getValue());
        $this->assertSame('test-projects', $form['OSProject[projectDomainName]']->getValue());
    }
}
