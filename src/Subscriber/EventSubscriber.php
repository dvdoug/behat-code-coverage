<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage\Subscriber;

use Behat\Behat\EventDispatcher\Event\ExampleTested;
use Behat\Behat\EventDispatcher\Event\ScenarioTested;
use Behat\Gherkin\Node\FeatureNode;
use Behat\Testwork\EventDispatcher\Event\ExerciseCompleted;
use DVDoug\Behat\CodeCoverage\Service\ReportService;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

use function sprintf;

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

        $this->coverage->start($this->coverageTestId($event));
    }

    /**
     * FeatureNode::getFile() may be null when a feature was not loaded from disk.
     */
    private function coverageTestId(ScenarioTested $event): string
    {
        $feature = $event->getFeature();
        $source = $feature->getFile();

        if ($source === null || $source === '') {
            $source = $this->featureFallbackId($feature);
        }

        return $source . ':' . $event->getScenario()->getLine();
    }

    private function featureFallbackId(FeatureNode $feature): string
    {
        return sprintf('%s:%d', $feature->getTitle() ?? 'feature', $feature->getLine());
    }

    public function afterScenario(ScenarioTested $event): void
    {
        if (!$this->coverage) {
            return;
        }

        $this->coverage->stop();
    }

    public function afterExercise(ExerciseCompleted $event): void
    {
        if (!$this->coverage) {
            return;
        }

        $this->reportService->generateReport($this->coverage);
    }
}
