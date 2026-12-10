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

    /**
     * Types a JSON value in `processInstanceVariables` keeps unchanged. Not
     * `long`: a small number would come back as `integer`.
     */
    private const array JSON_TYPES = ['string', 'integer', 'double', 'boolean'];

    /**
     * Types whose value the instance list does not carry (only a `valueUrl`),
     * so a rename or conversion would write `null` and lose the data.
     */
    private const array UNMOVABLE_TYPES = ['serializable', 'binary'];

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
     * - `setTyped`: every other value (`date`, `json`, `long`, ...) and every
     *   array, written with its type right after `migrate`. Through the
     *   migration document a date would become a `string` and an array
     *   `serializable`.
     * - `delete`: old names of renamed variables.
     * - `variables`, `types`: the variables after the change, as the `after`
     *   hooks see them.
     * - `problems`: what this plan cannot do for the instance. A rename or
     *   conversion of a `serializable` or `binary` variable is left out (the
     *   instance list carries no value for it); the runner skips the instance.
     * - `notes`: what the change did differently from the plan without losing
     *   data, such as a rename whose new name already exists.
     *
     * A set value keeps the type of its source (for a rename the type of the
     * old name); an array is always `json`. When the new name of a rename
     * already exists, its value stays and only the old name is deleted.
     *
     * With $repair the instance is already on the target version: renames
     * whose old name still exists are applied again (with the conversions of
     * their new name). A conversion of a value that was not renamed is not
     * repeated, since it cannot tell whether it already ran; if its value
     * would have been written after `migrate` (a type JSON does not carry)
     * and the conversion would still change it, that write may have failed,
     * which is reported as a problem.
     *
     * @param array<string, mixed>   $variables before
     * @param array<string, ?string> $types     before, name => engine type
     *
     * @return array{set: array<string, mixed>, setTyped: list<array{name: string, type: string, value: mixed}>, delete: list<string>, variables: array<string, mixed>, types: array<string, ?string>, problems: list<string>, notes: list<string>}
     */
    public function variableChange(array $variables, array $types = [], bool $repair = false): array
    {
        $after = $variables;
        $source = array_combine(array_keys($variables), array_keys($variables));
        $renamed = [];
        $delete = [];
        $problems = [];
        $notes = [];
        foreach ($this->renames as [$old, $new]) {
            if (!\array_key_exists($old, $after)) {
                continue;
            }
            if (\in_array($types[$source[$old]] ?? null, self::UNMOVABLE_TYPES, true)) {
                $problems[] = sprintf('%s cannot be renamed to %s: its type %s carries no value in the instance list.', $old, $new, $types[$source[$old]]);
                continue;
            }
            if (!\array_key_exists($new, $after)) {
                $after[$new] = $after[$old];
                $source[$new] = $source[$old];
                $renamed[$new] = true;
            } else {
                $notes[] = sprintf('%s and %s both existed: %s kept its value, %s was deleted.', $old, $new, $new, $old);
            }
            unset($after[$old], $source[$old]);
            $delete[] = $old;
        }
        foreach ($this->conversions as [$name, $conversion]) {
            if (!\array_key_exists($name, $after)) {
                continue;
            }
            $type = $types[$source[$name]] ?? null;
            if (\in_array($type, self::UNMOVABLE_TYPES, true)) {
                $problems[] = sprintf('%s cannot be converted: its type %s carries no value in the instance list.', $name, $type);
                continue;
            }
            if ($repair && !isset($renamed[$name])) {
                if (!self::carriedByJson($after[$name], $type) && $conversion($after[$name]) !== $after[$name]) {
                    $problems[] = sprintf('%s (type %s): its conversion cannot be repeated and may be missing; check its value by hand.', $name, $type);
                }
                continue;
            }
            $after[$name] = $conversion($after[$name]);
        }

        $set = [];
        $setTyped = [];
        $afterTypes = [];
        foreach ($after as $name => $value) {
            $type = \is_array($value) ? 'json' : ($types[$source[$name]] ?? null);
            $afterTypes[$name] = $type;
            if (\array_key_exists($name, $variables) && $variables[$name] === $value) {
                continue;
            }
            if (self::carriedByJson($value, $type)) {
                $set[$name] = $value;
            } else {
                $setTyped[] = ['name' => $name, 'type' => (string) $type, 'value' => $value];
            }
        }

        return ['set' => $set, 'setTyped' => $setTyped, 'delete' => $delete, 'variables' => $after, 'types' => $afterTypes, 'problems' => $problems, 'notes' => $notes];
    }

    private static function carriedByJson(mixed $value, ?string $type): bool
    {
        return !\is_array($value) && (null === $type || null === $value || \in_array($type, self::JSON_TYPES, true));
    }
}
