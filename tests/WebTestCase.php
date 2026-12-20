<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\User;
use App\Tests\Fixtures\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase as SymfonyWebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

abstract class WebTestCase extends SymfonyWebTestCase
{
    use Factories;
    use ResetDatabase;

    protected function createAdminClient(): KernelBrowser
    {
        $client = static::createClient();
        $admin = UserFactory::new()->admin()->create();
        $client->loginUser($admin->_real());

        return $client;
    }

    protected function asUser(User $user): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser($user);

        return $client;
    }
}
