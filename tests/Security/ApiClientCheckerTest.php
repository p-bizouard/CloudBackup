<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\ApiClient;
use App\Entity\User;
use App\Security\ApiClientChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

final class ApiClientCheckerTest extends TestCase
{
    public function testEnabledClientAndOtherUsersPass(): void
    {
        $this->expectNotToPerformAssertions();
        $checker = new ApiClientChecker();

        $checker->checkPreAuth(new ApiClient()->setEnabled(true));
        $checker->checkPreAuth(new User());
        $checker->checkPostAuth(new ApiClient()->setEnabled(false));
    }

    public function testDisabledClientIsRejectedBeforeAuthentication(): void
    {
        $this->expectException(CustomUserMessageAccountStatusException::class);
        $this->expectExceptionMessage('API client is disabled.');

        new ApiClientChecker()->checkPreAuth(new ApiClient()->setEnabled(false));
    }
}
