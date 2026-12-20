<?php

declare(strict_types=1);

namespace App\Tests\Bin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class CoverageFloorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/coverage-floor-'.bin2hex(random_bytes(4));
        new Filesystem()->mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->dir);
    }

    /**
     * @return iterable<string, array{int, int, string, int, string}>
     */
    public static function reports(): iterable
    {
        yield 'above the floor' => [80, 100, '70', 0, 'Line coverage: 80.00% (80/100), floor: 70%'];
        yield 'exactly on the floor' => [70, 100, '70', 0, 'Line coverage: 70.00% (70/100), floor: 70%'];
        yield 'under the floor' => [69, 100, '70', 1, 'Line coverage: 69.00% (69/100), floor: 70%'];
        yield 'no statement counts as zero' => [0, 0, '70', 1, 'Line coverage: 0.00% (0/0), floor: 70%'];
    }

    #[DataProvider('reports')]
    public function testExitCodeFollowsTheFloor(int $covered, int $statements, string $floor, int $exitCode, string $line): void
    {
        $report = $this->clover($covered, $statements);

        $process = $this->runFloor($report, $floor);

        $this->assertSame($exitCode, $process->getExitCode());
        $this->assertSame($line."\n", $process->getOutput());
        $this->assertSame(1 === $exitCode ? "Line coverage is under the floor.\n" : '', $process->getErrorOutput());
    }

    public function testUnreadableReportExitsWithTwo(): void
    {
        $process = $this->runFloor($this->dir.'/missing.xml', '70');

        $this->assertSame(2, $process->getExitCode());
        $this->assertSame('', $process->getOutput());
        $this->assertSame('Cannot read the Clover report '.$this->dir."/missing.xml\n", $process->getErrorOutput());
    }

    private function clover(int $covered, int $statements): string
    {
        $path = $this->dir.'/clover.xml';
        file_put_contents($path, \sprintf(
            '<?xml version="1.0"?><coverage><project><metrics statements="%d" coveredstatements="%d"/></project></coverage>',
            $statements,
            $covered,
        ));

        return $path;
    }

    private function runFloor(string $report, string $floor): Process
    {
        $process = new Process([\PHP_BINARY, \dirname(__DIR__, 2).'/bin/coverage-floor.php', $report, $floor]);
        $process->run();

        return $process;
    }
}
