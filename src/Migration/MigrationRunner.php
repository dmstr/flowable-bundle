<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

use Dmstr\Flowable\Client\FlowableClientInterface;
use Dmstr\Flowable\Service\FlowableAuditLogger;

/**
 * Runs every {@see ModelMigration} whose source version still has running
 * instances, step by step, ordered by process and source version, so a chain
 * (initial → 2026-12-10.1 → 2026-12-20.1) runs in one pass: each step
 * collects its instances right before it runs.
 *
 * Dry run: `validate-migration` for every affected instance with exactly the
 * document a real run would send; nothing is written. Instances that an
 * earlier step of a chain would lift are not there yet and are validated when
 * a real run reaches their step.
 *
 * Real run, per instance: validate, then `migrate` (definition, activity
 * mappings, variables whose type JSON carries), then write the other
 * variables with their type, then delete renamed names, then the `after`
 * hooks. A problem with one instance does not stop the run: the runner
 * migrates what is possible and reports each instance as migrated, skipped
 * (validation finding or a variable the plan cannot move, nothing written),
 * failed (`migrate` rejected, the instance stays on its source version) or
 * incomplete (on the target version, a follow-up step failed). When `migrate`
 * throws, the runner reads the instance again: a timeout may have hidden a
 * migration the engine committed. An instance that ends incomplete is not
 * taken into a later step of the same run.
 *
 * With an instance id only that instance is processed. If it is already on
 * the target version of a step, the follow-up steps of that step run again
 * (repair); the runner cannot tell an instance that is regularly on that
 * version from one a run left incomplete there. A later step then migrates
 * it onward, unless the repair ended incomplete.
 *
 * Two migrations of one process from the same version are a finding; neither
 * runs.
 *
 * The migration document never contains a script.
 */
final readonly class MigrationRunner
{
    private const int PAGE_SIZE = 100;

    public function __construct(
        private MigrationSource $source,
        private ModelVersionResolver $resolver,
        private FlowableAuditLogger $auditLogger,
    ) {
    }

    public function run(FlowableClientInterface $client, bool $dryRun, ?string $instanceId = null, ?string $actor = null): MigrationReport
    {
        $report = new MigrationReport($dryRun);
        $definitions = [];
        $blocked = [];
        foreach ($this->steps($report) as [$migration, $from, $to]) {
            $name = $migration::class;
            $process = $migration->process();
            $step = $report->step($name, $process, (string) $from, (string) $to);

            if (!\array_key_exists($process, $definitions)) {
                try {
                    $definitions[$process] = $this->resolver->definitions($client, $process);
                } catch (\Throwable $e) {
                    $definitions[$process] = null;
                    $report->finding(sprintf('%s: model versions not resolvable: %s', $process, self::text($e)));
                }
            }
            if (null === $definitions[$process]) {
                continue;
            }

            $sourceIds = array_values(array_map(static fn (ProcessDefinitionVersion $d): string => $d->id, array_filter($definitions[$process], static fn (ProcessDefinitionVersion $d): bool => $d->modelVersion->equals($from))));
            $targets = array_values(array_filter($definitions[$process], static fn (ProcessDefinitionVersion $d): bool => $d->modelVersion->equals($to)));
            if ([] === $targets) {
                // A finding only while instances wait on the source version: a fresh
                // environment never deployed the earlier versions of a chain, and a step
                // nobody needs must not fail every later run.
                if ([] !== $this->collect($client, $process, $sourceIds, $instanceId)) {
                    $report->finding(sprintf('%s: target version %s of %s is not deployed.', $name, $to, $process));
                }
                continue;
            }
            $plan = new MigrationPlan();
            try {
                $migration->plan($plan);
            } catch (\Throwable $e) {
                $report->finding(sprintf('%s: invalid plan: %s', $name, self::text($e)));
                continue;
            }
            $targetId = $targets[0]->id;
            // Instances on the target version matter only for a repair of one instance.
            $targetIds = null === $instanceId ? [] : array_map(static fn (ProcessDefinitionVersion $d): string => $d->id, $targets);

            foreach ($this->collect($client, $process, [...$sourceIds, ...$targetIds], $instanceId) as [$instance, $definitionId]) {
                if (isset($blocked[$instance->processInstanceId])) {
                    continue;
                }
                if (\in_array($definitionId, $sourceIds, true)) {
                    $result = $this->migrate($client, $step, $name, $plan, $targetId, $instance, $dryRun, $actor);
                } elseif (null !== $instanceId) {
                    $result = $this->repair($client, $step, $name, $plan, $instance, $dryRun, $actor);
                } else {
                    continue;
                }
                $report->add($result);
                if (InstanceOutcome::Incomplete === $result->outcome) {
                    $blocked[$instance->processInstanceId] = true;
                }
            }
        }
        if (null !== $instanceId && [] === $report->results()) {
            $report->finding(sprintf('Instance %s is on no source or target version of any migration.', $instanceId));
        }

        return $report;
    }

    /**
     * Valid migrations ordered by process and source version; invalid ones
     * become findings.
     *
     * @return list<array{0: ModelMigration, 1: ModelVersion, 2: ModelVersion}>
     */
    private function steps(MigrationReport $report): array
    {
        $steps = [];
        foreach ($this->source->migrations() as $migration) {
            try {
                $from = ModelVersion::fromString($migration->from());
                $to = ModelVersion::fromString($migration->to());
            } catch (\InvalidArgumentException $e) {
                $report->finding(sprintf('%s: %s', $migration::class, $e->getMessage()));
                continue;
            }
            if ($from->compare($to) >= 0) {
                $report->finding(sprintf('%s: target version %s is not later than source version %s.', $migration::class, $to, $from));
                continue;
            }
            $steps[] = [$migration, $from, $to];
        }

        $byStart = [];
        foreach ($steps as [$migration, $from]) {
            $byStart[$migration->process() . "\0" . $from][] = $migration::class;
        }
        foreach ($byStart as $key => $names) {
            if (\count($names) > 1) {
                [$process, $from] = explode("\0", $key);
                $report->finding(sprintf('%s: %d migrations start at version %s (%s); none of them runs.', $process, \count($names), $from, implode(', ', $names)));
            }
        }
        $steps = array_values(array_filter($steps, static fn (array $step): bool => 1 === \count($byStart[$step[0]->process() . "\0" . $step[1]])));
        usort($steps, static fn (array $a, array $b): int => ($a[0]->process() <=> $b[0]->process()) ?: $a[1]->compare($b[1]));

        return $steps;
    }

    /**
     * Running instances on the given definitions, with their variables.
     *
     * @param list<string> $definitionIds
     *
     * @return list<array{0: MigratedInstance, 1: string}> instance and its definition id
     */
    private function collect(FlowableClientInterface $client, string $process, array $definitionIds, ?string $instanceId): array
    {
        $instances = [];
        foreach ($definitionIds as $definitionId) {
            $query = ['processDefinitionKey' => $process, 'processDefinitionId' => $definitionId, 'includeProcessVariables' => 'true'];
            if (null !== $instanceId) {
                $query['id'] = $instanceId;
            }
            $rows = Paging::all(static fn (int $start): array => $client->listProcessInstances($query + ['start' => $start, 'size' => self::PAGE_SIZE]));
            foreach ($rows as $row) {
                if ($definitionId !== ($row['processDefinitionId'] ?? null) || !\is_string($row['id'] ?? null) || (null !== $instanceId && $instanceId !== $row['id'])) {
                    continue;
                }
                $variables = [];
                $types = [];
                foreach ((array) ($row['variables'] ?? []) as $variable) {
                    if (\is_array($variable) && \is_string($variable['name'] ?? null)) {
                        $variables[$variable['name']] = $variable['value'] ?? null;
                        $types[$variable['name']] = \is_string($variable['type'] ?? null) ? $variable['type'] : null;
                    }
                }
                $instances[] = [new MigratedInstance($row['id'], (string) ($row['businessKey'] ?? ''), $variables, $types), $definitionId];
            }
        }

        return $instances;
    }

    private function migrate(FlowableClientInterface $client, int $step, string $name, MigrationPlan $plan, string $targetId, MigratedInstance $instance, bool $dryRun, ?string $actor): InstanceResult
    {
        $change = $plan->variableChange($instance->variables(), $instance->types());
        if ([] !== $change['problems']) {
            return $this->result($step, $name, $instance, InstanceOutcome::Skipped, $change['problems']);
        }
        $document = ['toProcessDefinitionId' => $targetId];
        if ([] !== $plan->activityMappings()) {
            $document['activityMappings'] = $plan->activityMappings();
        }
        if ([] !== $change['set']) {
            $document['processInstanceVariables'] = $change['set'];
        }

        try {
            $messages = $client->validateProcessInstanceMigration($instance->processInstanceId, $document);
        } catch (\Throwable $e) {
            $messages = ['validate-migration failed: ' . self::text($e)];
        }
        if ([] !== $messages) {
            return $this->result($step, $name, $instance, InstanceOutcome::Skipped, $messages);
        }
        if ($dryRun) {
            return $this->result($step, $name, $instance, InstanceOutcome::Valid);
        }

        try {
            $this->auditLogger->audited(
                'process.migrate',
                FlowableAuditLogger::VIA_CLI,
                $actor,
                null,
                ['processInstance' => $instance->processInstanceId, 'toProcessDefinition' => $targetId, 'migration' => $name],
                static fn () => $client->migrateProcessInstance($instance->processInstanceId, $document),
            );
        } catch (\Throwable $e) {
            return $this->afterMigrateError($client, $step, $name, $instance, $targetId, $e);
        }

        // From here on the instance is on the target version.
        $problems = $this->followUp($client, $name, $plan, $instance, $change, $change['setTyped'], $actor);

        return $this->result($step, $name, $instance, [] === $problems ? InstanceOutcome::Migrated : InstanceOutcome::Incomplete, [...$problems, ...$change['notes']]);
    }

    private function repair(FlowableClientInterface $client, int $step, string $name, MigrationPlan $plan, MigratedInstance $instance, bool $dryRun, ?string $actor): InstanceResult
    {
        if ($dryRun) {
            return $this->result($step, $name, $instance, InstanceOutcome::Valid, ['on the target version: a real run repeats the follow-up steps']);
        }
        $change = $plan->variableChange($instance->variables(), $instance->types(), repair: true);
        $typed = $change['setTyped'];
        foreach ($change['set'] as $variable => $value) {
            $type = $change['types'][$variable] ?? null;
            $typed[] = null === $type ? ['name' => $variable, 'value' => $value] : ['name' => $variable, 'type' => $type, 'value' => $value];
        }
        $problems = [...$change['problems'], ...$this->followUp($client, $name, $plan, $instance, $change, $typed, $actor)];

        return $this->result($step, $name, $instance, [] === $problems ? InstanceOutcome::Repaired : InstanceOutcome::Incomplete, [...$problems, ...$change['notes']]);
    }

    /**
     * `migrate` threw. A rejection leaves the instance on its source version,
     * but a timeout may hide a migration the engine committed, so the
     * instance is read again: on the target version it is incomplete (its
     * follow-up steps did not run), unreadable it is incomplete as well, since
     * `--instance` handles both cases.
     */
    private function afterMigrateError(FlowableClientInterface $client, int $step, string $name, MigratedInstance $instance, string $targetId, \Throwable $error): InstanceResult
    {
        $message = 'migrate answered with an error: ' . self::text($error);
        try {
            $rows = $client->listProcessInstances(['id' => $instance->processInstanceId]);
            $definitionId = null;
            foreach (\is_array($rows['data'] ?? null) ? $rows['data'] : [] as $row) {
                if (\is_array($row) && ($row['id'] ?? null) === $instance->processInstanceId) {
                    $definitionId = $row['processDefinitionId'] ?? null;
                }
            }
        } catch (\Throwable $e) {
            return $this->result($step, $name, $instance, InstanceOutcome::Incomplete, [$message, 'the instance could not be read again (' . self::text($e) . '): check its version, then run --instance']);
        }
        if ($targetId === $definitionId) {
            return $this->result($step, $name, $instance, InstanceOutcome::Incomplete, [$message, sprintf('but the instance is on the target version: its follow-up steps did not run; run --instance %s', $instance->processInstanceId)]);
        }

        return $this->result($step, $name, $instance, InstanceOutcome::Failed, [$message]);
    }

    /**
     * Typed variables, deletes, hooks. If the typed write fails, nothing
     * after it runs: the old names still carry the values that are missing,
     * and a hook would see variables that are not there.
     *
     * @param array{delete: list<string>, variables: array<string, mixed>, types: array<string, ?string>} $change
     * @param list<array{name: string, type?: string, value: mixed}>                                    $typed
     *
     * @return list<string> problems
     */
    private function followUp(FlowableClientInterface $client, string $name, MigrationPlan $plan, MigratedInstance $instance, array $change, array $typed, ?string $actor): array
    {
        $problems = [];
        $id = $instance->processInstanceId;
        if ([] !== $typed) {
            try {
                $this->auditLogger->audited(
                    'process.variables.set',
                    FlowableAuditLogger::VIA_CLI,
                    $actor,
                    null,
                    ['processInstance' => $id, 'variables' => array_column($typed, 'name'), 'migration' => $name],
                    static fn () => $client->setProcessInstanceVariables($id, $typed),
                );
            } catch (\Throwable $e) {
                return [sprintf('typed variables not written (%s): %s; old names kept, hooks not run', implode(', ', array_column($typed, 'name')), self::text($e))];
            }
        }
        foreach ($change['delete'] as $old) {
            try {
                $this->auditLogger->audited(
                    'process.variable.delete',
                    FlowableAuditLogger::VIA_CLI,
                    $actor,
                    null,
                    ['processInstance' => $id, 'variable' => $old, 'migration' => $name],
                    static fn () => $client->deleteProcessInstanceVariable($id, $old),
                );
            } catch (\Throwable $e) {
                $problems[] = sprintf('old variable %s not deleted: %s', $old, self::text($e));
            }
        }
        $migrated = new MigratedInstance($id, $instance->businessKey, $change['variables'], $change['types']);
        foreach ($plan->hooks() as $index => $hook) {
            try {
                $hook($migrated);
            } catch (\Throwable $e) {
                $problems[] = sprintf('after hook #%d failed: %s', $index + 1, self::text($e));
            }
        }

        return $problems;
    }

    /** @param list<string> $messages */
    private function result(int $step, string $name, MigratedInstance $instance, InstanceOutcome $outcome, array $messages = []): InstanceResult
    {
        return new InstanceResult($step, $name, $instance->processInstanceId, $instance->businessKey, $outcome, $messages);
    }

    private static function text(\Throwable $e): string
    {
        return mb_substr($e->getMessage(), 0, 300);
    }
}
