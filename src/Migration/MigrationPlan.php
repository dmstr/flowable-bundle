<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

/**
 * The rules of one {@see ModelMigration}, collected through a fluent API.
 *
 * Only deviations are listed: an activity with the same id in both versions
 * maps itself.
 *
 * The data parts (activity mappings, renames, value maps) are plain data, so
 * a later migration source can read them from a file. A closure conversion
 * and the `after` hooks are PHP only.
 */
final class MigrationPlan
{
    /**
     * Per-mapping options of the Flowable migration document. Anything else,
     * in particular any script, is rejected.
     */
    private const array ACTIVITY_OPTIONS = [
        'newAssignee', 'newOwner', 'newCandidateUsers', 'newCandidateGroups', 'newName',
        'newDueDate', 'newPriority', 'newCategory', 'newFormKey', 'localVariables',
        'inSubProcessOfCallActivityId', 'inParentProcessOfCallActivityId',
    ];

    /** Types a JSON value in `processInstanceVariables` keeps unchanged. */
    private const array JSON_TYPES = ['string', 'integer', 'long', 'double', 'boolean'];

    /** @var array<string, array{toActivityId: string, options: array<string, mixed>}> */
    private array $activities = [];

    /** @var list<array{0: string, 1: string}> */
    private array $renames = [];

    /** @var list<array{0: string, 1: \Closure(mixed): mixed}> */
    private array $conversions = [];

    /** @var list<\Closure(MigratedInstance): void> */
    private array $hooks = [];

    /**
     * @param array<string, mixed> $options per-mapping options of the migration document, e.g. `['newFormKey' => 'reviewForm']`
     */
    public function activity(string $from, string $to, array $options = []): self
    {
        if ('' === $from || '' === $to) {
            throw new \InvalidArgumentException('An activity mapping needs a source and a target activity id.');
        }
        $unknown = array_diff(array_keys($options), self::ACTIVITY_OPTIONS);
        if ([] !== $unknown) {
            throw new \InvalidArgumentException(sprintf('Unknown activity mapping option(s): %s. Allowed: %s.', implode(', ', $unknown), implode(', ', self::ACTIVITY_OPTIONS)));
        }
        $this->activities[$from] = ['toActivityId' => $to, 'options' => $options];

        return $this;
    }

    /** The engine keeps the old name of a renamed variable; the runner deletes it. */
    public function rename(string $old, string $new): self
    {
        if ('' === $old || '' === $new || $old === $new) {
            throw new \InvalidArgumentException(sprintf('Cannot rename variable "%s" to "%s".', $old, $new));
        }
        $this->renames[] = [$old, $new];

        return $this;
    }

    /**
     * Converts a value, after the renames. Either a value map (old value =>
     * new value; a value not in the map stays) or a closure.
     *
     * @param array<array-key, mixed>|callable(mixed): mixed $conversion
     */
    public function convert(string $name, array|callable $conversion): self
    {
        if (\is_array($conversion)) {
            $map = $conversion;
            $conversion = static fn (mixed $value): mixed => (\is_string($value) || \is_int($value)) && \array_key_exists($value, $map) ? $map[$value] : $value;
        }
        $this->conversions[] = [$name, $conversion(...)];

        return $this;
    }

    /**
     * Runs per instance after the migration, e.g. a backfill in the
     * application's database. It must be idempotent: `--instance` runs it
     * again for an incomplete instance. A failure here leaves the instance
     * on the new version and is reported as incomplete.
     *
     * @param callable(MigratedInstance): void $hook
     */
    public function after(callable $hook): self
    {
        $this->hooks[] = $hook(...);

        return $this;
    }

    /**
     * The `activityMappings` of the migration document.
     *
     * @return list<array<string, mixed>>
     */
    public function activityMappings(): array
    {
        $mappings = [];
        foreach ($this->activities as $from => $mapping) {
            $mappings[] = ['fromActivityId' => $from, 'toActivityId' => $mapping['toActivityId']] + $mapping['options'];
        }

        return $mappings;
    }

    /** @return list<\Closure(MigratedInstance): void> */
    public function hooks(): array
    {
        return $this->hooks;
    }

    /**
     * What changes in the variables of ONE instance:
     *
     * - `set`: values whose type JSON carries; the engine writes them during
     *   `migrate` (`processInstanceVariables`).
     * - `setTyped`: every other value (`date`, `json`, ...) and every array,
     *   written with its type right after `migrate`. Through the migration
     *   document a date would become a `string` and an array `serializable`.
     * - `delete`: old names of renamed variables.
     *
     * A set value keeps the type of its source (for a rename the type of the
     * old name); an array is always `json`.
     *
     * With $repair the instance is already on the target version: only
     * renames whose old name still exists are applied again (with the
     * conversions of their new name), since a conversion of a value that
     * was not renamed cannot tell whether it already ran.
     *
     * @param array<string, mixed>   $variables before
     * @param array<string, ?string> $types     before, name => engine type
     *
     * @return array{set: array<string, mixed>, setTyped: list<array{name: string, type: string, value: mixed}>, delete: list<string>}
     */
    public function variableChange(array $variables, array $types = [], bool $repair = false): array
    {
        $after = $variables;
        $source = array_combine(array_keys($variables), array_keys($variables));
        $renamed = [];
        $delete = [];
        foreach ($this->renames as [$old, $new]) {
            if (\array_key_exists($old, $after)) {
                $after[$new] = $after[$old];
                $source[$new] = $source[$old];
                unset($after[$old], $source[$old]);
                $renamed[$new] = true;
                $delete[] = $old;
            }
        }
        foreach ($this->conversions as [$name, $conversion]) {
            if (\array_key_exists($name, $after) && (!$repair || isset($renamed[$name]))) {
                $after[$name] = $conversion($after[$name]);
            }
        }

        $set = [];
        $setTyped = [];
        foreach ($after as $name => $value) {
            if (\array_key_exists($name, $variables) && $variables[$name] === $value) {
                continue;
            }
            $type = \is_array($value) ? 'json' : ($types[$source[$name]] ?? null);
            if (null === $type || null === $value || \in_array($type, self::JSON_TYPES, true)) {
                $set[$name] = $value;
            } else {
                $setTyped[] = ['name' => $name, 'type' => $type, 'value' => $value];
            }
        }

        return ['set' => $set, 'setTyped' => $setTyped, 'delete' => $delete];
    }
}
