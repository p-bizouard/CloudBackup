<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\Log;
use App\Tests\KernelTestCase;

final class LogFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsLog(): void
    {
        $log = LogFactory::createOne();

        $this->assertNotNull($log->getId());
        $this->assertNotEmpty($log->_real()->getMessage());
        $this->assertNotEmpty($log->_real()->getLevel());
        $this->assertNotNull($log->_real()->getBackup());
    }

    public function testErrorStateSetsLevelError(): void
    {
        $log = LogFactory::new()->error()->create();

        $this->assertSame(Log::LOG_ERROR, $log->_real()->getLevel());
    }

    public function testWarningStateSetsLevelWarning(): void
    {
        $log = LogFactory::new()->warning()->create();

        $this->assertSame(Log::LOG_WARNING, $log->_real()->getLevel());
    }

    public function testNoticeStateSetsLevelNotice(): void
    {
        $log = LogFactory::new()->notice()->create();

        $this->assertSame(Log::LOG_NOTICE, $log->_real()->getLevel());
    }

    public function testInfoStateSetsLevelInfo(): void
    {
        $log = LogFactory::new()->info()->create();

        $this->assertSame(Log::LOG_INFO, $log->_real()->getLevel());
    }
}
