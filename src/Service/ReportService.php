<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage\Service;

use Composer\InstalledVersions;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Report\Clover;
use SebastianBergmann\CodeCoverage\Report\Cobertura;
use SebastianBergmann\CodeCoverage\Report\Crap4j;
use SebastianBergmann\CodeCoverage\Report\Facade;
use SebastianBergmann\CodeCoverage\Report\Html\Colors;
use SebastianBergmann\CodeCoverage\Report\Html\CustomCssFile;
use SebastianBergmann\CodeCoverage\Report\Html\Facade as HtmlFacade;
use SebastianBergmann\CodeCoverage\Report\Html\Views;
use SebastianBergmann\CodeCoverage\Report\OpenClover;
use SebastianBergmann\CodeCoverage\Report\PHP;
use SebastianBergmann\CodeCoverage\Report\Text;
use SebastianBergmann\CodeCoverage\Report\Thresholds;
use SebastianBergmann\CodeCoverage\Report\Xml\Facade as XmlFacade;
use SebastianBergmann\CodeCoverage\Serialization\Serializer;
use RuntimeException;

use function dirname;
use function enum_exists;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function sprintf;
use function str_contains;

class ReportService
{
    private array $config;

    public function __construct(array $reportConfig)
    {
        $this->config = $reportConfig;
    }

    public function generateReport(CodeCoverage $coverage): void
    {
        if (InstalledVersions::satisfies(new \Composer\Semver\VersionParser(), 'phpunit/php-code-coverage', '<14')) {
            $this->generateReportPreV14($coverage);

            return;
        }

        $facade = Facade::fromObject($coverage);

        foreach ($this->config as $format => $config) {
            switch ($format) {
                case 'php':
                case 'serialized':
                    $report = new Serializer();
                    $report->serialize($config['target'], $coverage, $config['includeGitInformation']);
                    break;
                case 'openclover':
                    $facade->renderOpenClover($config['target'], $config['name']);
                    break;
                case 'clover':
                    $facade->renderClover($config['target'], $config['name']);
                    break;
                case 'crap4j':
                    $facade->renderCrap4j($config['target'], $config['threshold'], $config['name']);
                    break;
                case 'html':
                    $thresholds = Thresholds::from(
                        $config['lowUpperBound'],
                        $config['highLowerBound'],
                    );
                    $colors = Colors::from(
                        $config['colors']['successLow'],
                        $config['colors']['successLowDark'],
                        $config['colors']['successMedium'],
                        $config['colors']['successMediumDark'],
                        $config['colors']['successHigh'],
                        $config['colors']['successHighDark'],
                        $config['colors']['successBar'],
                        $config['colors']['successBarDark'],
                        $config['colors']['warning'],
                        $config['colors']['warningDark'],
                        $config['colors']['warningBar'],
                        $config['colors']['warningBarDark'],
                        $config['colors']['danger'],
                        $config['colors']['dangerDark'],
                        $config['colors']['dangerBar'],
                        $config['colors']['dangerBarDark'],
                        $config['colors']['breadcrumbs'],
                        $config['colors']['breadcrumbsDark'],
                    );
                    if ($config['customCSSFile']) {
                        $customCss = CustomCssFile::from($config['customCSSFile']);
                    } else {
                        $customCss = CustomCssFile::default();
                    }
                    $generator = sprintf(
                        ' and <a href="https://behat.cc">Behat Code Coverage %s</a>',
                        InstalledVersions::getPrettyVersion('dvdoug/behat-code-coverage')
                    );
                    // Views was added in php-code-coverage 14.3. Passing it on 14.0-14.2 is an ArgumentCountError.
                    if (enum_exists(Views::class)) {
                        $facade->renderHtml(
                            $config['target'],
                            $generator,
                            $colors,
                            $thresholds,
                            $customCss,
                            $this->htmlViews($config)
                        );
                    } else {
                        $facade->renderHtml(
                            $config['target'],
                            $generator,
                            $colors,
                            $thresholds,
                            $customCss
                        );
                    }
                    break;
                case 'text':
                    $thresholds = Thresholds::from(
                        $config['lowUpperBound'],
                        $config['highLowerBound'],
                    );
                    echo $facade->renderText($config['target'], $thresholds, $config['showUncoveredFiles'], $config['showOnlySummary'], $config['showColors']);
                    break;
                case 'xml':
                    $facade->renderXml($config['target'], $config['includeSource']);
                    break;
                case 'cobertura':
                    $facade->renderCobertura($config['target']);
                    break;
            }
        }
    }

    private function htmlViews(array $config): Views
    {
        $fileView = $config['fileView'] ?? true;
        $classView = $config['classView'] ?? true;

        if ($fileView && $classView) {
            return Views::FileViewAndClassView;
        }

        if ($classView) {
            return Views::OnlyClassView;
        }

        return Views::OnlyFileView;
    }

    private function generateReportPreV14(CodeCoverage $coverage): void
    {
        foreach ($this->config as $format => $config) {
            switch ($format) {
                case 'php':
                case 'serialized':
                    $report = new PHP();
                    $report->process($coverage, $config['target']);
                    break;
                case 'openclover':
                    $report = new OpenClover();
                    $report->process($coverage, $config['target'], $config['name']);
                    break;
                case 'clover':
                    $report = new Clover();
                    $report->process($coverage, $config['target'], $config['name']);
                    break;
                case 'crap4j':
                    $report = new Crap4j($config['threshold']);
                    $report->process($coverage, $config['target'], $config['name']);
                    break;
                case 'html':
                    $thresholds = Thresholds::from(
                        $config['lowUpperBound'],
                        $config['highLowerBound'],
                    );
                    $colors = Colors::from(
                        $config['colors']['successLow'],
                        $config['colors']['successMedium'],
                        $config['colors']['successHigh'],
                        $config['colors']['warning'],
                        $config['colors']['danger'],
                    );
                    if ($config['customCSSFile']) {
                        $customCss = CustomCssFile::from($config['customCSSFile']);
                    } else {
                        $customCss = CustomCssFile::default();
                    }
                    $report = new HtmlFacade(
                        sprintf(
                            ' and <a href="https://behat.cc">Behat Code Coverage %s</a>',
                            InstalledVersions::getPrettyVersion('dvdoug/behat-code-coverage')
                        ),
                        $colors,
                        $thresholds,
                        $customCss
                    );
                    $report->process($coverage, $config['target']);
                    break;
                case 'text':
                    $thresholds = Thresholds::from(
                        $config['lowUpperBound'],
                        $config['highLowerBound'],
                    );
                    $report = new Text(
                        $thresholds,
                        $config['showUncoveredFiles'],
                        $config['showOnlySummary']
                    );
                    $buffer = $report->process($coverage, $config['showColors']);
                    if ($config['target'] !== null) {
                        $this->writeTextReport($config['target'], $buffer);
                    }
                    echo $buffer;
                    break;
                case 'xml':
                    $report = new XmlFacade('', $config['includeSource']);
                    $report->process($coverage, $config['target']);
                    break;
                case 'cobertura':
                    $report = new Cobertura();
                    $report->process($coverage, $config['target']);
                    break;
            }
        }
    }

    private function writeTextReport(string $target, string $buffer): void
    {
        if (!str_contains($target, '://')) {
            $directory = dirname($target);
            if (!is_dir($directory) && !mkdir($directory, 0o777, true) && !is_dir($directory)) {
                throw new RuntimeException(sprintf('Directory "%s" could not be created', $directory));
            }
        }

        if (file_put_contents($target, $buffer) === false) {
            throw new RuntimeException(sprintf('Could not write text report to "%s"', $target));
        }
    }
}
