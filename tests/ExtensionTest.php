<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage\Test;

use Behat\Testwork\ServiceContainer\Configuration\ConfigurationTree;
use DVDoug\Behat\CodeCoverage\Extension;
use DVDoug\Behat\CodeCoverage\Service\ReportService;
use DVDoug\Behat\CodeCoverage\Subscriber\EventSubscriber;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Driver\Granularity;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Driver\XdebugNotAvailableException;
use SebastianBergmann\CodeCoverage\Driver\XdebugNotEnabledException;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\NoCodeCoverageDriverAvailableException;
use SebastianBergmann\CodeCoverage\NoSupportedDriverAvailableException;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\NodeInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

use function class_exists;
use function enum_exists;
use function extension_loaded;
use function in_array;
use function method_exists;
use function sys_get_temp_dir;
use function xdebug_info;

class ExtensionTest extends TestCase
{
    public function testConfigParses(): void
    {
        self::assertSame('code_coverage', (new Extension())->getConfigKey());
        self::assertInstanceOf(NodeInterface::class, $this->extensionConfigTree());
    }

    public function testIncludeUncoveredFilesRequiresBoolean(): void
    {
        $tree = $this->extensionConfigTree();
        $processor = new Processor();

        $config = $processor->process($tree, [
            [
                'filter' => [
                    'includeUncoveredFiles' => false,
                ],
            ],
        ]);
        self::assertFalse($config['filter']['includeUncoveredFiles']);

        $this->expectException(InvalidConfigurationException::class);
        $processor->process($tree, [
            [
                'filter' => [
                    'includeUncoveredFiles' => 'false',
                ],
            ],
        ]);
    }

    public function testXMLIncludeSourceDefaultsToTrueAndRequiresBoolean(): void
    {
        $tree = (new ConfigurationTree())->getConfigTree(
            [
                'code_coverage' => new Extension(),
            ]
        );
        $processor = new Processor();

        $config = $processor->process($tree, [
            [
                'code_coverage' => [
                    'reports' => [
                        'xml' => [
                            'target' => 'coverage-xml',
                        ],
                    ],
                ],
            ],
        ]);
        self::assertTrue($config['code_coverage']['reports']['xml']['includeSource']);

        $config = $processor->process($tree, [
            [
                'code_coverage' => [
                    'reports' => [
                        'xml' => [
                            'target' => 'coverage-xml',
                            'includeSource' => false,
                        ],
                    ],
                ],
            ],
        ]);
        self::assertFalse($config['code_coverage']['reports']['xml']['includeSource']);

        $this->expectException(InvalidConfigurationException::class);
        $processor->process($tree, [
            [
                'code_coverage' => [
                    'reports' => [
                        'xml' => [
                            'target' => 'coverage-xml',
                            'includeSource' => 'false',
                        ],
                    ],
                ],
            ],
        ]);
    }

    public function testCoberturaNameRemainsAccepted(): void
    {
        $config = (new Processor())->process($this->extensionConfigTree(), [
            [
                'reports' => [
                    'cobertura' => [
                        'target' => 'cobertura.xml',
                        'name' => 'SomeName',
                    ],
                ],
            ],
        ]);

        self::assertSame('SomeName', $config['reports']['cobertura']['name']);
    }

    public function testContainerLoads(): void
    {
        $config = (new Processor())->process($this->extensionConfigTree(), [[]]);

        $container = new ContainerBuilder();
        (new Extension())->load($container, $config);

        self::assertTrue($container->hasParameter('behat.code_coverage.config.filter'));
        self::assertTrue($container->hasParameter('behat.code_coverage.config.reports'));
        self::assertTrue($container->hasParameter('behat.code_coverage.config.branchAndPathCoverage'));
        self::assertTrue($container->hasParameter('behat.code_coverage.config.granularity'));
    }

    public function testBranchAndPathCoverageStillAcceptsBooleanValues(): void
    {
        $processor = new Processor();

        $enabled = $processor->process($this->extensionConfigTree(), [
            [
                'branchAndPathCoverage' => true,
            ],
        ]);
        self::assertTrue($enabled['branchAndPathCoverage']);

        $disabled = $processor->process($this->extensionConfigTree(), [
            [
                'branchAndPathCoverage' => false,
            ],
        ]);
        self::assertFalse($disabled['branchAndPathCoverage']);
    }

    public function testGranularityAcceptsSupportedValues(): void
    {
        $processor = new Processor();

        foreach (['line', 'lineAndBranch', 'lineBranchAndPath'] as $granularity) {
            $config = $processor->process($this->extensionConfigTree(), [
                [
                    'granularity' => $granularity,
                ],
            ]);
            self::assertSame($granularity, $config['granularity']);
        }

        $defaults = $processor->process($this->extensionConfigTree(), [[]]);
        self::assertNull($defaults['granularity']);
    }

    public function testGranularityRejectsUnknownValue(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        (new Processor())->process($this->extensionConfigTree(), [
            [
                'granularity' => 'branch',
            ],
        ]);
    }

    public function testContainerBuildsIncludingCoveredFiles(): void
    {
        $this->skipUnlessCoverageDriverIsAvailable();

        $container = $this->coverageContainer();
        $container->setDefinition(Extension::class, new Definition(Extension::class));
        $container->setDefinition(EventSubscriber::class, new Definition(EventSubscriber::class));
        $container->getDefinition(EventSubscriber::class)->setArgument(0, ReportService::class);
        $this->configureCoverageParameters($container, false, true, true);

        $extension = new Extension();
        $extension->process($container);

        $coverage = $container->get(CodeCoverage::class);

        self::assertInstanceOf(CodeCoverage::class, $coverage);
    }

    public function testContainerBuildsExcludingCoveredFiles(): void
    {
        $this->skipUnlessCoverageDriverIsAvailable();

        $container = $this->coverageContainer();
        $container->setDefinition(Extension::class, new Definition(Extension::class));
        $container->setDefinition(EventSubscriber::class, new Definition(EventSubscriber::class));
        $container->getDefinition(EventSubscriber::class)->setArgument(0, ReportService::class);
        $this->configureCoverageParameters($container, true, false, false);

        $extension = new Extension();
        $extension->process($container);

        $coverage = $container->get(CodeCoverage::class);
        self::assertInstanceOf(CodeCoverage::class, $coverage);
    }

    public function testContainerBuildsWithCoverageSkipped(): void
    {
        $input = $this->createStub(InputInterface::class);
        $input->method('hasParameterOption')->willReturnMap([['--no-coverage', true]]);

        $container = $this->coverageContainer($input);
        $container->setDefinition(Extension::class, new Definition(Extension::class));
        $eventSubscriber = new Definition(EventSubscriber::class);
        $eventSubscriber->setArgument(0, ReportService::class);
        $eventSubscriber->setPublic(true);
        $container->setDefinition(EventSubscriber::class, $eventSubscriber);
        $this->configureCoverageParameters($container, false, false, false);

        $extension = new Extension();
        $extension->process($container);

        $container->compile();

        self::assertNull($container->getDefinition(EventSubscriber::class)->getArgument(1));
    }

    #[AllowMockObjectsWithoutExpectations]
    public function testContainerBuildsWithCoverageUnavailable(): void
    {
        $container = $this->coverageContainer();
        $eventSubscriber = new Definition(EventSubscriber::class);
        $eventSubscriber->setArgument(0, ReportService::class);
        $eventSubscriber->setPublic(true);
        $container->setDefinition(EventSubscriber::class, $eventSubscriber);
        $this->configureCoverageParameters($container, false, false, false);

        $extension = $this->createPartialMock(Extension::class, ['initCodeCoverage']);
        if (class_exists(NoSupportedDriverAvailableException::class)) {
            $extension->method('initCodeCoverage')->willThrowException(new NoSupportedDriverAvailableException(Granularity::Line));
        } else {
            $extension->method('initCodeCoverage')->willThrowException(new NoCodeCoverageDriverAvailableException());
        }

        $extension->process($container);

        $container->compile();

        self::assertNull($container->getDefinition(EventSubscriber::class)->getArgument(1));
    }

    public function testInitCodeCoverageHonoursLineGranularity(): void
    {
        $this->skipUnlessCoverageDriverIsAvailable();

        $coverage = $this->initCoverage(false, 'line');
        self::assertSame('line', $this->driverGranularityName($coverage));
    }

    public function testInitCodeCoverageHonoursLineBranchAndPathGranularity(): void
    {
        $this->skipUnlessXdebugCoverageIsAvailable();

        $coverage = $this->initCoverage(false, 'lineBranchAndPath');
        self::assertSame('lineBranchAndPath', $this->driverGranularityName($coverage));
    }

    public function testInitCodeCoverageHonoursLineAndBranchGranularityWhenSupported(): void
    {
        $this->skipUnlessXdebugCoverageIsAvailable();

        $coverage = $this->initCoverage(false, 'lineAndBranch');
        if ($this->supportsLineAndBranchGranularity()) {
            self::assertSame('lineAndBranch', $this->driverGranularityName($coverage));
        } else {
            // php-code-coverage 12.5 and 14.0-14.1 can only collect branch data together with path data
            self::assertSame('lineBranchAndPath', $this->driverGranularityName($coverage));
        }
    }

    public function testBranchAndPathCoverageFalseStillSelectsLineCoverage(): void
    {
        $this->skipUnlessCoverageDriverIsAvailable();

        $coverage = $this->initCoverage(false, null);
        self::assertSame('line', $this->driverGranularityName($coverage));
    }

    public function testBranchAndPathCoverageTrueStillSelectsPathCoverageWhenAvailable(): void
    {
        $this->skipUnlessXdebugCoverageIsAvailable();

        $coverage = $this->initCoverage(true, null);
        self::assertSame('lineBranchAndPath', $this->driverGranularityName($coverage));
    }

    public function testGranularityTakesPrecedenceOverBranchAndPathCoverage(): void
    {
        $this->skipUnlessCoverageDriverIsAvailable();

        $coverage = $this->initCoverage(true, 'line');
        self::assertSame('line', $this->driverGranularityName($coverage));
    }

    private function extensionConfigTree(): NodeInterface
    {
        $extension = new Extension();
        $treeBuilder = new TreeBuilder($extension->getConfigKey());
        /** @var ArrayNodeDefinition $rootNode */
        $rootNode = $treeBuilder->getRootNode();
        $extension->configure($rootNode);

        return $treeBuilder->buildTree();
    }

    private function coverageContainer(?InputInterface $input = null, ?OutputInterface $output = null): ContainerBuilder
    {
        $container = new ContainerBuilder();

        $container->set('cli.input', $input ?? $this->createStub(InputInterface::class));
        $container->set('cli.output', $output ?? $this->createStub(OutputInterface::class));
        $container->setDefinition(Filter::class, new Definition(Filter::class));
        $container->setDefinition(CodeCoverage::class, new Definition(CodeCoverage::class));

        return $container;
    }

    private function configureCoverageParameters(ContainerBuilder $container, bool $branchAndPathCoverage, bool $includeUncoveredFiles, bool $processUncoveredFiles, ?string $granularity = null): void
    {
        $container->setParameter('behat.code_coverage.config.branchAndPathCoverage', $branchAndPathCoverage);
        $container->setParameter('behat.code_coverage.config.granularity', $granularity);
        $container->setParameter('behat.code_coverage.config.cache', sys_get_temp_dir());
        $container->setParameter(
            'behat.code_coverage.config.filter',
            [
                'include' => [
                    'directories' => [
                        '/tmp/foo' => ['suffix' => '.php', 'prefix' => ''],
                    ],
                    'files' => [
                        '/tmp/foo',
                    ],
                ],
                'exclude' => [
                    'directories' => [
                        '/tmp/foo' => ['suffix' => '.php', 'prefix' => ''],
                    ],
                    'files' => [
                        '/tmp/foo',
                    ],
                ],
                'includeUncoveredFiles' => $includeUncoveredFiles,
                'processUncoveredFiles' => $processUncoveredFiles,
            ]
        );
    }

    private function skipUnlessCoverageDriverIsAvailable(): void
    {
        try {
            $this->selectLineCoverageDriver();
        } catch (NoSupportedDriverAvailableException|NoCodeCoverageDriverAvailableException|XdebugNotEnabledException|XdebugNotAvailableException $e) {
            $this->markTestSkipped('Requires code coverage enabled');
        }
    }

    private function skipUnlessXdebugCoverageIsAvailable(): void
    {
        $this->skipUnlessCoverageDriverIsAvailable();
        if (!extension_loaded('xdebug') || !in_array('coverage', xdebug_info('mode'), true)) {
            $this->markTestSkipped('Requires Xdebug coverage');
        }
    }

    private function selectLineCoverageDriver(): void
    {
        $selector = new Selector();
        if (method_exists($selector, 'select') && enum_exists(Granularity::class)) {
            $selector->select(new Filter(), Granularity::Line);

            return;
        }

        $selector->forLineCoverage(new Filter());
    }

    private function initCoverage(?bool $branchAndPathCoverage, ?string $granularity): CodeCoverage
    {
        $output = $this->createStub(OutputInterface::class);

        return (new Extension())->initCodeCoverage(
            new Filter(),
            [
                'include' => [
                    'directories' => [],
                    'files' => [],
                ],
                'exclude' => [
                    'directories' => [],
                    'files' => [],
                ],
                'includeUncoveredFiles' => false,
            ],
            $branchAndPathCoverage,
            sys_get_temp_dir(),
            $output,
            $granularity
        );
    }

    private function driverGranularityName(CodeCoverage $coverage): string
    {
        $driver = (new ReflectionProperty(CodeCoverage::class, 'driver'))->getValue($coverage);
        self::assertInstanceOf(Driver::class, $driver);

        if (method_exists($driver, 'granularity')) {
            return match ($driver->granularity()) {
                Granularity::Line => 'line',
                Granularity::LineAndBranch => 'lineAndBranch',
                Granularity::LineBranchAndPath => 'lineBranchAndPath',
            };
        }

        return $driver->collectsBranchAndPathCoverage() ? 'lineBranchAndPath' : 'line';
    }

    private function supportsLineAndBranchGranularity(): bool
    {
        return method_exists(Selector::class, 'select') && enum_exists(Granularity::class);
    }
}
