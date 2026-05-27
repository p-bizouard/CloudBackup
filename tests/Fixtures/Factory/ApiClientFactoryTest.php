<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Tests\KernelTestCase;

final class ApiClientFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsApiClient(): void
    {
        $apiClient = ApiClientFactory::createOne();

        $this->assertNotNull($apiClient->getId());
        $this->assertNotNull($apiClient->_real()->getName());
        $this->assertNotNull($apiClient->_real()->getClientId());
        $this->assertNotNull($apiClient->_real()->getSecret());
    }
}
