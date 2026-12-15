<?php

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Worker;

use Dmstr\Flowable\Client\FlowableClientLocator;
use Dmstr\Flowable\Command\ExternalWorkerRunCommand;
use Dmstr\Flowable\Service\FlowableAuditLogger;
use Dmstr\Flowable\Service\FlowableVariableMapper;
use Dmstr\Flowable\Service\InputSchemaValidator;
use Dmstr\Flowable\Tests\Kernel\RecordingLogger;
use Dmstr\Flowable\Worker\ExternalWorkerHandlerInterface;
use Dmstr\Flowable\Worker\ExternalWorkerHandlerRegistry;
use Dmstr\Flowable\Worker\ExternalWorkerJob;
use Dmstr\Flowable\Worker\ExternalWorkerOutcome;
use Dmstr\Flowable\Worker\ExternalWorkerRunner;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `flowable:external-worker:run` with a topic claimed by two handlers: the
 * command fails with exit code 1 and the registry's message, and no client is
 * resolved, so the engine is never asked. The command is built by hand around
 * a runner whose resolveClient() records the call; the locator is never used.
 */
final class ExternalWorkerRunCommandTest extends TestCase
{
    public function testDuplicateTopicFailsTheStartWithoutResolvingAClient(): void
    {
        $resolved = new \ArrayObject();
        $handler = static fn (): ExternalWorkerHandlerInterface => new class implements ExternalWorkerHandlerInterface {
            public function topics(): array
            {
                return ['topic-a'];
            }

            public function handle(ExternalWorkerJob $job): ExternalWorkerOutcome
            {
                return ExternalWorkerOutcome::complete();
            }
        };
        $registry = new ExternalWorkerHandlerRegistry([$handler(), $handler()]);
        $locator = (new \ReflectionClass(FlowableClientLocator::class))->newInstanceWithoutConstructor();
        $log = new RecordingLogger();
        $mapper = new FlowableVariableMapper();
        $runner = new class($locator, $registry, $mapper, $log, $resolved) extends ExternalWorkerRunner {
            public function __construct(
                FlowableClientLocator $locator,
                ExternalWorkerHandlerRegistry $registry,
                FlowableVariableMapper $variableMapper,
                RecordingLogger $log,
                private readonly \ArrayObject $resolved,
            ) {
                parent::__construct($locator, $registry, $variableMapper, $log);
            }

            protected function resolveClient(?string $apiConfiguration): \Dmstr\Flowable\Client\FlowableClientInterface
            {
                $this->resolved[] = 'resolved';
                throw new \RuntimeException('no client in this test');
            }
        };
        $command = new ExternalWorkerRunCommand(
            $locator,
            (new \ReflectionClass(InputSchemaValidator::class))->newInstanceWithoutConstructor(),
            $mapper,
            new FlowableAuditLogger($log),
            $runner,
            $registry,
        );

        $tester = new CommandTester($command);
        $exit = $tester->execute(['--topic' => ['topic-a'], '--once' => true, '--sleep' => '0']);

        self::assertSame(1, $exit);
        self::assertStringContainsString('"topic-a" is claimed by two handlers', $tester->getDisplay());
        self::assertCount(0, $resolved);
    }
}
