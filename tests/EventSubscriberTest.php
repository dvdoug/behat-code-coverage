<?php
/**
 * Behat Code Coverage
 */
declare(strict_types=1);

namespace DVDoug\Behat\CodeCoverage\Test;

use Behat\Behat\EventDispatcher\Event\AfterScenarioTested;
use Behat\Behat\EventDispatcher\Event\ScenarioTested;
use Behat\Gherkin\Node\FeatureNode;
use Behat\Gherkin\Node\ScenarioNode;
use Behat\Testwork\Environment\Environment;
use Behat\Testwork\EventDispatcher\Event\ExerciseCompleted;
use Behat\Testwork\Tester\Result\IntegerTestResult;
use Behat\Testwork\Tester\Result\TestResult;
use Behat\Testwork\Tester\Setup\Teardown;
use DVDoug\Behat\CodeCoverage\Service\ReportService;
use DVDoug\Behat\CodeCoverage\Subscriber\EventSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Filter;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;

use function array_keys;
use function file_put_contents;
use function method_exists;
use function realpath;
use function sys_get_temp_dir;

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

        $subscriber = new EventSubscriber(new ReportService([]), $codeCoverage);
        $subscriber->afterScenario($event);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function scenarioResultProvider(): iterable
    {
        yield 'passed' => [TestResult::PASSED, 'success'];
        yield 'failed' => [TestResult::FAILED, 'failure'];
        yield 'pending' => [TestResult::PENDING, 'failure'];
        yield 'undefined' => [TestResult::UNDEFINED, 'failure'];
        yield 'skipped' => [TestResult::SKIPPED, 'unknown'];
    }

    #[DataProvider('scenarioResultProvider')]
    public function testAfterScenarioRecordsMappedTestStatus(int $resultCode, string $expectedStatus): void
    {
        $filesystem = new Filesystem();
        $coveredFile = sys_get_temp_dir() . '/behat-code-coverage-status.php';
        $filesystem->remove($coveredFile);
        file_put_contents($coveredFile, "<?php\n\nreturn true;\n");
        $coveredFile = realpath($coveredFile);

        $filter = new Filter();
        $filter->includeFile($coveredFile);

        $coverageData = [$coveredFile => [3 => 1]];
        if (method_exists(RawCodeCoverageData::class, 'fromLineCoverage')) {
            $rawCoverage = RawCodeCoverageData::fromLineCoverage($coverageData);
        } else {
            $rawCoverage = RawCodeCoverageData::fromXdebugWithoutPathCoverage($coverageData);
        }

        $driver = $this->createMock(Driver::class);
        $driver->expects(self::once())->method('start');
        $driver->method('stop')->willReturn($rawCoverage);

        $codeCoverage = new CodeCoverage($driver, $filter);

        $scenario = $this->createStub(ScenarioNode::class);
        $scenario->method('getLine')->willReturn(123);

        $feature = $this->createStub(FeatureNode::class);
        $feature->method('getFile')->willReturn('/tmp/file');

        $beforeEvent = $this->createStub(ScenarioTested::class);
        $beforeEvent->method('getScenario')->willReturn($scenario);
        $beforeEvent->method('getFeature')->willReturn($feature);

        $afterEvent = new AfterScenarioTested(
            $this->createStub(Environment::class),
            $feature,
            $scenario,
            new IntegerTestResult($resultCode),
            $this->createStub(Teardown::class),
        );

        $subscriber = new EventSubscriber(new ReportService([]), $codeCoverage);
        $subscriber->beforeScenario($beforeEvent);
        $subscriber->afterScenario($afterEvent);

        $tests = $codeCoverage->getTests();

        self::assertCount(1, $tests);
        self::assertSame($expectedStatus, $tests['/tmp/file:123']['status']);

        $filesystem->remove($coveredFile);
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
