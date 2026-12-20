<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Tests\KernelTestCase;

final class KubeconfigFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsKubeconfig(): void
    {
        $kubeconfig = KubeconfigFactory::createOne();

        $this->assertNotNull($kubeconfig->getId());
        $this->assertNotNull($kubeconfig->_real()->getName());
    }
}
