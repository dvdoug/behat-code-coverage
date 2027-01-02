<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage\Test;

use Composer\XdebugHandler\XdebugHandler;
use DVDoug\Behat\CodeCoverage\Extension;
use DVDoug\Behat\CodeCoverage\Service\ReportService;
use DVDoug\Behat\CodeCoverage\Subscriber\EventSubscriber;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use SebastianBergmann\CodeCoverage\CodeCoverage;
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

use function sys_get_temp_dir;
use function class_exists;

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
        $tree = $this->extensionConfigTree();
        $processor = new Processor();

        $config = $processor->process($tree, [
            [
                'reports' => [
                    'xml' => [
                        'target' => 'coverage-xml',
                    ],
                ],
            ],
        ]);
        self::assertTrue($config['reports']['xml']['includeSource']);

        $config = $processor->process($tree, [
            [
                'reports' => [
                    'xml' => [
                        'target' => 'coverage-xml',
                        'includeSource' => false,
                    ],
                ],
            ],
        ]);
        self::assertFalse($config['reports']['xml']['includeSource']);

        $this->expectException(InvalidConfigurationException::class);
        $processor->process($tree, [
            [
                'reports' => [
                    'xml' => [
                        'target' => 'coverage-xml',
                        'includeSource' => 'false',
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
        $messages = [];
        $output = $this->createStub(OutputInterface::class);
        $output->method('writeln')->willReturnCallback(static function ($message) use (&$messages): void {
            $messages[] = $message;
        });

        $container = $this->coverageContainer(null, $output);
        $eventSubscriber = new Definition(EventSubscriber::class);
        $eventSubscriber->setArgument(0, ReportService::class);
        $eventSubscriber->setPublic(true);
        $container->setDefinition(EventSubscriber::class, $eventSubscriber);
        $this->configureCoverageParameters($container, false, false, false);

        $extension = $this->createPartialMock(Extension::class, ['initCodeCoverage']);
        if (class_exists(NoSupportedDriverAvailableException::class)) {
            $driverException = new NoSupportedDriverAvailableException(Granularity::Line);
        } else {
            $driverException = new NoCodeCoverageDriverAvailableException();
        }
        $extension->method('initCodeCoverage')->willThrowException($driverException);

        $extension->process($container);

        $container->compile();

        self::assertNull($container->getDefinition(EventSubscriber::class)->getArgument(1));
        self::assertSame(['<comment>' . $driverException->getMessage() . '</comment>'], $messages);
    }

    #[AllowMockObjectsWithoutExpectations]
    public function testContainerWarnsToReRunWithXdebugWhenBehatRestarted(): void
    {
        $messages = [];
        $output = $this->createStub(OutputInterface::class);
        $output->method('writeln')->willReturnCallback(static function ($message) use (&$messages): void {
            $messages[] = $message;
        });

        $container = $this->coverageContainer(null, $output);
        $eventSubscriber = new Definition(EventSubscriber::class);
        $eventSubscriber->setArgument(0, ReportService::class);
        $eventSubscriber->setPublic(true);
        $container->setDefinition(EventSubscriber::class, $eventSubscriber);
        $this->configureCoverageParameters($container, false, false, false);

        $extension = $this->createPartialMock(Extension::class, ['initCodeCoverage']);
        if (class_exists(NoSupportedDriverAvailableException::class)) {
            $driverException = new NoSupportedDriverAvailableException(Granularity::Line);
        } else {
            $driverException = new NoCodeCoverageDriverAvailableException();
        }
        $extension->method('initCodeCoverage')->willThrowException($driverException);

        $skipped = new ReflectionProperty(XdebugHandler::class, 'skipped');
        $previous = $skipped->getValue();
        $skipped->setValue(null, '3.2.0');

        try {
            $extension->process($container);
        } finally {
            $skipped->setValue(null, $previous);
        }

        $container->compile();

        self::assertNull($container->getDefinition(EventSubscriber::class)->getArgument(1));
        self::assertSame(['<comment>' . $driverException->getMessage() . '; re-run Behat with --xdebug</comment>'], $messages);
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
