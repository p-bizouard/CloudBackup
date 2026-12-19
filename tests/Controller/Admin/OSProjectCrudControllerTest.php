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

        $this->assertSame($this->env('OS_AUTH_URL'), $form['OSProject[authUrl]']->getValue());
        $this->assertSame($this->env('OS_IDENTITY_API_VERSION'), $form['OSProject[identityApiVersion]']->getValue());
        $this->assertSame($this->env('OS_USER_DOMAIN_NAME'), $form['OSProject[userDomainName]']->getValue());
        $this->assertSame($this->env('OS_PROJECT_DOMAIN_NAME'), $form['OSProject[projectDomainName]']->getValue());
    }

    /** The defaults come from the OS_* environment variables the controller is wired with. */
    private function env(string $name): string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? '';

        return \is_scalar($value) ? (string) $value : '';
    }
}
