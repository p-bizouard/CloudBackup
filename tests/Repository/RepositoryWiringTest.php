<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\ApiClient;
use App\Entity\Host;
use App\Entity\Kubeconfig;
use App\Entity\Log;
use App\Entity\OSInstance;
use App\Entity\OSProject;
use App\Entity\Storage;
use App\Repository\ApiClientRepository;
use App\Repository\HostRepository;
use App\Repository\KubeconfigRepository;
use App\Repository\LogRepository;
use App\Repository\OSInstanceRepository;
use App\Repository\OSProjectRepository;
use App\Repository\StorageRepository;
use App\Tests\KernelTestCase;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * These repositories declare no query of their own: the test checks that each one
 * is a service bound to its entity.
 */
final class RepositoryWiringTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{class-string, class-string}>
     */
    public static function repositoryProvider(): iterable
    {
        yield 'api client' => [ApiClientRepository::class, ApiClient::class];
        yield 'host' => [HostRepository::class, Host::class];
        yield 'kubeconfig' => [KubeconfigRepository::class, Kubeconfig::class];
        yield 'log' => [LogRepository::class, Log::class];
        yield 'os instance' => [OSInstanceRepository::class, OSInstance::class];
        yield 'os project' => [OSProjectRepository::class, OSProject::class];
        yield 'storage' => [StorageRepository::class, Storage::class];
    }

    /**
     * @param class-string $repositoryClass
     * @param class-string $entityClass
     */
    #[DataProvider('repositoryProvider')]
    public function testRepositoryServiceIsBoundToItsEntity(string $repositoryClass, string $entityClass): void
    {
        $repository = self::getContainer()->get($repositoryClass);

        $this->assertInstanceOf($repositoryClass, $repository);
        $this->assertInstanceOf(EntityRepository::class, $repository);
        $this->assertSame($entityClass, $repository->getClassName());
    }

    /**
     * @param class-string $repositoryClass
     * @param class-string $entityClass
     */
    #[DataProvider('repositoryProvider')]
    public function testEntityManagerReturnsTheCustomRepository(string $repositoryClass, string $entityClass): void
    {
        $repository = self::getContainer()->get('doctrine')->getManager()->getRepository($entityClass);

        $this->assertInstanceOf($repositoryClass, $repository);
    }
}
