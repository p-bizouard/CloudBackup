<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Entity\Backup;
use App\Twig\AppExtension;
use PHPUnit\Framework\TestCase;
use Twig\TwigFilter;

final class AppExtensionTest extends TestCase
{
    /**
     * @return array<string, TwigFilter>
     */
    private function filtersByName(): array
    {
        $filters = [];
        foreach ((new AppExtension())->getFilters() as $filter) {
            $filters[$filter->getName()] = $filter;
        }

        return $filters;
    }

    public function testRegistersExactlyTheTwoFilters(): void
    {
        $this->assertSame(['humanizeFileSize', 'bootstrapColor'], array_keys($this->filtersByName()));
    }

    public function testHumanizeFileSizeFilterDelegatesToStringUtils(): void
    {
        $callable = $this->filtersByName()['humanizeFileSize']->getCallable();
        $this->assertIsCallable($callable);

        $this->assertSame('2kB', $callable(2048));
        $this->assertSame('N/A', $callable(null));
    }

    public function testBootstrapColorFilterDelegatesToBackup(): void
    {
        $callable = $this->filtersByName()['bootstrapColor']->getCallable();
        $this->assertIsCallable($callable);

        $this->assertSame(Backup::staticBootstrapColor('backuped'), $callable('backuped'));
        $this->assertSame(Backup::staticBootstrapColor('unknown-place'), $callable('unknown-place'));
    }
}
