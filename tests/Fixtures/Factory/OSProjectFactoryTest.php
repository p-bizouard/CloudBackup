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
        $this->assertNotNull($osProject->_real()->getName());
        $this->assertNotNull($osProject->_real()->getAuthUrl());
        $this->assertNotNull($osProject->_real()->getUsername());
    }
}
