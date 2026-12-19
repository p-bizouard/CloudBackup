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
        $this->assertTrue($apiClient->_real()->isEnabled());
        $this->assertTrue(password_verify(ApiClientFactory::PLAIN_SECRET, (string) $apiClient->_real()->getSecret()));
    }
}
