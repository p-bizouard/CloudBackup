<?php

declare(strict_types=1);

namespace App\Tests\ApiModel;

use App\ApiModel\BackupEntry;
use PHPUnit\Framework\TestCase;

final class BackupEntryTest extends TestCase
{
    public function testPublicPropertiesRoundTrip(): void
    {
        $entry = new BackupEntry();
        $entry->id = 4271;
        $entry->status = 'backuped';
        $entry->date = '2026-01-15T10:30:00+00:00';
        $entry->size = 1073741824;

        $this->assertSame(4271, $entry->id);
        $this->assertSame('backuped', $entry->status);
        $this->assertSame('2026-01-15T10:30:00+00:00', $entry->date);
        $this->assertSame(1073741824, $entry->size);
    }

    public function testNullableDateAndSize(): void
    {
        $entry = new BackupEntry();
        $entry->id = 1;
        $entry->status = 'pending';
        $entry->date = null;
        $entry->size = null;

        $this->assertNull($entry->date);
        $this->assertNull($entry->size);
    }

    public function testIsFinalClass(): void
    {
        $reflection = new \ReflectionClass(BackupEntry::class);
        $this->assertTrue($reflection->isFinal());
    }
}
