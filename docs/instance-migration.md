<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# Migrating running instances

[Documentation index](README.md) · [Package README](../README.md)

When a process model changes, running instances stay on the old definition. The application describes each model change as a `ModelMigration` class with only the rules; `flowable:process:migrate` does the rest. The versions a migration moves between come from the [model version file](process-deployment.md#model-version-file) of the process bundle.

## Writing a migration

```php
use Dmstr\Flowable\Migration\MigrationPlan;
use Dmstr\Flowable\Migration\ModelMigration;

final class OrderProcess20261210 implements ModelMigration
{
    public function process(): string { return 'orderProcess'; }
    public function from(): string { return 'initial'; }
    public function to(): string { return '2026-12-10.1'; }

    public function plan(MigrationPlan $plan): void
    {
        $plan
            ->activity('review', 'reviewBackoffice', ['newFormKey' => 'reviewForm'])
            ->rename('result', 'reviewResult')
            ->convert('reviewResult', ['nb' => 'notAssessable'])
            ->after(fn ($instance) => $this->backfill($instance)); // must be idempotent
    }
}
```

The class is found by autoconfiguration (the interface carries the tag). Rules:

- Only deviations are listed: an activity with the same id maps itself.
- `activity()` accepts the per-mapping options of the Flowable migration document (`newAssignee`, `newFormKey`, ...); anything else, a script in particular, is rejected.
- `convert()` takes a value map or a closure.
- When the new name of a rename already exists, its value stays, only the old name is deleted, and the report notes it.
- A `serializable` or `binary` variable cannot be renamed or converted (the instance list carries no value for it); an instance with such a variable is skipped.
- Hooks see the instance after the migration: renamed, converted, old names gone.
- Two migrations of one process from the same version are a finding, and neither runs.

The source of a step is every definition of its `from` version, the target is the newest definition of its `to` version. Steps run ordered by process and version, so a chain runs in one pass.

## Running it

```bash
bin/console flowable:process:migrate --dry-run                    # validate every affected instance, list each finding, write nothing
bin/console flowable:process:migrate -u <uuid>                    # migrate every instance that works, report the rest
bin/console flowable:process:migrate -u <uuid> --instance <id>    # only this instance; on a target version: repeat its follow-up steps
```

Per instance a real run calls `validate-migration`, then `migrate` (definition, activity mappings, variables whose type JSON carries), then writes the other variables with their type, deletes renamed names and runs the `after` hooks. One problem does not stop the run. Each instance ends as:

| Outcome | Meaning | Next |
|---|---|---|
| `migrated` | done | |
| `repaired` | `--instance` on a target version: follow-up steps repeated | |
| `skipped` | `validate-migration` reported a finding, or the plan cannot move a variable; nothing written | fix the migration, run again |
| `failed` | `migrate` rejected and the instance is still on its source version | fix the cause, run again |
| `incomplete` | on the target version, a follow-up step failed or did not run | fix the cause, `--instance <id>` |

When `migrate` answers with an error, the runner reads the instance again: a timeout may hide a migration the engine committed. If it is on the target version, or cannot be read, it is `incomplete`. If the typed write fails, the old names are kept and the hooks do not run.

A clean dry run does not guarantee a clean run: `validate-migration` misses failures that only occur while migrating (for example an expression in a user task's `<documentation>` that the instance cannot resolve). The exit code is 1 whenever an instance is not migrated cleanly or a step has a finding. A real run requires `--acting-user` (`-u`), like every write command; it goes into the audit entries `process.migrate`, `process.variables.set` and `process.variable.delete` (via `cli`).

## Repair

`--instance <id>` on an instance that is on the target version of a step repeats that step's follow-up steps: renames whose old name still exists, the typed write, the deletes and the hooks, so hooks must be idempotent. A conversion of a value that was not renamed is not repeated, since the runner cannot tell whether it already ran; if its value needed the typed write (a type JSON does not carry, such as `date`, `json` or `long`) and the conversion would still change it, the instance stays `incomplete` with a note to check the value by hand.

If the version is also the source of a later step, the repair runs first and the later step then migrates the instance onward; a repair that ends `incomplete` stops it there. The runner cannot tell an instance that is regularly on that version from one a run left incomplete, so the hooks may run once more than needed.

## Extension points

`Dmstr\Flowable\Migration\MigrationSource` (default: the tagged `ModelMigration` classes) and `Dmstr\Flowable\Migration\ModelVersionResolver` (default: the version file) are interfaces an application can replace with its own service.

See also: [process-deployment.md](process-deployment.md), [php-client.md](php-client.md#changing-running-instances), [console-commands.md](console-commands.md)
