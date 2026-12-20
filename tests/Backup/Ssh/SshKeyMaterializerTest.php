<?php

declare(strict_types=1);

namespace App\Tests\Backup\Ssh;

use App\Backup\Ssh\SshKeyMaterializer;
use PHPUnit\Framework\TestCase;

final class SshKeyMaterializerTest extends TestCase
{
    public function testWriteTempKeyStripsCarriageReturnsAndEndsWithNewline(): void
    {
        $materializer = new SshKeyMaterializer();

        $path = $materializer->writeTempKey("-----BEGIN KEY-----\r\nabc\r\n-----END KEY-----");

        try {
            $this->assertStringStartsWith('/tmp/key_', $path);
            $this->assertSame("-----BEGIN KEY-----\nabc\n-----END KEY-----\n", file_get_contents($path));
        } finally {
            $materializer->cleanup($path);
        }

        $this->assertFileDoesNotExist($path);
    }

    public function testCleanupToleratesNullAndMissingFiles(): void
    {
        $this->expectNotToPerformAssertions();
        $materializer = new SshKeyMaterializer();

        $materializer->cleanup(null);
        $materializer->cleanup('/tmp/key_does_not_exist_'.bin2hex(random_bytes(4)));
    }
}
