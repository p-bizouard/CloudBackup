<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Repository\ApiClientRepository;
use App\Tests\Fixtures\Factory\ApiClientFactory;
use App\Tests\KernelTestCase;

final class ApiClientRepositoryTest extends KernelTestCase
{
    public function testFindOneByClientId(): void
    {
        $client = ApiClientFactory::createOne(['clientId' => 'inventory-reader'])->_real();
        ApiClientFactory::createOne(['clientId' => 'other-client']);
        $repository = self::getContainer()->get(ApiClientRepository::class);

        $this->assertSame($client->getId(), $repository->findOneByClientId('inventory-reader')?->getId());
        $this->assertNull($repository->findOneByClientId('unknown'));
    }
}
