<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage\Test;

use Behat\Behat\EventDispatcher\Event\ScenarioTested;
use Behat\Gherkin\Node\FeatureNode;
use Behat\Gherkin\Node\ScenarioNode;
use Behat\Testwork\EventDispatcher\Event\AfterExerciseAborted;
use Behat\Testwork\EventDispatcher\Event\ExerciseCompleted;
use DVDoug\Behat\CodeCoverage\Service\ReportService;
use DVDoug\Behat\CodeCoverage\Subscriber\EventSubscriber;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Filter;
use Symfony\Component\EventDispatcher\EventDispatcher;

use function array_keys;

class EventSubscriberTest extends TestCase
{
    public function testCanSubscribeToEvents(): void
    {
        $eventSubscriber = new EventSubscriber(new ReportService([]), null);
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber($eventSubscriber);

        $listeners = $dispatcher->getListeners();

        self::assertEquals(array_keys($eventSubscriber::getSubscribedEvents()), array_keys($listeners));
    }

    public function testBeforeScenarioWithNoCoverage(): void
    {
        $event = $this->createMock(ScenarioTested::class);
        $event->expects(self::never())->method('getScenario');
        $event->expects(self::never())->method('getFeature');

        $subscriber = new EventSubscriber(new ReportService([]), null);
        $subscriber->beforeScenario($event);
    }

    #[DoesNotPerformAssertions]
    public function testAfterScenarioWithNoCoverage(): void
    {
        $event = $this->createStub(ScenarioTested::class);

        $subscriber = new EventSubscriber(new ReportService([]), null);
        $subscriber->afterScenario($event);
    }

    public function testAfterExerciseWithNoCoverage(): void
    {
        $event = $this->createStub(ExerciseCompleted::class);

        $reportService = $this->createMock(ReportService::class);
        $reportService->expects(self::never())->method('generateReport');

        $subscriber = new EventSubscriber($reportService, null);
        $subscriber->afterExercise($event);
    }

    public function testScenarioWithCoverage(): void
    {
        $scenario = $this->createStub(ScenarioNode::class);
        $scenario->method('getLine')->willReturn(123);

        $feature = $this->createStub(FeatureNode::class);
        $feature->method('getFile')->willReturn('/tmp/file');

        $event = $this->createStub(ScenarioTested::class);
        $event->method('getScenario')->willReturn($scenario);
        $event->method('getFeature')->willReturn($feature);

        $driver = $this->createMock(Driver::class);
        $driver->expects(self::once())->method('start');
        $driver->method('stop')->willReturn(RawCodeCoverageData::fromXdebugWithPathCoverage([]));

        $codeCoverage = new CodeCoverage($driver, new Filter());

        $subscriber = new EventSubscriber(new ReportService([]), $codeCoverage);
        $subscriber->beforeScenario($event);
        $subscriber->afterScenario($event);
    }

    public function testAfterExerciseStopsCoverageWhenScenarioWasInterrupted(): void
    {
        $scenario = $this->createStub(ScenarioNode::class);
        $scenario->method('getLine')->willReturn(123);

        $feature = $this->createStub(FeatureNode::class);
        $feature->method('getFile')->willReturn('/tmp/file');

        $scenarioEvent = $this->createStub(ScenarioTested::class);
        $scenarioEvent->method('getScenario')->willReturn($scenario);
        $scenarioEvent->method('getFeature')->willReturn($feature);

        $exerciseEvent = new AfterExerciseAborted();

        $driver = $this->createMock(Driver::class);
        $driver->expects(self::once())->method('start');
        $driver->expects(self::once())->method('stop')->willReturn(RawCodeCoverageData::fromXdebugWithPathCoverage([]));

        $codeCoverage = new CodeCoverage($driver, new Filter());

        $reportService = $this->createMock(ReportService::class);
        $reportService->expects(self::once())->method('generateReport')->with($codeCoverage);

        $subscriber = new EventSubscriber($reportService, $codeCoverage);
        $subscriber->beforeScenario($scenarioEvent);
        $subscriber->afterExercise($exerciseEvent);
    }

    public function testAfterExerciseDoesNotStopCoverageWhenScenarioAlreadyStopped(): void
    {
        $scenario = $this->createStub(ScenarioNode::class);
        $scenario->method('getLine')->willReturn(123);

        $feature = $this->createStub(FeatureNode::class);
        $feature->method('getFile')->willReturn('/tmp/file');

        $scenarioEvent = $this->createStub(ScenarioTested::class);
        $scenarioEvent->method('getScenario')->willReturn($scenario);
        $scenarioEvent->method('getFeature')->willReturn($feature);

        $exerciseEvent = $this->createStub(ExerciseCompleted::class);

        $driver = $this->createMock(Driver::class);
        $driver->expects(self::once())->method('start');
        $driver->expects(self::once())->method('stop')->willReturn(RawCodeCoverageData::fromXdebugWithPathCoverage([]));

        $codeCoverage = new CodeCoverage($driver, new Filter());

        $reportService = $this->createMock(ReportService::class);
        $reportService->expects(self::once())->method('generateReport')->with($codeCoverage);

        $subscriber = new EventSubscriber($reportService, $codeCoverage);
        $subscriber->beforeScenario($scenarioEvent);
        $subscriber->afterScenario($scenarioEvent);
        $subscriber->afterExercise($exerciseEvent);
    }

    public function testAfterExerciseWithCoverage(): void
    {
        $event = $this->createStub(ExerciseCompleted::class);

        $driver = $this->createStub(Driver::class);

        $codeCoverage = new CodeCoverage($driver, new Filter());

        $reportService = $this->createMock(ReportService::class);
        $reportService->expects(self::once())->method('generateReport')->with($codeCoverage);

        $subscriber = new EventSubscriber($reportService, $codeCoverage);
        $subscriber->afterExercise($event);
    }
}
