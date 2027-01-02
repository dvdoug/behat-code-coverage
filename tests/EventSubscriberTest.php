<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage\Test;

use Behat\Behat\EventDispatcher\Event\FeatureTested;
use Behat\Behat\EventDispatcher\Event\ScenarioTested;
use Behat\Gherkin\Node\FeatureNode;
use Behat\Gherkin\Node\ScenarioNode;
use Behat\Testwork\EventDispatcher\Event\ExerciseCompleted;
use Behat\Testwork\EventDispatcher\Event\SuiteTested;
use Behat\Testwork\Suite\Suite;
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

    public function testBeforeSuiteWithNoCoverage(): void
    {
        $event = $this->createMock(SuiteTested::class);
        $event->expects(self::never())->method('getSuite');

        $subscriber = new EventSubscriber(new ReportService([]), null);
        $subscriber->beforeSuite($event);
    }

    public function testBeforeFeatureWithNoCoverage(): void
    {
        $event = $this->createMock(FeatureTested::class);
        $event->expects(self::never())->method('getFeature');

        $subscriber = new EventSubscriber(new ReportService([]), null);
        $subscriber->beforeFeature($event);
    }

    #[DoesNotPerformAssertions]
    public function testAfterSuiteSetupWithNoCoverage(): void
    {
        $event = $this->createStub(SuiteTested::class);

        $subscriber = new EventSubscriber(new ReportService([]), null);
        $subscriber->afterSuiteSetup($event);
    }

    #[DoesNotPerformAssertions]
    public function testAfterFeatureWithNoCoverage(): void
    {
        $event = $this->createStub(FeatureTested::class);

        $subscriber = new EventSubscriber(new ReportService([]), null);
        $subscriber->afterFeature($event);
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

        $subscriber = new EventSubscriber(new ReportService([]), $codeCoverage);
        $subscriber->afterScenario($event);
    }

    public function testSuiteHooksWithCoverage(): void
    {
        $suite = $this->createStub(Suite::class);
        $suite->method('getName')->willReturn('maths');

        $event = $this->createStub(SuiteTested::class);
        $event->method('getSuite')->willReturn($suite);

        $driver = $this->createMock(Driver::class);
        $driver->expects(self::exactly(2))->method('start');
        $driver->method('stop')->willReturn(RawCodeCoverageData::fromXdebugWithPathCoverage([]));

        $codeCoverage = new CodeCoverage($driver, new Filter());
        $subscriber = new EventSubscriber(new ReportService([]), $codeCoverage);

        $subscriber->beforeSuite($event);
        $subscriber->afterSuiteSetup($event);
        $subscriber->beforeSuiteTeardown($event);
        $subscriber->afterSuite($event);
    }

    public function testFeatureHooksWithCoverage(): void
    {
        $feature = $this->createStub(FeatureNode::class);
        $feature->method('getFile')->willReturn('/tmp/file');

        $event = $this->createStub(FeatureTested::class);
        $event->method('getFeature')->willReturn($feature);

        $driver = $this->createMock(Driver::class);
        $driver->expects(self::exactly(2))->method('start');
        $driver->method('stop')->willReturn(RawCodeCoverageData::fromXdebugWithPathCoverage([]));

        $codeCoverage = new CodeCoverage($driver, new Filter());
        $subscriber = new EventSubscriber(new ReportService([]), $codeCoverage);

        $subscriber->beforeFeature($event);
        $subscriber->afterFeatureSetup($event);
        $subscriber->beforeFeatureTeardown($event);
        $subscriber->afterFeature($event);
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
