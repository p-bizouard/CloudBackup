<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Tests\KernelTestCase;

final class OSInstanceFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsOSInstance(): void
    {
        $osInstance = OSInstanceFactory::createOne();

        $this->assertNotNull($osInstance->getId());
        $this->assertNotNull($osInstance->getName());
        $this->assertNotNull($osInstance->getOSRegionName());
        $this->assertNotNull($osInstance->getOSProject());
    }
}
