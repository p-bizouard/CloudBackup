<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Storage;
use App\Tests\Fixtures\Factory\StorageFactory;
use App\Tests\WebTestCase;

final class StorageCrudControllerTest extends WebTestCase
{
    use VisitsCrudPages;

    private const string RESTIC_REPO = 's3:https://s3.example.test/bucket';

    public function testPagesRender(): void
    {
        $client = $this->createAdminClient();
        $storage = StorageFactory::new()->restic()->create(['name' => 'minio-restic', 'resticRepo' => self::RESTIC_REPO]);

        $this->assertCrudPagesRender($client, 'storage', (int) $storage->getId());
        $this->assertSelectorTextContains('body', 'minio-restic');
    }

    public function testDuplicatesAStorageAndOpensTheCopy(): void
    {
        $client = $this->createAdminClient();
        $storage = StorageFactory::new()->restic()->create(['name' => 'minio-restic', 'resticRepo' => self::RESTIC_REPO]);

        $client->request('GET', $this->crudUrl('storage', 'admin_storage_copy_entity', (int) $storage->getId()));

        $copy = $this->repository(Storage::class)->findOneBy(['name' => 'Copy minio-restic']);
        $this->assertNotNull($copy);
        $this->assertNotSame($storage->getId(), $copy->getId());
        $this->assertSame(self::RESTIC_REPO, $copy->getResticRepo());
        $this->assertResponseRedirects($this->crudUrl('storage', 'edit', (int) $copy->getId()));
    }
}
