<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\ApiClient;
use App\Tests\Fixtures\Factory\ApiClientFactory;
use App\Tests\Fixtures\Factory\BackupConfigurationFactory;
use App\Tests\Fixtures\Factory\BackupFactory;
use App\Tests\WebTestCase;

final class InventoryApiControllerTest extends WebTestCase
{
    private const string JSON_INVENTORY_URL = '/api/inventory.json';
    private const string SERIALIZED_JSON_INVENTORY_ENTRY = '"name":"billing-db"';
    private const string SERIALIZED_YAML_INVENTORY_ENTRY = 'name: billing-db';

    /** @return array{PHP_AUTH_USER: string, PHP_AUTH_PW: string} */
    private function credentials(string $clientId, string $secret = ApiClientFactory::PLAIN_SECRET): array
    {
        return ['PHP_AUTH_USER' => $clientId, 'PHP_AUTH_PW' => $secret];
    }

    public function testJsonInventoryListsEnabledConfigurationsAndStampsTheClient(): void
    {
        $client = static::createClient();
        $apiClient = ApiClientFactory::createOne(['clientId' => 'inventory-reader']);
        BackupFactory::new()->success()->create(['backupConfiguration' => BackupConfigurationFactory::new()->mysql()->create(['name' => 'billing-db'])]);
        BackupConfigurationFactory::new()->mysql()->create(['name' => 'retired-db', 'enabled' => false]);

        $client->request('GET', self::JSON_INVENTORY_URL, server: $this->credentials('inventory-reader'));

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $entries = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        $this->assertIsArray($entries);
        $this->assertStringContainsString('billing-db', (string) $client->getResponse()->getContent());
        $this->assertStringNotContainsString('retired-db', (string) $client->getResponse()->getContent());
        static::getContainer()->get('doctrine')->getManager()->clear();
        $this->assertNotNull(static::getContainer()->get('doctrine')->getRepository(ApiClient::class)->find($apiClient->getId())?->getLastUsedAt());
    }

    public function testYamlInventoryUsesTheYamlContentType(): void
    {
        $client = static::createClient();
        ApiClientFactory::createOne(['clientId' => 'inventory-reader']);
        BackupConfigurationFactory::new()->mysql()->create(['name' => 'billing-db']);

        $client->request('GET', '/api/inventory.yaml', server: $this->credentials('inventory-reader'));

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/yaml; charset=UTF-8');
        $this->assertStringContainsString('billing-db', (string) $client->getResponse()->getContent());
    }

    public function testRejectsMissingWrongOrDisabledCredentials(): void
    {
        $client = static::createClient();
        ApiClientFactory::createOne(['clientId' => 'inventory-reader']);
        ApiClientFactory::createOne(['clientId' => 'revoked-reader', 'enabled' => false]);
        BackupConfigurationFactory::new()->mysql()->create(['name' => 'billing-db']);

        $client->request('GET', self::JSON_INVENTORY_URL);
        $this->assertResponseStatusCodeSame(401);
        $this->assertResponseLeaksNoInventory($client->getResponse()->getContent());

        $client->request('GET', self::JSON_INVENTORY_URL, server: $this->credentials('inventory-reader', 'wrong-secret'));
        $this->assertResponseStatusCodeSame(401);
        $this->assertResponseLeaksNoInventory($client->getResponse()->getContent());

        $client->request('GET', '/api/inventory.yaml', server: $this->credentials('revoked-reader'));
        $this->assertResponseStatusCodeSame(401);
        $this->assertResponseLeaksNoInventory($client->getResponse()->getContent());
    }

    public function testAdminSessionIsNotEnoughForTheApi(): void
    {
        $client = $this->createAdminClient();
        BackupConfigurationFactory::new()->mysql()->create(['name' => 'billing-db']);

        $client->request('GET', self::JSON_INVENTORY_URL);

        $this->assertResponseStatusCodeSame(403);
        $this->assertResponseLeaksNoInventory($client->getResponse()->getContent());
    }

    private function assertResponseLeaksNoInventory(string|false $body): void
    {
        $this->assertStringNotContainsString(self::SERIALIZED_JSON_INVENTORY_ENTRY, (string) $body);
        $this->assertStringNotContainsString(self::SERIALIZED_YAML_INVENTORY_ENTRY, (string) $body);
        $this->assertResponseHeaderNotSame('Content-Type', 'application/json');
    }
}
