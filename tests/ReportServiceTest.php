<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage\Test;

use DVDoug\Behat\CodeCoverage\Service\ReportService;
use PHPUnit\Framework\TestCase;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Driver\Granularity;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Driver\XdebugNotAvailableException;
use SebastianBergmann\CodeCoverage\Driver\XdebugNotEnabledException;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\NoCodeCoverageDriverAvailableException;
use SebastianBergmann\CodeCoverage\NoSupportedDriverAvailableException;
use SebastianBergmann\CodeCoverage\Report\Html\Views;
use Symfony\Component\Filesystem\Filesystem;

use function enum_exists;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function method_exists;
use function ob_get_clean;
use function ob_start;
use function str_contains;
use function sys_get_temp_dir;
use function uniqid;

class ReportServiceTest extends TestCase
{
    public function testCanGenerateTextReport(): void
    {
        $driver = $this->createStub(Driver::class);
        $coverage = new CodeCoverage($driver, new Filter());

        $reportService = new ReportService(
            [
                'text' => [
                    'target' => null,
                    'lowUpperBound' => 50,
                    'highLowerBound' => 90,
                    'showColors' => true,
                    'showUncoveredFiles' => true,
                    'showOnlySummary' => true,
                ],
            ]
        );

        ob_start();
        $reportService->generateReport($coverage);
        $report = ob_get_clean();

        self::assertNotEmpty($report);
    }

    public function testCanGenerateTextReportToFile(): void
    {
        $filesystem = new Filesystem();
        $reportDirectory = sys_get_temp_dir() . '/report-text';
        $reportFilename = $reportDirectory . '/coverage.txt';
        $filesystem->remove($reportDirectory);

        $driver = $this->createStub(Driver::class);
        $coverage = new CodeCoverage($driver, new Filter());

        $reportService = new ReportService(
            [
                'text' => [
                    'target' => $reportFilename,
                    'lowUpperBound' => 50,
                    'highLowerBound' => 90,
                    'showColors' => true,
                    'showUncoveredFiles' => true,
                    'showOnlySummary' => true,
                ],
            ]
        );

        ob_start();
        $reportService->generateReport($coverage);
        $stdout = ob_get_clean();

        self::assertNotEmpty($stdout);
        self::assertFileExists($reportFilename);
        self::assertSame($stdout, file_get_contents($reportFilename));

        $filesystem->remove($reportDirectory);
    }

    public function testCanGenerateCloverReport(): void
    {
        $filesystem = new Filesystem();
        $reportFilename = sys_get_temp_dir() . '/clover.xml';
        $filesystem->remove($reportFilename);

        $driver = $this->createStub(Driver::class);
        $coverage = new CodeCoverage($driver, new Filter());

        $reportService = new ReportService(
            [
                'clover' => [
                    'target' => $reportFilename,
                    'name' => 'SomeName',
                ],
            ]
        );

        $reportService->generateReport($coverage);
        $report = file_get_contents($reportFilename);

        self::assertNotEmpty($report);

        $filesystem->remove($reportFilename);
    }

    public function testCanGenerateOpenCloverReport(): void
    {
        $filesystem = new Filesystem();
        $reportFilename = sys_get_temp_dir() . '/openclover.xml';
        $filesystem->remove($reportFilename);

        $driver = $this->createStub(Driver::class);
        $coverage = new CodeCoverage($driver, new Filter());

        $reportService = new ReportService(
            [
                'openclover' => [
                    'target' => $reportFilename,
                    'name' => 'SomeName',
                ],
            ]
        );

        $reportService->generateReport($coverage);
        $report = file_get_contents($reportFilename);

        self::assertNotEmpty($report);

        $filesystem->remove($reportFilename);
    }

    public function testCanGenerateCrap4jReport(): void
    {
        $filesystem = new Filesystem();
        $reportFilename = sys_get_temp_dir() . '/crap4j.xml';
        $filesystem->remove($reportFilename);

        $driver = $this->createStub(Driver::class);
        $coverage = new CodeCoverage($driver, new Filter());

        $reportService = new ReportService(
            [
                'crap4j' => [
                    'target' => $reportFilename,
                    'name' => 'SomeName',
                    'threshold' => 30,
                ],
            ]
        );

        $reportService->generateReport($coverage);
        $report = file_get_contents($reportFilename);

        self::assertNotEmpty($report);

        $filesystem->remove($reportFilename);
    }

    public function testCanGeneratePHPReport(): void
    {
        $filesystem = new Filesystem();
        $reportFilename = sys_get_temp_dir() . '/report.php';
        $filesystem->remove($reportFilename);

        $driver = $this->createStub(Driver::class);
        if (method_exists(Driver::class, 'granularity')) {
            $driver->method('granularity')->willReturn(Granularity::Line);
        }
        $coverage = new CodeCoverage($driver, new Filter());

        $reportService = new ReportService(
            [
                'php' => [
                    'target' => $reportFilename,
                    'includeGitInformation' => false,
                ],
            ]
        );

        $reportService->generateReport($coverage);
        $report = file_get_contents($reportFilename);

        self::assertNotEmpty($report);

        $filesystem->remove($reportFilename);
    }

    public function testCanGenerateSerializedReport(): void
    {
        $filesystem = new Filesystem();
        $reportFilename = sys_get_temp_dir() . '/coverage.cov';
        $filesystem->remove($reportFilename);

        $driver = $this->createStub(Driver::class);
        if (method_exists(Driver::class, 'granularity')) {
            $driver->method('granularity')->willReturn(Granularity::Line);
        }
        $coverage = new CodeCoverage($driver, new Filter());

        $reportService = new ReportService(
            [
                'serialized' => [
                    'target' => $reportFilename,
                    'includeGitInformation' => false,
                ],
            ]
        );

        $reportService->generateReport($coverage);
        $report = file_get_contents($reportFilename);

        self::assertNotEmpty($report);

        $filesystem->remove($reportFilename);
    }

    public function testCanGenerateHTMLReport(): void
    {
        $filesystem = new Filesystem();
        $reportDirectory = sys_get_temp_dir() . '/report-html';
        $filesystem->remove($reportDirectory);

        $driver = $this->createStub(Driver::class);
        $coverage = new CodeCoverage($driver, new Filter());

        $reportService = new ReportService(
            [
                'html' => $this->htmlReportConfig($reportDirectory),
            ]
        );

        $reportService->generateReport($coverage);
        self::assertFileExists($reportDirectory . '/index.html');
        if (enum_exists(Views::class)) {
            self::assertFileExists($reportDirectory . '/_classes/index.html');
        }

        $filesystem->remove($reportDirectory);
    }

    public function testCanGenerateHTMLReportWithOnlyFileView(): void
    {
        $filesystem = new Filesystem();
        $reportDirectory = sys_get_temp_dir() . '/report-html-file-view';
        $filesystem->remove($reportDirectory);

        $driver = $this->createStub(Driver::class);
        $coverage = new CodeCoverage($driver, new Filter());

        $config = $this->htmlReportConfig($reportDirectory);
        $config['fileView'] = true;
        $config['classView'] = false;

        $reportService = new ReportService(
            [
                'html' => $config,
            ]
        );

        $reportService->generateReport($coverage);
        self::assertFileExists($reportDirectory . '/index.html');
        if (enum_exists(Views::class)) {
            self::assertDirectoryDoesNotExist($reportDirectory . '/_classes');
        }

        $filesystem->remove($reportDirectory);
    }

    public function testCanGenerateHTMLReportWithOnlyClassView(): void
    {
        $filesystem = new Filesystem();
        $reportDirectory = sys_get_temp_dir() . '/report-html-class-view';
        $filesystem->remove($reportDirectory);

        $driver = $this->createStub(Driver::class);
        $coverage = new CodeCoverage($driver, new Filter());

        $config = $this->htmlReportConfig($reportDirectory);
        $config['fileView'] = false;
        $config['classView'] = true;

        $reportService = new ReportService(
            [
                'html' => $config,
            ]
        );

        $reportService->generateReport($coverage);
        self::assertFileExists($reportDirectory . '/index.html');
        if (enum_exists(Views::class)) {
            self::assertDirectoryDoesNotExist($reportDirectory . '/_classes');
        }

        $filesystem->remove($reportDirectory);
    }

    public function testHtmlViewOptionsAreIgnoredWhenUnsupported(): void
    {
        if (enum_exists(Views::class)) {
            $this->markTestSkipped('HTML views are supported by the installed php-code-coverage');
        }

        $filesystem = new Filesystem();
        $reportDirectory = sys_get_temp_dir() . '/report-html-views-unsupported';
        $filesystem->remove($reportDirectory);

        $driver = $this->createStub(Driver::class);
        $coverage = new CodeCoverage($driver, new Filter());

        $config = $this->htmlReportConfig($reportDirectory);
        $config['fileView'] = false;
        $config['classView'] = true;

        $reportService = new ReportService(
            [
                'html' => $config,
            ]
        );

        $reportService->generateReport($coverage);
        self::assertFileExists($reportDirectory . '/index.html');
        self::assertDirectoryDoesNotExist($reportDirectory . '/_classes');

        $filesystem->remove($reportDirectory);
    }

    public function testCanGenerateXMLReport(): void
    {
        $filesystem = new Filesystem();
        $reportDirectory = sys_get_temp_dir() . '/report-xml';
        $filesystem->remove($reportDirectory);

        $driver = $this->createStub(Driver::class);
        $coverage = new CodeCoverage($driver, new Filter());

        $reportService = new ReportService(
            [
                'xml' => [
                    'target' => $reportDirectory,
                    'includeSource' => true,
                ],
            ]
        );

        $reportService->generateReport($coverage);
        self::assertFileExists($reportDirectory . '/index.xml');

        $filesystem->remove($reportDirectory);
    }

    public function testXMLReportHonoursIncludeSource(): void
    {
        try {
            $selector = new Selector();
            $selector->forLineCoverage(new Filter());
        } catch (NoSupportedDriverAvailableException|NoCodeCoverageDriverAvailableException|XdebugNotEnabledException|XdebugNotAvailableException $e) {
            $this->markTestSkipped('Requires code coverage enabled');
        }

        $filesystem = new Filesystem();
        $sourceFile = sys_get_temp_dir() . '/' . uniqid('bcc-xml-src-', true) . '.php';
        file_put_contents($sourceFile, "<?php\n\$bccXmlIncludeSourceSample = 1;\n");

        $filter = new Filter();
        $filter->includeFile($sourceFile);
        $coverage = new CodeCoverage((new Selector())->forLineCoverage($filter), $filter);
        $coverage->includeUncoveredFiles();
        $coverage->start('test');
        include $sourceFile;
        $coverage->stop();

        $withSourceDirectory = sys_get_temp_dir() . '/report-xml-with-source';
        $withoutSourceDirectory = sys_get_temp_dir() . '/report-xml-without-source';
        $filesystem->remove($withSourceDirectory);
        $filesystem->remove($withoutSourceDirectory);

        (new ReportService(
            [
                'xml' => [
                    'target' => $withSourceDirectory,
                    'includeSource' => true,
                ],
            ]
        ))->generateReport($coverage);

        (new ReportService(
            [
                'xml' => [
                    'target' => $withoutSourceDirectory,
                    'includeSource' => false,
                ],
            ]
        ))->generateReport($coverage);

        self::assertTrue($this->xmlReportContainsSource($withSourceDirectory));
        self::assertFalse($this->xmlReportContainsSource($withoutSourceDirectory));

        $filesystem->remove($withSourceDirectory);
        $filesystem->remove($withoutSourceDirectory);
        $filesystem->remove($sourceFile);
    }

    public function testCanGenerateCoberturaReport(): void
    {
        $filesystem = new Filesystem();
        $reportFilename = sys_get_temp_dir() . '/cobertura.xml';
        $filesystem->remove($reportFilename);

        $driver = $this->createStub(Driver::class);
        $coverage = new CodeCoverage($driver, new Filter());

        $reportService = new ReportService(
            [
                'cobertura' => [
                    'target' => $reportFilename,
                ],
            ]
        );

        $reportService->generateReport($coverage);
        $report = file_get_contents($reportFilename);

        self::assertNotEmpty($report);

        $filesystem->remove($reportFilename);
    }

    public function testCanGenerateMultipleReport(): void
    {
        $filesystem = new Filesystem();
        $cloverReportFilename = sys_get_temp_dir() . '/clover.xml';
        $crap4jReportFilename = sys_get_temp_dir() . '/crap4j.xml';
        $filesystem->remove($cloverReportFilename);
        $filesystem->remove($crap4jReportFilename);

        $driver = $this->createStub(Driver::class);
        $coverage = new CodeCoverage($driver, new Filter());

        $reportService = new ReportService(
            [
                'clover' => [
                    'target' => $cloverReportFilename,
                    'name' => 'SomeName',
                ],
                'crap4j' => [
                    'target' => $crap4jReportFilename,
                    'name' => 'SomeName',
                    'threshold' => 30,
                ],
            ]
        );

        $reportService->generateReport($coverage);
        $cloverReport = file_get_contents($cloverReportFilename);
        $crap4jReport = file_get_contents($crap4jReportFilename);

        self::assertNotEmpty($cloverReport);
        self::assertNotEmpty($crap4jReport);

        $filesystem->remove($cloverReportFilename);
        $filesystem->remove($crap4jReportFilename);
    }

    private function xmlReportContainsSource(string $reportDirectory): bool
    {
        $xmlFiles = glob($reportDirectory . '/*.xml');
        if ($xmlFiles === false) {
            return false;
        }

        foreach ($xmlFiles as $xmlFile) {
            if (str_contains(file_get_contents($xmlFile), '<source')) {
                return true;
            }
        }

        return false;
    }

    private function htmlReportConfig(string $target): array
    {
        return [
            'target' => $target,
            'lowUpperBound' => 50,
            'highLowerBound' => 90,
            'colors' => [
                'successLow' => '#d6e6f2',
                'successLowDark' => '#1e3550',
                'successMedium' => '#b3d1e8',
                'successMediumDark' => '#2d4f6e',
                'successHigh' => '#8cb4d5',
                'successHighDark' => '#2a4a6b',
                'successBar' => '#1a73b4',
                'successBarDark' => '#1560a0',
                'warning' => '#fdf0d5',
                'warningDark' => '#3d3010',
                'warningBar' => '#e5a100',
                'warningBarDark' => '#b88a00',
                'danger' => '#fad4c0',
                'dangerDark' => '#4a2a10',
                'dangerBar' => '#d45500',
                'dangerBarDark' => '#b54400',
                'breadcrumbs' => 'var(--bs-gray-200)',
                'breadcrumbsDark' => 'var(--bs-gray-800)',
            ],
            'customCSSFile' => null,
        ];
    }
}
