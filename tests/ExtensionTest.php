<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage\Test;

use Behat\Testwork\ServiceContainer\Configuration\ConfigurationTree;
use Behat\Testwork\ServiceContainer\ContainerLoader;
use Behat\Testwork\ServiceContainer\ExtensionManager;
use DVDoug\Behat\CodeCoverage\Controller\Cli\CodeCoverageController;
use DVDoug\Behat\CodeCoverage\Extension;
use DVDoug\Behat\CodeCoverage\Service\ReportService;
use DVDoug\Behat\CodeCoverage\Subscriber\EventSubscriber;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Granularity;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Driver\XdebugNotAvailableException;
use SebastianBergmann\CodeCoverage\Driver\XdebugNotEnabledException;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\NoCodeCoverageDriverAvailableException;
use SebastianBergmann\CodeCoverage\NoSupportedDriverAvailableException;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\NodeInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

use function dirname;
use function sys_get_temp_dir;
use function class_exists;
use function realpath;
use function uniqid;

class ExtensionTest extends TestCase
{
    public function testConfigParses(): void
    {
        $tree = new ConfigurationTree();
        $config = $tree->getConfigTree(
            [
                'code_coverage' => new Extension(),
            ]
        );

        self::assertInstanceOf(NodeInterface::class, $config);
    }

    public function testIncludeUncoveredFilesRequiresBoolean(): void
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
                    'filter' => [
                        'includeUncoveredFiles' => false,
                    ],
                ],
            ],
        ]);
        self::assertFalse($config['code_coverage']['filter']['includeUncoveredFiles']);

        $this->expectException(InvalidConfigurationException::class);
        $processor->process($tree, [
            [
                'code_coverage' => [
                    'filter' => [
                        'includeUncoveredFiles' => 'false',
                    ],
                ],
            ],
        ]);
    }

    public function testCacheCanBeDisabled(): void
    {
        $tree = (new ConfigurationTree())->getConfigTree(
            [
                'code_coverage' => new Extension(),
            ]
        );
        $processor = new Processor();

        $disabled = $processor->process($tree, [
            [
                'code_coverage' => [
                    'cache' => false,
                ],
            ],
        ]);
        self::assertFalse($disabled['code_coverage']['cache']);

        $directory = $processor->process($tree, [
            [
                'code_coverage' => [
                    'cache' => '/tmp/custom-cache',
                ],
            ],
        ]);
        self::assertSame('/tmp/custom-cache', $directory['code_coverage']['cache']);

        $this->expectException(InvalidConfigurationException::class);
        $processor->process($tree, [
            [
                'code_coverage' => [
                    'cache' => '',
                ],
            ],
        ]);
    }

    public function testCoberturaNameRemainsAccepted(): void
    {
        $tree = (new ConfigurationTree())->getConfigTree(
            [
                'code_coverage' => new Extension(),
            ]
        );

        $config = (new Processor())->process($tree, [
            [
                'code_coverage' => [
                    'reports' => [
                        'cobertura' => [
                            'target' => 'cobertura.xml',
                            'name' => 'SomeName',
                        ],
                    ],
                ],
            ],
        ]);

        self::assertSame('SomeName', $config['code_coverage']['reports']['cobertura']['name']);
    }

    public function testContainerLoads(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('paths.base', dirname(__DIR__));
        $container->setParameter('extensions', [Extension::class]);

        $loader = new ContainerLoader(new ExtensionManager([]));
        $loader->load(
            $container,
            [
                [
                    'extensions' => [
                        Extension::class => [],
                    ],
                ],
            ]
        );

        self::assertTrue($container->hasParameter('behat.code_coverage.config.filter'));
        self::assertTrue($container->hasParameter('behat.code_coverage.config.reports'));
        self::assertTrue($container->hasParameter('behat.code_coverage.config.branchAndPathCoverage'));
    }

    public function testContainerBuildsIncludingCoveredFiles(): void
    {
        try {
            $selector = new Selector();
            $selector->forLineCoverage(new Filter());
        } catch (NoSupportedDriverAvailableException|NoCodeCoverageDriverAvailableException|XdebugNotEnabledException|XdebugNotAvailableException $e) {
            $this->markTestSkipped('Requires code coverage enabled');
        }

        $container = $this->coverageContainer();
        $container->setDefinition(Extension::class, new Definition(Extension::class));
        $container->setDefinition(EventSubscriber::class, new Definition(EventSubscriber::class));
        $container->getDefinition(EventSubscriber::class)->setArgument(0, ReportService::class);
        $this->configureCoverageParameters($container, false, true, true);

        $extension = new Extension();
        $extension->process($container);

        $coverage = $container->get(CodeCoverage::class);

        self::assertInstanceOf(CodeCoverage::class, $coverage);
        self::assertTrue($coverage->cachesStaticAnalysis());
    }

    public function testContainerBuildsWithCacheDisabled(): void
    {
        try {
            $selector = new Selector();
            $selector->forLineCoverage(new Filter());
        } catch (NoSupportedDriverAvailableException|NoCodeCoverageDriverAvailableException|XdebugNotEnabledException|XdebugNotAvailableException $e) {
            $this->markTestSkipped('Requires code coverage enabled');
        }

        $container = $this->coverageContainer();
        $container->setDefinition(EventSubscriber::class, new Definition(EventSubscriber::class));
        $container->getDefinition(EventSubscriber::class)->setArgument(0, ReportService::class);
        $this->configureCoverageParameters($container, false, true, true);
        $container->setParameter('behat.code_coverage.config.cache', false);

        $extension = new Extension();
        $extension->process($container);

        $coverage = $container->get(CodeCoverage::class);

        self::assertInstanceOf(CodeCoverage::class, $coverage);
        self::assertFalse($coverage->cachesStaticAnalysis());
    }

    public function testWarmStaticAnalysisCachePopulatesCache(): void
    {
        try {
            $selector = new Selector();
            $selector->forLineCoverage(new Filter());
        } catch (NoSupportedDriverAvailableException|NoCodeCoverageDriverAvailableException|XdebugNotEnabledException|XdebugNotAvailableException $e) {
            $this->markTestSkipped('Requires code coverage enabled');
        }

        $cacheDir = sys_get_temp_dir() . '/behat-code-coverage-extension-warm-' . uniqid();
        $filterConfig = [
            'include' => [
                'directories' => [],
                'files' => [
                    realpath(dirname(__DIR__) . '/src/Extension.php'),
                ],
            ],
            'exclude' => [
                'directories' => [],
                'files' => [],
            ],
            'includeUncoveredFiles' => true,
            'processUncoveredFiles' => false,
        ];

        $extension = new Extension();
        $coverage = $extension->initCodeCoverage(new Filter(), $filterConfig, false, $cacheDir, $this->createStub(OutputInterface::class));

        $first = $extension->warmStaticAnalysisCache($coverage);
        $second = $extension->warmStaticAnalysisCache($coverage);

        self::assertSame(0, $first['cacheHits']);
        self::assertGreaterThan(0, $first['cacheMisses']);
        self::assertGreaterThan(0, $second['cacheHits']);
        self::assertSame(0, $second['cacheMisses']);
    }

    public function testContainerBuildsExcludingCoveredFiles(): void
    {
        try {
            $selector = new Selector();
            $selector->forLineCoverage(new Filter());
        } catch (NoSupportedDriverAvailableException|NoCodeCoverageDriverAvailableException|XdebugNotEnabledException|XdebugNotAvailableException $e) {
            $this->markTestSkipped('Requires code coverage enabled');
        }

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

    private function coverageContainer(?InputInterface $input = null, ?OutputInterface $output = null): ContainerBuilder
    {
        $container = new ContainerBuilder();

        $container->set('cli.input', $input ?? $this->createStub(InputInterface::class));
        $container->set('cli.output', $output ?? $this->createStub(OutputInterface::class));
        $container->setDefinition(Filter::class, new Definition(Filter::class));
        $container->setDefinition(CodeCoverage::class, new Definition(CodeCoverage::class));
        $container->setDefinition(Extension::class, new Definition(Extension::class));
        $controller = new Definition(CodeCoverageController::class);
        $controller->setArgument('$extension', new Reference(Extension::class));
        $container->setDefinition(CodeCoverageController::class, $controller);

        return $container;
    }

    private function configureCoverageParameters(ContainerBuilder $container, bool $branchAndPathCoverage, bool $includeUncoveredFiles, bool $processUncoveredFiles): void
    {
        $container->setParameter('behat.code_coverage.config.branchAndPathCoverage', $branchAndPathCoverage);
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
}
