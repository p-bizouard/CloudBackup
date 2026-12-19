<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use Doctrine\ORM\EntityRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * EasyAdmin builds every page from the controller's configure* methods: rendering a page
 * runs its fields, actions and filters. Routes are named admin_dashboard_<entity>_<page>.
 */
trait VisitsCrudPages
{
    private function crudUrl(string $entity, string $page, int|string|null $entityId = null): string
    {
        $parameters = null === $entityId ? [] : ['entityId' => $entityId];

        return static::getContainer()->get('router')->generate(\sprintf('admin_dashboard_%s_%s', $entity, $page), $parameters);
    }

    /**
     * @param list<string> $pages
     */
    private function assertCrudPagesRender(KernelBrowser $client, string $entity, int|string $entityId, array $pages = ['index', 'new', 'detail', 'edit']): void
    {
        foreach ($pages as $page) {
            $client->request('GET', $this->crudUrl($entity, $page, \in_array($page, ['detail', 'edit'], true) ? $entityId : null));
            $this->assertResponseIsSuccessful(\sprintf('The %s page of %s does not render.', $page, $entity));
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $entityClass
     *
     * @return EntityRepository<T>
     */
    private function repository(string $entityClass): EntityRepository
    {
        $manager = static::getContainer()->get('doctrine')->getManager();
        $manager->clear();

        return $manager->getRepository($entityClass);
    }
}
