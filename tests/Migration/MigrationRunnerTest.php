<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Migration;

use Dmstr\Flowable\Client\FlowableClientInterface;
use Dmstr\Flowable\Migration\InstanceOutcome;
use Dmstr\Flowable\Migration\InstanceResult;
use Dmstr\Flowable\Migration\MigrationPlan;
use Dmstr\Flowable\Migration\MigrationReport;
use Dmstr\Flowable\Migration\MigrationRunner;
use Dmstr\Flowable\Migration\MigrationSource;
use Dmstr\Flowable\Migration\ModelMigration;
use Dmstr\Flowable\Migration\VersionFileResolver;
use Dmstr\Flowable\Service\FlowableAuditLogger;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class MigrationRunnerTest extends TestCase
{
    private const string PROCESS = 'orderProcess';
    private const string V1 = '2026-12-10.1';
    private const string V2 = '2026-12-20.1';

    private FakeMigrationEngine $engine;
    private FlowableClientInterface $client;

    protected function setUp(): void
    {
        $this->engine = (new FakeMigrationEngine())
            ->deploy(self::PROCESS, 'def-initial', 1)
            ->deploy(self::PROCESS, 'def-v1', 2, self::V1);
        $this->client = $this->engine->wire(self::createStub(FlowableClientInterface::class));
    }

    public function testDryRunValidatesEveryInstanceAndWritesNothing(): void
    {
        $this->engine->start('a', 'def-initial')->start('b', 'def-initial');
        $this->engine->validationMessages['b'] = ['activity "review" has no mapping'];

        $report = $this->execute([self::migration('initial', self::V1)], dryRun: true);

        self::assertSame(['a' => 'valid', 'b' => 'skipped'], self::outcomes($report));
        self::assertSame([['activity "review" has no mapping']], array_values(array_filter(array_map(static fn (InstanceResult $r): array => $r->messages, $report->results()))));
        self::assertSame(['validate:a', 'validate:b'], $this->engine->callNames());
        self::assertTrue($report->hasProblems());
    }

    public function testRunMigratesWhatIsPossibleAndReportsTheRest(): void
    {
        $this->engine->start('ok', 'def-initial')->start('invalid', 'def-initial')->start('rejected', 'def-initial')->start('hook', 'def-initial');
        $this->engine->validationMessages['invalid'] = ['no mapping'];
        $this->engine->failures['rejected'] = 'migrate';
        $migration = self::migration('initial', self::V1, static function (MigrationPlan $plan): void {
            $plan->after(static function ($instance): void {
                if ('hook' === $instance->processInstanceId) {
                    throw new \RuntimeException('backfill failed');
                }
            });
        });

        $report = $this->execute([$migration]);

        self::assertSame(['ok' => 'migrated', 'invalid' => 'skipped', 'rejected' => 'failed', 'hook' => 'incomplete'], self::outcomes($report));
        self::assertSame('def-v1', $this->engine->definitionOf('ok'));
        self::assertSame('def-initial', $this->engine->definitionOf('invalid'), 'skipped: nothing written');
        self::assertSame('def-initial', $this->engine->definitionOf('rejected'), 'failed: stays on the source version');
        self::assertSame('def-v1', $this->engine->definitionOf('hook'), 'incomplete: already on the target version');
        self::assertStringContainsString('backfill failed', $report->results()[3]->messages[0]);
        self::assertStringContainsString('engine refused migrate of rejected', $report->results()[2]->messages[0]);
        self::assertTrue($report->hasProblems());
    }

    public function testDocumentCarriesJsonTypesAndTheRestIsWrittenTypedAfterwards(): void
    {
        $this->engine->start('a', 'def-initial', [
            'result' => 'nb',
            'due' => ['2026-12-01T00:00:00.000+0000', 'date'],
            'unchanged' => 'x',
        ]);
        $hookSaw = null;
        $migration = self::migration('initial', self::V1, static function (MigrationPlan $plan) use (&$hookSaw): void {
            $plan
                ->activity('review', 'reviewBackoffice', ['newFormKey' => 'reviewForm'])
                ->rename('result', 'reviewResult')
                ->convert('reviewResult', ['nb' => 'notAssessable'])
                ->rename('due', 'dueDate')
                ->after(static function ($instance) use (&$hookSaw): void {
                    $hookSaw = [$instance->variable('result'), $instance->variable('reviewResult'), $instance->types()['dueDate'] ?? null];
                });
        });

        $report = $this->execute([$migration]);

        self::assertSame(['a' => 'migrated'], self::outcomes($report));
        self::assertSame(['validate:a', 'migrate:a', 'set:a', 'delete:a', 'delete:a'], $this->engine->callNames());
        self::assertSame([
            'toProcessDefinitionId' => 'def-v1',
            'activityMappings' => [['fromActivityId' => 'review', 'toActivityId' => 'reviewBackoffice', 'newFormKey' => 'reviewForm']],
            'processInstanceVariables' => ['reviewResult' => 'notAssessable'],
        ], $this->engine->calls[1][2]);
        self::assertSame($this->engine->calls[0][2], $this->engine->calls[1][2], 'validate sees exactly the migrate document');
        self::assertSame([['name' => 'dueDate', 'type' => 'date', 'value' => '2026-12-01T00:00:00.000+0000']], $this->engine->calls[2][2]);
        self::assertSame(['result', 'due'], [$this->engine->calls[3][2], $this->engine->calls[4][2]]);
        self::assertSame(['unchanged', 'reviewResult', 'dueDate'], array_keys($this->engine->variablesOf('a')));
        self::assertSame([null, 'notAssessable', 'date'], $hookSaw, 'the hook sees the variables after the migration');
    }

    public function testFailedTypedWriteKeepsTheOldNamesAndIsIncomplete(): void
    {
        $this->engine->start('a', 'def-initial', ['due' => ['2026-12-01T00:00:00.000+0000', 'date']]);
        $this->engine->failures['a'] = 'set';

        $hooks = 0;
        $report = $this->execute([self::migration('initial', self::V1, static function (MigrationPlan $plan) use (&$hooks): void {
            $plan->rename('due', 'dueDate')->after(static function () use (&$hooks): void {
                ++$hooks;
            });
        })]);

        self::assertSame(['a' => 'incomplete'], self::outcomes($report));
        self::assertSame(0, $hooks, 'a hook would see a dueDate that is not there');
        self::assertSame(['validate:a', 'migrate:a', 'set:a'], $this->engine->callNames(), 'no delete: the old name still carries the value');
        self::assertStringContainsString('hooks not run', $report->results()[0]->messages[0]);
        self::assertArrayHasKey('due', $this->engine->variablesOf('a'));
        self::assertStringContainsString('dueDate', $report->results()[0]->messages[0]);
    }

    public function testChainRunsInOnePassInVersionOrder(): void
    {
        $this->engine->deploy(self::PROCESS, 'def-v2', 3, self::V2)->start('a', 'def-initial');

        // Registered in the wrong order on purpose.
        $report = $this->execute([self::migration(self::V1, self::V2), self::migration('initial', self::V1)]);

        self::assertSame('def-v2', $this->engine->definitionOf('a'));
        self::assertSame(['initial', self::V1], array_column($report->steps(), 'from'));
        self::assertSame([InstanceOutcome::Migrated, InstanceOutcome::Migrated], array_map(static fn (InstanceResult $r): InstanceOutcome => $r->outcome, $report->results()));
        self::assertFalse($report->hasProblems());
    }

    public function testIncompleteInstanceDoesNotEnterTheNextStepOfTheChain(): void
    {
        $this->engine->deploy(self::PROCESS, 'def-v2', 3, self::V2)->start('a', 'def-initial')->start('b', 'def-initial');
        $first = self::migration('initial', self::V1, static fn (MigrationPlan $plan) => $plan->after(static function ($instance): void {
            if ('b' === $instance->processInstanceId) {
                throw new \RuntimeException('hook');
            }
        }));

        $report = $this->execute([$first, self::migration(self::V1, self::V2)]);

        self::assertSame('def-v2', $this->engine->definitionOf('a'));
        self::assertSame('def-v1', $this->engine->definitionOf('b'), 'stays where a repair of the first step can reach it');
        self::assertCount(1, $report->results(1));
    }

    public function testTargetVersionNotDeployedIsAFinding(): void
    {
        $this->engine->start('a', 'def-initial');

        $report = $this->execute([self::migration('initial', self::V2)]);

        self::assertSame([], $report->results());
        self::assertStringContainsString('target version 2026-12-20.1 of orderProcess is not deployed', $report->findings()[0]);
        self::assertSame([], $this->engine->calls);
    }

    public function testTargetVersionNotDeployedIsNoFindingWithoutInstancesOnTheSource(): void
    {
        // A fresh environment: only a later version is deployed, nothing runs on the source.
        $report = $this->execute([self::migration('initial', self::V2)]);

        self::assertSame([], $report->results());
        self::assertSame([], $report->findings());
        self::assertFalse($report->hasProblems());
    }

    public function testInvalidVersionsAreFindings(): void
    {
        $report = $this->execute([self::migration('1', self::V1), self::migration(self::V1, self::V1), self::migration(self::V1, 'initial')]);

        self::assertCount(3, $report->findings());
        self::assertStringContainsString('Invalid model version "1"', $report->findings()[0]);
        self::assertStringContainsString('is not later than', $report->findings()[1]);
        self::assertSame([], $report->steps());
    }

    public function testUnreadableVersionFileIsAFindingForItsProcess(): void
    {
        $this->engine->withFile('def-v1', '{"orderProcess": {"version": 3}}')->start('a', 'def-initial');

        $report = $this->execute([self::migration('initial', self::V1)]);

        self::assertStringContainsString('orderProcess: model versions not resolvable', $report->findings()[0]);
        self::assertSame([], $this->engine->calls);
    }

    public function testInstanceOptionProcessesOnlyThatInstance(): void
    {
        $this->engine->start('a', 'def-initial')->start('b', 'def-initial');

        $report = $this->execute([self::migration('initial', self::V1)], instance: 'b');

        self::assertSame(['b' => 'migrated'], self::outcomes($report));
        self::assertSame('def-initial', $this->engine->definitionOf('a'));
    }

    public function testInstanceOptionRepairsAnIncompleteInstance(): void
    {
        // Left behind by a run whose typed write failed: on the target
        // version, the old name still there, the new one missing.
        $this->engine->start('a', 'def-v1', ['due' => ['2026-12-01T00:00:00.000+0000', 'date'], 'status' => 'open']);
        $hooks = 0;
        $migration = self::migration('initial', self::V1, static function (MigrationPlan $plan) use (&$hooks): void {
            $plan
                ->rename('due', 'dueDate')
                ->convert('status', ['open' => 'OPEN'])
                ->after(static function () use (&$hooks): void {
                    ++$hooks;
                });
        });

        $report = $this->execute([$migration], instance: 'a');

        self::assertSame(['a' => 'repaired'], self::outcomes($report));
        self::assertSame(['set:a', 'delete:a'], $this->engine->callNames(), 'no validate, no migrate');
        self::assertSame([['name' => 'dueDate', 'type' => 'date', 'value' => '2026-12-01T00:00:00.000+0000']], $this->engine->calls[0][2]);
        self::assertSame('open', $this->engine->variablesOf('a')['status']['value'], 'a conversion without rename is not repeated');
        self::assertSame(1, $hooks);
    }

    public function testRepairReportsAConversionItCannotRepeat(): void
    {
        // A conversion of a date without rename went into the typed write of
        // the first run; whether that write happened is unknown.
        $this->engine->start('a', 'def-v1', ['due' => ['2026-12-01T00:00:00.000+0000', 'date']]);
        $migration = self::migration('initial', self::V1, static fn (MigrationPlan $plan) => $plan->convert('due', static fn (string $v): string => substr($v, 0, 10) . 'T12:00:00.000+0000'));

        $report = $this->execute([$migration], instance: 'a');

        self::assertSame(['a' => 'incomplete'], self::outcomes($report));
        self::assertStringContainsString('due (type date): its conversion cannot be repeated', $report->results()[0]->messages[0]);
        self::assertSame([], $this->engine->callNames());
        self::assertTrue($report->hasProblems());
    }

    public function testRepairKeepsAValueTheProcessWroteUnderTheNewName(): void
    {
        $this->engine->start('a', 'def-v1', ['result' => 'nb', 'reviewResult' => 'approved']);
        $migration = self::migration('initial', self::V1, static fn (MigrationPlan $plan) => $plan->rename('result', 'reviewResult')->convert('reviewResult', ['nb' => 'notAssessable']));

        $report = $this->execute([$migration], instance: 'a');

        self::assertSame(['a' => 'repaired'], self::outcomes($report));
        self::assertSame(['result and reviewResult both existed: reviewResult kept its value, result was deleted.'], $report->results()[0]->messages);
        self::assertSame(['delete:a'], $this->engine->callNames());
        self::assertSame(['reviewResult' => ['value' => 'approved', 'type' => 'string']], $this->engine->variablesOf('a'));
    }

    public function testHooksSeeTheSameStateOnARepair(): void
    {
        $this->engine->start('a', 'def-v1', ['result' => 'nb']);
        $seen = [];
        $migration = self::migration('initial', self::V1, static function (MigrationPlan $plan) use (&$seen): void {
            $plan
                ->rename('result', 'reviewResult')
                ->convert('reviewResult', ['nb' => 'notAssessable'])
                ->after(static function ($instance) use (&$seen): void {
                    $seen[] = [$instance->variable('result'), $instance->variable('reviewResult')];
                });
        });

        $this->execute([$migration], instance: 'a');

        self::assertSame([[null, 'notAssessable']], $seen, 'the same as after a first run (see testDocumentCarriesJsonTypes...)');
    }

    public function testMigrateErrorWithTheInstanceOnTheTargetIsIncomplete(): void
    {
        $this->engine->start('timeout', 'def-initial')->start('rejected', 'def-initial');
        $this->engine->timeouts['timeout'] = true;
        $this->engine->failures['rejected'] = 'migrate';
        $hooks = 0;

        $report = $this->execute([self::migration('initial', self::V1, static function (MigrationPlan $plan) use (&$hooks): void {
            $plan->after(static function () use (&$hooks): void {
                ++$hooks;
            });
        })]);

        self::assertSame(['timeout' => 'incomplete', 'rejected' => 'failed'], self::outcomes($report));
        self::assertStringContainsString('but the instance is on the target version', $report->results()[0]->messages[1]);
        self::assertStringContainsString('run --instance timeout', $report->results()[0]->messages[1]);
        self::assertSame(0, $hooks);
    }

    public function testMigrateErrorReadsOnlyTheRowOfItsOwnInstance(): void
    {
        $this->engine->start('other', 'def-v1')->start('a', 'def-initial');
        $this->engine->failures['a'] = 'migrate';
        $this->engine->ignoresIdFilter = true;

        $report = $this->execute([self::migration('initial', self::V1)]);

        self::assertSame(['a' => 'failed'], self::outcomes($report), 'the first row belongs to another instance on the target version');
    }

    public function testMigrateErrorWithAnUnreadableInstanceIsIncomplete(): void
    {
        $client = self::createStub(FlowableClientInterface::class);
        $this->engine->start('a', 'def-initial');
        $this->engine->failures['a'] = 'migrate';
        $this->engine->wire($client);
        $calls = 0;
        $client->method('listProcessInstances')->willReturnCallback(function (array $query) use (&$calls): array {
            if (1 < ++$calls) {
                throw new \RuntimeException('engine gone');
            }

            return ['data' => [['id' => 'a', 'businessKey' => 'bk', 'processDefinitionId' => 'def-initial', 'variables' => []]], 'total' => 1, 'start' => 0, 'size' => 1];
        });
        $this->client = $client;

        $report = $this->execute([self::migration('initial', self::V1)]);

        self::assertSame(['a' => 'incomplete'], self::outcomes($report));
        self::assertStringContainsString('could not be read again', $report->results()[0]->messages[1]);
    }

    public function testAnInstanceWhoseValidationThrowsIsSkippedAndNeverMigrated(): void
    {
        $this->engine->start('a', 'def-initial')->start('b', 'def-initial');
        $this->engine->failures['a'] = 'validate';

        $report = $this->execute([self::migration('initial', self::V1)]);

        self::assertSame(['a' => 'skipped', 'b' => 'migrated'], self::outcomes($report));
        self::assertSame(['validate-migration failed: engine refused validate of a'], $report->results()[0]->messages);
        self::assertSame('def-initial', $this->engine->definitionOf('a'));
        self::assertNotContains('migrate:a', $this->engine->callNames());
    }

    public function testAVariableWithoutValueInTheListIsNotMoved(): void
    {
        $this->engine->start('a', 'def-initial', ['payload' => [null, 'serializable'], 'blob' => [null, 'binary']]);
        $migration = self::migration('initial', self::V1, static fn (MigrationPlan $plan) => $plan->rename('blob', 'document')->convert('payload', static fn () => 'x'));

        $report = $this->execute([$migration]);

        self::assertSame(['a' => 'skipped'], self::outcomes($report));
        self::assertSame([], $this->engine->callNames(), 'nothing validated, nothing written');
        self::assertSame([
            'blob cannot be renamed to document: its type binary carries no value in the instance list.',
            'payload cannot be converted: its type serializable carries no value in the instance list.',
        ], $report->results()[0]->messages);
    }

    public function testInstanceOptionOnAChainRepairsTheEarlierStepThenMigratesOnward(): void
    {
        $this->engine->deploy(self::PROCESS, 'def-v2', 3, self::V2)->start('a', 'def-initial');
        $firstHooks = 0;
        $failing = true;
        $first = self::migration('initial', self::V1, static function (MigrationPlan $plan) use (&$firstHooks, &$failing): void {
            $plan->after(static function () use (&$firstHooks, &$failing): void {
                ++$firstHooks;
                if ($failing) {
                    throw new \RuntimeException('hook');
                }
            });
        });
        $migrations = [$first, self::migration(self::V1, self::V2)];

        $report = $this->execute($migrations);
        self::assertSame(['a' => 'incomplete'], self::outcomes($report));
        self::assertSame('def-v1', $this->engine->definitionOf('a'));

        $failing = false;
        $report = $this->execute($migrations, instance: 'a');

        self::assertSame(2, $firstHooks, 'the hook of initial -> V1 runs again before V1 -> V2');
        self::assertSame('repaired', $report->results(0)[0]->outcome->value);
        self::assertSame('migrated', $report->results(1)[0]->outcome->value);
        self::assertSame('def-v2', $this->engine->definitionOf('a'));
    }

    public function testAChainStopsWhenTheRepairOfTheEarlierStepEndsIncomplete(): void
    {
        $this->engine->deploy(self::PROCESS, 'def-v2', 3, self::V2)->start('a', 'def-v1');
        $first = self::migration('initial', self::V1, static fn (MigrationPlan $plan) => $plan->after(static function (): void {
            throw new \RuntimeException('hook');
        }));

        $report = $this->execute([$first, self::migration(self::V1, self::V2)], instance: 'a');

        self::assertSame('incomplete', $report->results(0)[0]->outcome->value);
        self::assertSame([], $report->results(1));
        self::assertSame('def-v1', $this->engine->definitionOf('a'));
    }

    public function testTwoMigrationsFromTheSameVersionAreAFindingAndNeitherRuns(): void
    {
        $this->engine->deploy(self::PROCESS, 'def-v2', 3, self::V2)->start('a', 'def-initial');

        $report = $this->execute([self::migration('initial', self::V1), self::migration('initial', self::V2)]);

        self::assertStringContainsString('orderProcess: 2 migrations start at version initial', $report->findings()[0]);
        self::assertSame([], $report->steps());
        self::assertSame([], $this->engine->calls);
        self::assertTrue($report->hasProblems());
    }

    public function testInstanceOnNoVersionOfAnyMigrationIsAFinding(): void
    {
        $this->engine->start('a', 'def-initial');

        $report = $this->execute([self::migration('initial', self::V1)], instance: 'unknown');

        self::assertSame(['Instance unknown is on no source or target version of any migration.'], $report->findings());
        self::assertSame([], $this->engine->calls);
    }

    public function testRunWithoutInstancesHasNoProblems(): void
    {
        $report = $this->execute([self::migration('initial', self::V1)]);

        self::assertCount(1, $report->steps());
        self::assertSame([], $report->results());
        self::assertFalse($report->hasProblems());
    }

    /**
     * @param list<ModelMigration> $migrations
     */
    private function execute(array $migrations, bool $dryRun = false, ?string $instance = null): MigrationReport
    {
        $source = new class($migrations) implements MigrationSource {
            /** @param list<ModelMigration> $migrations */
            public function __construct(private readonly array $migrations)
            {
            }

            public function migrations(): iterable
            {
                return $this->migrations;
            }
        };
        $runner = new MigrationRunner($source, new VersionFileResolver(), new FlowableAuditLogger(new NullLogger()));

        return $runner->run($this->client, $dryRun, $instance);
    }

    /** @param (\Closure(MigrationPlan): mixed)|null $plan */
    private static function migration(string $from, string $to, ?\Closure $plan = null): ModelMigration
    {
        return new class(self::PROCESS, $from, $to, $plan) implements ModelMigration {
            public function __construct(
                private readonly string $process,
                private readonly string $from,
                private readonly string $to,
                private readonly ?\Closure $plan,
            ) {
            }

            public function process(): string
            {
                return $this->process;
            }

            public function from(): string
            {
                return $this->from;
            }

            public function to(): string
            {
                return $this->to;
            }

            public function plan(MigrationPlan $plan): void
            {
                if (null !== $this->plan) {
                    ($this->plan)($plan);
                }
            }
        };
    }

    /** @return array<string, string> instance id => outcome */
    private static function outcomes(MigrationReport $report): array
    {
        $outcomes = [];
        foreach ($report->results() as $result) {
            $outcomes[$result->processInstanceId] = $result->outcome->value;
        }

        return $outcomes;
    }
}
