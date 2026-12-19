<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Fixtures\Factory\UserFactory;
use App\Tests\WebTestCase;

final class SecurityControllerTest extends WebTestCase
{
    public function testLoginWithValidCredentialsOpensTheDashboard(): void
    {
        $client = static::createClient();
        UserFactory::new()->admin()->create(['email' => 'admin@example.test']);
        $crawler = $client->request('GET', '/login');
        $this->assertResponseIsSuccessful();

        $client->submit($crawler->filter('form')->form(['_username' => 'admin@example.test', '_password' => UserFactory::PLAIN_PASSWORD]));

        $this->assertResponseRedirects('/');
        $client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    public function testLoginWithAWrongPasswordShowsTheErrorAndKeepsTheUsername(): void
    {
        $client = static::createClient();
        UserFactory::new()->admin()->create(['email' => 'admin@example.test']);
        $crawler = $client->request('GET', '/login');

        $client->submit($crawler->filter('form')->form(['_username' => 'admin@example.test', '_password' => 'not-the-password']));

        $this->assertResponseRedirects('/login');
        $crawler = $client->followRedirect();
        $this->assertSelectorExists('.alert-danger, .invalid-feedback, .alert');
        $this->assertSame('admin@example.test', $crawler->filter('input[name="_username"]')->attr('value'));
    }

    public function testLogoutEndsTheSession(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/logout');
        $this->assertResponseRedirects();

        $client->request('GET', '/');
        $this->assertResponseRedirects('/login');
    }

    public function testCasLoginRedirectsToTheCasServerWithTheLoginPageAsService(): void
    {
        $client = static::createClient();

        $client->request('GET', '/cas_login');

        $this->assertResponseRedirects();
        $location = (string) $client->getResponse()->headers->get('Location');
        $this->assertStringStartsWith((string) static::getContainer()->getParameter('cas_login_url').'?service=', $location);
        $this->assertStringEndsWith(urlencode('http://localhost/login'), $location);
    }
}
