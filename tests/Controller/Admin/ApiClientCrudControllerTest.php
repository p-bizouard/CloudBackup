<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\ApiClient;
use App\Tests\Fixtures\Factory\ApiClientFactory;
use App\Tests\WebTestCase;

final class ApiClientCrudControllerTest extends WebTestCase
{
    use VisitsCrudPages;

    public function testPagesRender(): void
    {
        $client = $this->createAdminClient();
        $apiClient = ApiClientFactory::createOne(['name' => 'inventory-reader']);

        $this->assertCrudPagesRender($client, 'api_client', (int) $apiClient->getId());
        $this->assertSelectorTextContains('body', 'inventory-reader');
    }

    public function testCreationGeneratesCredentialsAndShowsTheSecretOnce(): void
    {
        $client = $this->createAdminClient();
        $client->request('GET', $this->crudUrl('api_client', 'new'));

        $client->submitForm('saveAndReturn', ['ApiClient[name]' => 'grafana']);
        $crawler = $client->followRedirect();

        $this->assertSame(1, preg_match('/client_id: ([0-9a-f]{32}) — secret: ([0-9a-f]{48})/', $crawler->filter('body')->text(), $matches));
        $apiClient = $this->repository(ApiClient::class)->findOneBy(['name' => 'grafana']);
        $this->assertNotNull($apiClient);
        $this->assertSame($matches[1], $apiClient->getClientId());
        $this->assertTrue(password_verify($matches[2], (string) $apiClient->getSecret()));
    }

    public function testCreationWithAnEmptySecretGeneratesOne(): void
    {
        $client = $this->createAdminClient();
        $client->request('GET', $this->crudUrl('api_client', 'new'));

        $client->submitForm('saveAndReturn', ['ApiClient[name]' => 'grafana', 'ApiClient[plainSecret]' => '']);

        $apiClient = $this->repository(ApiClient::class)->findOneBy(['name' => 'grafana']);
        $this->assertNotNull($apiClient);
        $this->assertStringStartsWith('$2y$', (string) $apiClient->getSecret());
    }

    public function testEditingReplacesTheSecretOnlyWhenOneIsTyped(): void
    {
        $client = $this->createAdminClient();
        $apiClient = ApiClientFactory::createOne(['name' => 'inventory-reader']);
        $editUrl = $this->crudUrl('api_client', 'edit', (int) $apiClient->getId());

        $client->request('GET', $editUrl);
        $client->submitForm('saveAndReturn', ['ApiClient[name]' => 'inventory-reader-v2', 'ApiClient[plainSecret]' => '']);
        $unchanged = $this->repository(ApiClient::class)->find($apiClient->getId());
        $this->assertSame('inventory-reader-v2', $unchanged?->getName());
        $this->assertTrue(password_verify(ApiClientFactory::PLAIN_SECRET, (string) $unchanged->getSecret()));

        $client->request('GET', $editUrl);
        $client->submitForm('saveAndReturn', ['ApiClient[plainSecret]' => 'rotated-secret-value']);
        $crawler = $client->followRedirect();
        $rotated = $this->repository(ApiClient::class)->find($apiClient->getId());
        $this->assertTrue(password_verify('rotated-secret-value', (string) $rotated?->getSecret()));
        $this->assertStringContainsString('secret: rotated-secret-value', $crawler->filter('body')->text());
    }
}
