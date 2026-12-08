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
 * (validation finding, nothing written), failed (`migrate` rejected, the
 * instance stays on its source version) or incomplete (`migrate` succeeded,
 * a follow-up step failed). An instance that ends incomplete is not taken
 * into a later step of the same run.
 *
 * With an instance id only that instance is processed. If it is already on
 * the target version of a step, the follow-up steps of that step run again
 * (repair): renames whose old name still exists, then the hooks.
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

            $targets = array_values(array_filter($definitions[$process], static fn (ProcessDefinitionVersion $d): bool => $d->modelVersion->equals($to)));
            if ([] === $targets) {
                $report->finding(sprintf('%s: target version %s of %s is not deployed.', $name, $to, $process));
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
            $sourceIds = array_values(array_map(static fn (ProcessDefinitionVersion $d): string => $d->id, array_filter($definitions[$process], static fn (ProcessDefinitionVersion $d): bool => $d->modelVersion->equals($from))));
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
            return $this->result($step, $name, $instance, InstanceOutcome::Failed, ['migrate rejected: ' . self::text($e)]);
        }

        // From here on the instance is on the target version.
        $problems = $this->followUp($client, $name, $plan, $instance, $change['setTyped'], $change['delete'], $actor);

        return $this->result($step, $name, $instance, [] === $problems ? InstanceOutcome::Migrated : InstanceOutcome::Incomplete, $problems);
    }

    private function repair(FlowableClientInterface $client, int $step, string $name, MigrationPlan $plan, MigratedInstance $instance, bool $dryRun, ?string $actor): InstanceResult
    {
        if ($dryRun) {
            return $this->result($step, $name, $instance, InstanceOutcome::Valid, ['on the target version: a real run repeats the follow-up steps']);
        }
        $change = $plan->variableChange($instance->variables(), $instance->types(), repair: true);
        $typed = $change['setTyped'];
        foreach ($change['set'] as $variable => $value) {
            $type = $instance->types()[$variable] ?? null;
            $typed[] = null === $type ? ['name' => $variable, 'value' => $value] : ['name' => $variable, 'type' => $type, 'value' => $value];
        }
        $problems = $this->followUp($client, $name, $plan, $instance, $typed, $change['delete'], $actor);

        return $this->result($step, $name, $instance, [] === $problems ? InstanceOutcome::Repaired : InstanceOutcome::Incomplete, $problems);
    }

    /**
     * Typed variables, deletes, hooks. If the typed write fails the old names
     * stay: they still carry the values that are missing.
     *
     * @param list<array{name: string, type?: string, value: mixed}> $typed
     * @param list<string>                                           $delete
     *
     * @return list<string> problems
     */
    private function followUp(FlowableClientInterface $client, string $name, MigrationPlan $plan, MigratedInstance $instance, array $typed, array $delete, ?string $actor): array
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
                $problems[] = sprintf('typed variables not written (%s): %s; old names kept', implode(', ', array_column($typed, 'name')), self::text($e));
                $delete = [];
            }
        }
        foreach ($delete as $old) {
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
        foreach ($plan->hooks() as $index => $hook) {
            try {
                $hook($instance);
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
