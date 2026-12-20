<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Tests\KernelTestCase;

final class OSProjectFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsOSProject(): void
    {
        $osProject = OSProjectFactory::createOne();

        $this->assertNotNull($osProject->getId());
        $this->assertNotNull($osProject->getName());
        $this->assertNotNull($osProject->getAuthUrl());
        $this->assertNotNull($osProject->getUsername());
    }
}
