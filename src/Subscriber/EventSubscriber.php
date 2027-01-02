<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage\Subscriber;

use Behat\Behat\EventDispatcher\Event\AfterScenarioTested;
use Behat\Behat\EventDispatcher\Event\ExampleTested;
use Behat\Behat\EventDispatcher\Event\ScenarioTested;
use Behat\Testwork\EventDispatcher\Event\ExerciseCompleted;
use Behat\Testwork\Tester\Result\TestResult;
use Composer\InstalledVersions;
use DVDoug\Behat\CodeCoverage\Service\ReportService;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class EventSubscriber implements EventSubscriberInterface
{
    private ?CodeCoverage $coverage;

    private ReportService $reportService;

    public function __construct(ReportService $reportService, ?CodeCoverage $coverage)
    {
        $this->reportService = $reportService;
        $this->coverage = $coverage;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ScenarioTested::BEFORE => 'beforeScenario',
            ExampleTested::BEFORE => 'beforeScenario',
            ScenarioTested::AFTER => 'afterScenario',
            ExampleTested::AFTER => 'afterScenario',
            ExerciseCompleted::AFTER => 'afterExercise',
        ];
    }

    public function beforeScenario(ScenarioTested $event): void
    {
        if (!$this->coverage) {
            return;
        }

        $node = $event->getScenario();
        $id = $event->getFeature()->getFile() . ':' . $node->getLine();

        $this->coverage->start($id);
    }

    public function afterScenario(ScenarioTested $event): void
    {
        if (!$this->coverage) {
            return;
        }

        $this->coverage->stop(true, $this->testStatusFor($event));
    }

    public function afterExercise(ExerciseCompleted $event): void
    {
        if (!$this->coverage) {
            return;
        }

        $this->reportService->generateReport($this->coverage);
    }

    private function testStatusFor(ScenarioTested $event): object
    {
        if (!$event instanceof AfterScenarioTested) {
            return $this->coverageTestStatus('unknown');
        }

        $result = $event->getTestResult();

        if ($result->isPassed()) {
            return $this->coverageTestStatus('success');
        }

        if ($result->getResultCode() === TestResult::SKIPPED) {
            return $this->coverageTestStatus('unknown');
        }

        return $this->coverageTestStatus('failure');
    }

    private function coverageTestStatus(string $status): object
    {
        if (InstalledVersions::satisfies(new \Composer\Semver\VersionParser(), 'phpunit/php-code-coverage', '<14')) {
            return match ($status) {
                'success' => \SebastianBergmann\CodeCoverage\Test\TestStatus\TestStatus::success(),
                'failure' => \SebastianBergmann\CodeCoverage\Test\TestStatus\TestStatus::failure(),
                default => \SebastianBergmann\CodeCoverage\Test\TestStatus\TestStatus::unknown(),
            };
        }

        return match ($status) {
            'success' => \SebastianBergmann\CodeCoverage\Test\TestStatus::Success,
            'failure' => \SebastianBergmann\CodeCoverage\Test\TestStatus::Failure,
            default => \SebastianBergmann\CodeCoverage\Test\TestStatus::Unknown,
        };
    }
}
