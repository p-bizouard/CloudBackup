<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use Zenstruck\Foundry\Persistence\PersistentObjectFactory;
use App\Entity\Log;

/**
 * @extends PersistentObjectFactory<Log>
 */
final class LogFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Log::class;
    }

    public function error(): static
    {
        return $this->with(['level' => Log::LOG_ERROR]);
    }

    public function warning(): static
    {
        return $this->with(['level' => Log::LOG_WARNING]);
    }

    public function notice(): static
    {
        return $this->with(['level' => Log::LOG_NOTICE]);
    }

    public function info(): static
    {
        return $this->with(['level' => Log::LOG_INFO]);
    }

    protected function defaults(): array
    {
        return [
            'message' => self::faker()->sentence(),
            'level' => Log::LOG_INFO,
            'backup' => BackupFactory::new(),
        ];
    }
}
