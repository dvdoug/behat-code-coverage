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
use Composer\InstalledVersions;
use Composer\Semver\VersionParser;
use DVDoug\Behat\CodeCoverage\Subscriber\EventSubscriber;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Driver\Granularity;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Driver\XdebugNotAvailableException;
use SebastianBergmann\CodeCoverage\Driver\XdebugNotEnabledException;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\NoCodeCoverageDriverAvailableException;
use SebastianBergmann\CodeCoverage\NoCodeCoverageDriverWithPathCoverageSupportAvailableException;
use SebastianBergmann\CodeCoverage\NoSupportedDriverAvailableException;
use SebastianBergmann\FileIterator\Facade as FileIteratorFacade;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;

use function enum_exists;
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

        $container->setParameter('behat.code_coverage.config.filter', $config['filter']);
        $container->setParameter('behat.code_coverage.config.branchAndPathCoverage', $config['branchAndPathCoverage']);
        $container->setParameter('behat.code_coverage.config.granularity', $config['granularity']);
        $container->setParameter('behat.code_coverage.config.reports', $config['reports'] ?? []);
        $container->setParameter('behat.code_coverage.config.cache', $config['cache']);
    }

    public function configure(ArrayNodeDefinition $builder): void
    {
        $builder
            ->children()
                ->scalarNode('cache')
                    ->defaultValue(sys_get_temp_dir() . '/behat-code-coverage-cache')
                ->end()
                ->booleanNode('branchAndPathCoverage')
                  ->defaultNull() // use null to mean auto
                ->end()
                ->enumNode('granularity')
                    ->values([null, 'line', 'lineAndBranch', 'lineBranchAndPath'])
                    ->defaultNull() // null means derive from branchAndPathCoverage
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
        $granularityConfig = $container->getParameter('behat.code_coverage.config.granularity');
        $cacheDir = $container->getParameter('behat.code_coverage.config.cache');

        $canCollectCodeCoverage = !$input->hasParameterOption('--no-coverage');
        if ($canCollectCodeCoverage) {
            try {
                $this->initCodeCoverage(new Filter(), $filterConfig, $branchPathConfig, $cacheDir, $output, $granularityConfig);

                $codeCoverageDefinition = $container->getDefinition(CodeCoverage::class);
                $filterDefinition = $container->getDefinition(Filter::class);
                $codeCoverageDefinition->setFactory([new Reference(self::class), 'initCodeCoverage']);
                $codeCoverageDefinition->setArguments([$filterDefinition, $filterConfig, $branchPathConfig, $cacheDir, $output, $granularityConfig]);
            } catch (NoSupportedDriverAvailableException|NoCodeCoverageDriverAvailableException|XdebugNotEnabledException|XdebugNotAvailableException $e) {
                $output->writeln("<comment>{$e->getMessage()}</comment>");
                $canCollectCodeCoverage = false;
            }
        }

        if (!$canCollectCodeCoverage) {
            $container->getDefinition(EventSubscriber::class)->setArgument('$coverage', null);
        }
    }

    public function initCodeCoverage(Filter $filter, array $filterConfig, ?bool $branchPathConfig, string $cacheDir, OutputInterface $output, ?string $granularityConfig = null): CodeCoverage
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

        $driver = $this->selectCoverageDriver($filter, $branchPathConfig, $granularityConfig, $output);

        $codeCoverage = new CodeCoverage($driver, $filter);
        $codeCoverage->cacheStaticAnalysis($cacheDir);

        if ($filterConfig['includeUncoveredFiles']) {
            $codeCoverage->includeUncoveredFiles();
        } else {
            $codeCoverage->excludeUncoveredFiles();
        }

        return $codeCoverage;
    }

    private function selectCoverageDriver(Filter $filter, ?bool $branchPathConfig, ?string $granularityConfig, OutputInterface $output): Driver
    {
        $requested = $this->requestedGranularity($branchPathConfig, $granularityConfig);
        $warnOnFallback = $this->shouldWarnWhenRequestedGranularityIsUnavailable($branchPathConfig, $granularityConfig);
        $selector = new Selector();

        if ($this->supportsGranularitySelection($selector)) {
            return $this->selectDriverWithGranularity($selector, $filter, $requested, $warnOnFallback, $output);
        }

        return $this->selectDriverWithLegacyApi($selector, $filter, $requested, $warnOnFallback, $output);
    }

    private function requestedGranularity(?bool $branchPathConfig, ?string $granularityConfig): string
    {
        if ($granularityConfig !== null) {
            return $granularityConfig;
        }

        if ($branchPathConfig === false) {
            return 'line';
        }

        return 'lineBranchAndPath';
    }

    private function shouldWarnWhenRequestedGranularityIsUnavailable(?bool $branchPathConfig, ?string $granularityConfig): bool
    {
        if ($granularityConfig !== null) {
            return $granularityConfig !== 'line';
        }

        return $branchPathConfig === true;
    }

    private function supportsGranularitySelection(Selector $selector): bool
    {
        return method_exists($selector, 'select') && enum_exists(Granularity::class);
    }

    private function selectDriverWithGranularity(Selector $selector, Filter $filter, string $requested, bool $warnOnFallback, OutputInterface $output): Driver
    {
        try {
            $driver = $selector->select($filter, $this->granularityFromName($requested));
        } catch (NoSupportedDriverAvailableException|NoCodeCoverageDriverAvailableException|NoCodeCoverageDriverWithPathCoverageSupportAvailableException|XdebugNotAvailableException|XdebugNotEnabledException $e) {
            if ($requested === 'line') {
                throw $e;
            }

            $driver = $selector->select($filter, Granularity::Line);
            if ($warnOnFallback) {
                $output->writeln(sprintf('<info>%s does not support collecting %s</info>', $driver->nameAndVersion(), $this->granularityLabel($requested)));
            }

            return $driver;
        }

        if ($requested === 'lineAndBranch' && InstalledVersions::satisfies(new VersionParser(), 'phpunit/php-code-coverage', '>=14.2 <14.3.2')) {
            $output->writeln('<info>php-code-coverage before 14.3.2 collects only line coverage when line-and-branch granularity is requested</info>');
        }

        return $driver;
    }

    private function selectDriverWithLegacyApi(Selector $selector, Filter $filter, string $requested, bool $warnOnFallback, OutputInterface $output): Driver
    {
        $driver = $selector->forLineCoverage($filter);
        if ($requested === 'line') {
            return $driver;
        }

        try {
            $driver = $selector->forLineAndPathCoverage($filter);
        } catch (NoSupportedDriverAvailableException|NoCodeCoverageDriverWithPathCoverageSupportAvailableException|XdebugNotAvailableException|XdebugNotEnabledException $e) {
            if ($warnOnFallback) {
                $output->writeln(sprintf('<info>%s does not support collecting branch and path data</info>', $driver->nameAndVersion()));
            }

            return $driver;
        }

        if ($requested === 'lineAndBranch') {
            $output->writeln('<info>line-and-branch coverage requires php-code-coverage 14.2 or later; collecting branch and path data instead</info>');
        }

        return $driver;
    }

    private function granularityFromName(string $granularity): Granularity
    {
        return match ($granularity) {
            'line' => Granularity::Line,
            'lineAndBranch' => Granularity::LineAndBranch,
            'lineBranchAndPath' => Granularity::LineBranchAndPath,
        };
    }

    private function granularityLabel(string $granularity): string
    {
        return match ($granularity) {
            'lineAndBranch' => 'branch data',
            default => 'branch and path data',
        };
    }
}
