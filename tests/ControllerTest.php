<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage\Test;

use DVDoug\Behat\CodeCoverage\Controller\Cli\CodeCoverageController;
use DVDoug\Behat\CodeCoverage\Extension;
use PHPUnit\Framework\TestCase;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Filter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

use function method_exists;
use function sys_get_temp_dir;
use function uniqid;

class ControllerTest extends TestCase
{
    public function testSkipCoverageOptionCreated(): void
    {
        $command = new Command();
        $controller = new CodeCoverageController(new Extension());
        $controller->configure($command);

        self::assertArrayHasKey('no-coverage', $command->getDefinition()->getOptions());
        self::assertArrayHasKey('warm-coverage-cache', $command->getDefinition()->getOptions());
    }

    public function testWarmCoverageCacheIsIgnoredWhenOptionIsAbsent(): void
    {
        $controller = new CodeCoverageController(new Extension());
        $input = $this->createStub(InputInterface::class);
        $input->method('getOption')->willReturnMap([['warm-coverage-cache', false]]);

        self::assertNull($controller->execute($input, $this->createStub(OutputInterface::class)));
    }

    public function testWarmCoverageCacheFailsWhenCoverageIsUnavailable(): void
    {
        $controller = new CodeCoverageController(new Extension());
        $controller->setCoverage(null);

        $input = $this->createStub(InputInterface::class);
        $input->method('getOption')->willReturnMap([['warm-coverage-cache', true]]);

        $output = $this->createMock(OutputInterface::class);
        $output->expects(self::once())->method('writeln');

        self::assertSame(1, $controller->execute($input, $output));
    }

    public function testWarmCoverageCacheFailsWhenCacheIsDisabled(): void
    {
        $driver = $this->createStub(Driver::class);
        if (method_exists(Driver::class, 'linesDependOnCompilation')) {
            $driver->method('linesDependOnCompilation')->willReturn(true);
        }

        $coverage = new CodeCoverage($driver, new Filter());
        $coverage->doNotCacheStaticAnalysis();

        $controller = new CodeCoverageController(new Extension());
        $controller->setCoverage($coverage);

        $input = $this->createStub(InputInterface::class);
        $input->method('getOption')->willReturnMap([['warm-coverage-cache', true]]);

        $output = $this->createMock(OutputInterface::class);
        $output->expects(self::once())->method('writeln');

        self::assertSame(1, $controller->execute($input, $output));
    }

    public function testWarmCoverageCacheWarmsConfiguredCache(): void
    {
        $source = __DIR__ . '/../src/Extension.php';
        $filter = new Filter();
        $filter->includeFile($source);

        $driver = $this->createStub(Driver::class);
        if (method_exists(Driver::class, 'linesDependOnCompilation')) {
            $driver->method('linesDependOnCompilation')->willReturn(true);
        }

        $cacheDir = sys_get_temp_dir() . '/behat-code-coverage-warm-' . uniqid();
        $coverage = new CodeCoverage($driver, $filter);
        $coverage->cacheStaticAnalysis($cacheDir);

        $controller = new CodeCoverageController(new Extension());
        $controller->setCoverage($coverage);

        $input = $this->createStub(InputInterface::class);
        $input->method('getOption')->willReturnMap([['warm-coverage-cache', true]]);

        $output = $this->createMock(OutputInterface::class);
        $output->expects(self::once())->method('writeln');

        self::assertSame(0, $controller->execute($input, $output));
        self::assertDirectoryExists($cacheDir);
    }
}
