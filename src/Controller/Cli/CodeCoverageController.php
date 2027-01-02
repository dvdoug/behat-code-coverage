<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage\Controller\Cli;

use Behat\Testwork\Cli\Controller;
use DVDoug\Behat\CodeCoverage\Extension;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

class CodeCoverageController implements Controller
{
    private ?CodeCoverage $coverage = null;

    public function __construct(private readonly Extension $extension)
    {
    }

    public function setCoverage(?CodeCoverage $coverage): void
    {
        $this->coverage = $coverage;
    }

    public function configure(Command $command): void
    {
        $command->addOption('no-coverage', null, InputOption::VALUE_NONE, 'Skip Code Coverage generation');
        $command->addOption('warm-coverage-cache', null, InputOption::VALUE_NONE, 'Warm the static analysis cache and exit');
    }

    public function execute(InputInterface $input, OutputInterface $output): ?int
    {
        if (!$input->getOption('warm-coverage-cache')) {
            return null;
        }

        if ($this->coverage === null) {
            $output->writeln('<error>Code coverage is not available, cannot warm the static analysis cache</error>');

            return 1;
        }

        if (!$this->coverage->cachesStaticAnalysis()) {
            $output->writeln('<error>Cache for static analysis has not been configured</error>');

            return 1;
        }

        $statistics = $this->extension->warmStaticAnalysisCache($this->coverage);
        $processed = $statistics['cacheHits'] + $statistics['cacheMisses'];

        $output->writeln(sprintf(
            '%d file%s processed, %d cache hit%s, %d cache miss%s',
            $processed,
            $processed !== 1 ? 's' : '',
            $statistics['cacheHits'],
            $statistics['cacheHits'] !== 1 ? 's' : '',
            $statistics['cacheMisses'],
            $statistics['cacheMisses'] !== 1 ? 'es' : '',
        ));

        return 0;
    }
}
