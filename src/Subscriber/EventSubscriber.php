<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage\Subscriber;

use Behat\Behat\EventDispatcher\Event\ExampleTested;
use Behat\Behat\EventDispatcher\Event\FeatureTested;
use Behat\Behat\EventDispatcher\Event\ScenarioTested;
use Behat\Testwork\EventDispatcher\Event\ExerciseCompleted;
use Behat\Testwork\EventDispatcher\Event\SuiteTested;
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
            SuiteTested::BEFORE => 'beforeSuite',
            SuiteTested::AFTER_SETUP => 'afterSuiteSetup',
            SuiteTested::BEFORE_TEARDOWN => 'beforeSuiteTeardown',
            SuiteTested::AFTER => 'afterSuite',
            FeatureTested::BEFORE => 'beforeFeature',
            FeatureTested::AFTER_SETUP => 'afterFeatureSetup',
            FeatureTested::BEFORE_TEARDOWN => 'beforeFeatureTeardown',
            FeatureTested::AFTER => 'afterFeature',
            ScenarioTested::BEFORE => 'beforeScenario',
            ExampleTested::BEFORE => 'beforeScenario',
            ScenarioTested::AFTER => 'afterScenario',
            ExampleTested::AFTER => 'afterScenario',
            ExerciseCompleted::AFTER => 'afterExercise',
        ];
    }

    public function beforeSuite(SuiteTested $event): void
    {
        if (!$this->coverage) {
            return;
        }

        $this->coverage->start('suite:' . $event->getSuite()->getName() . ':BeforeSuite');
    }

    public function afterSuiteSetup(SuiteTested $event): void
    {
        $this->stopCoverage();
    }

    public function beforeSuiteTeardown(SuiteTested $event): void
    {
        if (!$this->coverage) {
            return;
        }

        $this->coverage->start('suite:' . $event->getSuite()->getName() . ':AfterSuite');
    }

    public function afterSuite(SuiteTested $event): void
    {
        $this->stopCoverage();
    }

    public function beforeFeature(FeatureTested $event): void
    {
        if (!$this->coverage) {
            return;
        }

        $this->coverage->start($event->getFeature()->getFile() . ':BeforeFeature');
    }

    public function afterFeatureSetup(FeatureTested $event): void
    {
        $this->stopCoverage();
    }

    public function beforeFeatureTeardown(FeatureTested $event): void
    {
        if (!$this->coverage) {
            return;
        }

        $this->coverage->start($event->getFeature()->getFile() . ':AfterFeature');
    }

    public function afterFeature(FeatureTested $event): void
    {
        $this->stopCoverage();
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
        $this->stopCoverage();
    }

    public function afterExercise(ExerciseCompleted $event): void
    {
        if (!$this->coverage) {
            return;
        }

        $this->reportService->generateReport($this->coverage);
    }

    private function stopCoverage(): void
    {
        if (!$this->coverage) {
            return;
        }

        $this->coverage->stop();
    }
}
