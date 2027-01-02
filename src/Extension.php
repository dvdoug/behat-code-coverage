<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage;

use Behat\Testwork\Cli\Controller;
use Behat\Testwork\Cli\ServiceContainer\CliExtension;
use Behat\Testwork\EventDispatcher\ServiceContainer\EventDispatcherExtension;
use Behat\Testwork\ServiceContainer\Extension as ExtensionInterface;
use Behat\Testwork\ServiceContainer\ExtensionManager;
use DVDoug\Behat\CodeCoverage\Controller\Cli\CodeCoverageController;
use DVDoug\Behat\CodeCoverage\Subscriber\EventSubscriber;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Driver\XdebugNotAvailableException;
use SebastianBergmann\CodeCoverage\Driver\XdebugNotEnabledException;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\NoCodeCoverageDriverAvailableException;
use SebastianBergmann\CodeCoverage\NoCodeCoverageDriverWithPathCoverageSupportAvailableException;
use SebastianBergmann\CodeCoverage\NoSupportedDriverAvailableException;
use SebastianBergmann\CodeCoverage\StaticAnalysis\CacheWarmer;
use SebastianBergmann\FileIterator\Facade as FileIteratorFacade;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;

use function is_string;
use function method_exists;
use function sprintf;
use function sys_get_temp_dir;
use function realpath;

class Extension implements ExtensionInterface
{
    public function initialize(ExtensionManager $extensionManager): void
    {
    }

    public function load(ContainerBuilder $container, array $config): void
    {
        $container->registerForAutoconfiguration(Controller::class)->addTag(CliExtension::CONTROLLER_TAG);
        $container->registerForAutoconfiguration(EventSubscriber::class)->addTag(EventDispatcherExtension::SUBSCRIBER_TAG);

        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../config'));
        $loader->load('services.php');

        $container->getDefinition(CodeCoverageController::class)
            ->clearTag(CliExtension::CONTROLLER_TAG)
            ->addTag(CliExtension::CONTROLLER_TAG, ['priority' => 50]);

        $container->setParameter('behat.code_coverage.config.filter', $config['filter']);
        $container->setParameter('behat.code_coverage.config.branchAndPathCoverage', $config['branchAndPathCoverage']);
        $container->setParameter('behat.code_coverage.config.reports', $config['reports'] ?? []);
        $container->setParameter('behat.code_coverage.config.cache', $config['cache']);
    }

    public function configure(ArrayNodeDefinition $builder): void
    {
        $builder
            ->children()
                ->variableNode('cache')
                    ->defaultValue(sys_get_temp_dir() . '/behat-code-coverage-cache')
                    ->validate()
                        ->ifTrue(static fn ($value): bool => $value !== false && $value !== null && (!is_string($value) || $value === ''))
                        ->thenInvalid('The cache option must be a non-empty directory path, false, or null.')
                    ->end()
                ->end()
                ->booleanNode('branchAndPathCoverage')
                  ->defaultNull() // use null to mean auto
                ->end()
                ->arrayNode('filter')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('includeUncoveredFiles')
                            ->defaultTrue()
                        ->end()
                        ->scalarNode('processUncoveredFiles')
                            ->defaultFalse()
                            ->setDeprecated('dvdoug/behat-code-coverage', '5.3', 'the processUncoveredFiles setting is deprecated, it has been removed from php-code-coverage v10')
                        ->end()
                        ->arrayNode('include')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->arrayNode('directories')
                                   ->useAttributeAsKey('name')
                                   ->normalizeKeys(false)
                                   ->prototype('array')
                                       ->children()
                                           ->scalarNode('prefix')->defaultValue('')->end()
                                           ->scalarNode('suffix')->defaultValue('.php')->end()
                                       ->end()
                                   ->end()
                                ->end()
                                ->arrayNode('files')
                                   ->prototype('scalar')->end()
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('exclude')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->arrayNode('directories')
                                   ->useAttributeAsKey('name')
                                   ->normalizeKeys(false)
                                   ->prototype('array')
                                       ->children()
                                           ->scalarNode('prefix')->defaultValue('')->end()
                                           ->scalarNode('suffix')->defaultValue('.php')->end()
                                       ->end()
                                   ->end()
                                ->end()
                                ->arrayNode('files')
                                   ->prototype('scalar')->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('reports')
                    ->children()
                        ->arrayNode('cobertura')
                            ->children()
                                ->scalarNode('name')->defaultNull()->end() // php-code-coverage Cobertura reports have no project name; kept so existing configs still parse
                                ->scalarNode('target')->isRequired()->cannotBeEmpty()->end()
                            ->end()
                        ->end()
                        ->arrayNode('clover')
                            ->children()
                                ->scalarNode('name')->defaultNull()->end()
                                ->scalarNode('target')->isRequired()->cannotBeEmpty()->end()
                            ->end()
                        ->end()
                        ->arrayNode('crap4j')
                            ->children()
                                ->scalarNode('name')->defaultNull()->end()
                                ->scalarNode('target')->isRequired()->cannotBeEmpty()->end()
                                ->scalarNode('threshold')->defaultValue(30)->end()
                            ->end()
                        ->end()
                        ->arrayNode('html')
                            ->children()
                                ->scalarNode('target')->isRequired()->cannotBeEmpty()->end()
                                ->scalarNode('lowUpperBound')->defaultValue(50)->end()
                                ->scalarNode('highLowerBound')->defaultValue(90)->end()
                                ->arrayNode('colors')
                                    ->addDefaultsIfNotSet()
                                    ->children()
                                        ->scalarNode('successLow')->defaultValue('#d6e6f2')->end()
                                        ->scalarNode('successLowDark')->defaultValue('#1e3550')->end()
                                        ->scalarNode('successMedium')->defaultValue('#b3d1e8')->end()
                                        ->scalarNode('successMediumDark')->defaultValue('#2d4f6e')->end()
                                        ->scalarNode('successHigh')->defaultValue('#8cb4d5')->end()
                                        ->scalarNode('successHighDark')->defaultValue('#2a4a6b')->end()
                                        ->scalarNode('successBar')->defaultValue('#1a73b4')->end()
                                        ->scalarNode('successBarDark')->defaultValue('#1560a0')->end()
                                        ->scalarNode('warning')->defaultValue('#fdf0d5')->end()
                                        ->scalarNode('warningDark')->defaultValue('#3d3010')->end()
                                        ->scalarNode('warningBar')->defaultValue('#e5a100')->end()
                                        ->scalarNode('warningBarDark')->defaultValue('#b88a00')->end()
                                        ->scalarNode('danger')->defaultValue('#fad4c0')->end()
                                        ->scalarNode('dangerDark')->defaultValue('#4a2a10')->end()
                                        ->scalarNode('dangerBar')->defaultValue('#d45500')->end()
                                        ->scalarNode('dangerBarDark')->defaultValue('#b54400')->end()
                                        ->scalarNode('breadcrumbs')->defaultValue('var(--bs-gray-200)')->end()
                                        ->scalarNode('breadcrumbsDark')->defaultValue('var(--bs-gray-800)')->end()
                                    ->end()
                                ->end()
                                ->scalarNode('customCSSFile')->defaultNull()->end()
                            ->end()
                        ->end()
                        ->arrayNode('openclover')
                            ->children()
                                ->scalarNode('name')->defaultNull()->end()
                                ->scalarNode('target')->isRequired()->cannotBeEmpty()->end()
                            ->end()
                        ->end()
                        ->arrayNode('php')
                            ->setDeprecated('dvdoug/behat-code-coverage', '5.4.2', 'the `php` key is deprecated, it has been removed from php-code-coverage v14. Use `serialized` instead')
                            ->children()
                                ->scalarNode('target')->isRequired()->cannotBeEmpty()->end()
                                ->scalarNode('includeGitInformation')->defaultFalse()->end()
                            ->end()
                        ->end()
                        ->arrayNode('serialized')
                            ->children()
                                ->scalarNode('target')->isRequired()->cannotBeEmpty()->end()
                                ->scalarNode('includeGitInformation')->defaultFalse()->end()
                            ->end()
                        ->end()
                        ->arrayNode('text')
                            ->children()
                                ->booleanNode('showColors')->defaultValue(false)->end()
                                ->scalarNode('lowUpperBound')->defaultValue(50)->end()
                                ->scalarNode('highLowerBound')->defaultValue(90)->end()
                                ->booleanNode('showOnlySummary')->defaultValue(false)->end()
                                ->booleanNode('showUncoveredFiles')->defaultValue(false)->end()
                                ->scalarNode('target')->defaultNull()->end()
                            ->end()
                        ->end()
                        ->arrayNode('xml')
                            ->children()
                                ->scalarNode('target')->isRequired()->cannotBeEmpty()->end()
                                ->booleanNode('includeSource')->defaultTrue()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end()
        ->end();
    }

    public function getConfigKey(): string
    {
        return 'code_coverage';
    }

    public function process(ContainerBuilder $container): void
    {
        /** @var InputInterface $input */
        $input = $container->get(CliExtension::INPUT_ID);

        /** @var OutputInterface $output */
        $output = $container->get(CliExtension::OUTPUT_ID);

        if ($output instanceof ConsoleOutputInterface) {
            $output = $output->getErrorOutput();
        }

        $filterConfig = $container->getParameter('behat.code_coverage.config.filter');
        $branchPathConfig = $container->getParameter('behat.code_coverage.config.branchAndPathCoverage');
        $cacheDir = $this->cacheDirectoryFromConfig($container->getParameter('behat.code_coverage.config.cache'));

        $canCollectCodeCoverage = !$input->hasParameterOption('--no-coverage');
        if ($canCollectCodeCoverage) {
            try {
                $this->initCodeCoverage(new Filter(), $filterConfig, $branchPathConfig, $cacheDir, $output);

                $codeCoverageDefinition = $container->getDefinition(CodeCoverage::class);
                $filterDefinition = $container->getDefinition(Filter::class);
                $codeCoverageDefinition->setFactory([new Reference(self::class), 'initCodeCoverage']);
                $codeCoverageDefinition->setArguments([$filterDefinition, $filterConfig, $branchPathConfig, $cacheDir, $output]);
            } catch (NoSupportedDriverAvailableException|NoCodeCoverageDriverAvailableException|XdebugNotEnabledException|XdebugNotAvailableException $e) {
                $output->writeln("<comment>{$e->getMessage()}</comment>");
                $canCollectCodeCoverage = false;
            }
        }

        if (!$canCollectCodeCoverage) {
            $container->getDefinition(EventSubscriber::class)->setArgument('$coverage', null);
            $container->getDefinition(CodeCoverageController::class)->addMethodCall('setCoverage', [null]);
        } else {
            $container->getDefinition(CodeCoverageController::class)->addMethodCall('setCoverage', [new Reference(CodeCoverage::class)]);
        }
    }

    public function initCodeCoverage(Filter $filter, array $filterConfig, ?bool $branchPathConfig, ?string $cacheDir, OutputInterface $output): CodeCoverage
    {
        $files = [];

        foreach ($filterConfig['include']['directories'] as $directoryToInclude => $details) {
            foreach ((new FileIteratorFacade())->getFilesAsArray($directoryToInclude, $details['suffix'], $details['prefix']) as $fileToInclude) {
                $files[realpath($fileToInclude)] = realpath($fileToInclude);
            }
        }

        foreach ($filterConfig['include']['files'] as $fileToInclude) {
            $files[$fileToInclude] = $fileToInclude;
        }

        foreach ($filterConfig['exclude']['directories'] as $directoryToExclude => $details) {
            foreach ((new FileIteratorFacade())->getFilesAsArray($directoryToExclude, $details['suffix'], $details['prefix']) as $fileToExclude) {
                unset($files[$fileToExclude]);
            }
        }

        foreach ($filterConfig['exclude']['files'] as $fileToExclude) {
            unset($files[realpath($fileToExclude)]);
        }

        foreach ($files as $file) {
            $filter->includeFile($file);
        }

        $selector = new Selector();
        $driver = $selector->forLineCoverage($filter);
        if ($branchPathConfig !== false) {
            try {
                $driver = $selector->forLineAndPathCoverage($filter);
            } catch (NoSupportedDriverAvailableException|NoCodeCoverageDriverWithPathCoverageSupportAvailableException|XdebugNotAvailableException|XdebugNotEnabledException $e) {
                // fallback driver is already set
                if ($branchPathConfig === true) { // only warn if explicitly enabled
                    $output->writeln(sprintf('<info>%s does not support collecting branch and path data</info>', $driver->nameAndVersion()));
                }
            }
        }

        $codeCoverage = new CodeCoverage($driver, $filter);
        if ($cacheDir !== null) {
            $codeCoverage->cacheStaticAnalysis($cacheDir);
        } else {
            $codeCoverage->doNotCacheStaticAnalysis();
        }

        if ($filterConfig['includeUncoveredFiles']) {
            $codeCoverage->includeUncoveredFiles();
        } else {
            $codeCoverage->excludeUncoveredFiles();
        }

        return $codeCoverage;
    }

    /**
     * @return array{cacheHits: int, cacheMisses: int}
     */
    public function warmStaticAnalysisCache(CodeCoverage $codeCoverage): array
    {
        // CodeCoverage::warmCache() was added in php-code-coverage 14.6 and selects the
        // same executable-lines classifier as the coverage run, including the optional
        // bytecode classifier. Earlier supported versions only provide CacheWarmer.
        if (method_exists($codeCoverage, 'warmCache')) {
            return $codeCoverage->warmCache();
        }

        return (new CacheWarmer())->warmCache(
            $codeCoverage->cacheDirectory(),
            true,
            false,
            $codeCoverage->filter(),
        );
    }

    private function cacheDirectoryFromConfig(mixed $cache): ?string
    {
        if (!is_string($cache) || $cache === '') {
            return null;
        }

        return $cache;
    }
}
