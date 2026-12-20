<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Tests\Fixtures\Factory\OSInstanceFactory;
use App\Tests\WebTestCase;

final class OSInstanceCrudControllerTest extends WebTestCase
{
    use VisitsCrudPages;

    public function testPagesRender(): void
    {
        $client = $this->createAdminClient();
        $instance = OSInstanceFactory::createOne(['name' => 'vm-gitlab']);

        $this->assertCrudPagesRender($client, 'o_s_instance', (string) $instance->getId());
        $this->assertSelectorTextContains('body', 'vm-gitlab');
    }
}
