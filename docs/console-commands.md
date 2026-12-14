<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# Console commands

[Documentation index](README.md) · [Package README](../README.md)

Every REST operation has a matching command, 29 in all; the command names mirror the resource URLs. Ids passed to the commands follow the [id rule](resources.md#ids).

## Common options

| Option | Commands | Meaning |
|---|---|---|
| `--api-configuration`, `-c` | all except `flowable:process:versions` | first 8 characters or the full UUID, lowercase, of an active `flowable` configuration; without it the only active one is used, see [configuration.md](configuration.md#selecting-a-configuration) |
| `--acting-user`, `-u` | write commands | the acting user's UUID, recorded on the audit channel and sent as `startUserId` where a process starts. Required by every write command except `flowable:dmn:rule:execute` (optional there) and the `--dry-run` of `flowable:process:deploy` and `flowable:process:migrate`; a write command without it aborts before anything is sent. |
| `--input`, `-i` / `--input-file`, `-f` | commands with a JSON body | the body as inline JSON or as a file, validated against the same input schema as the HTTP operation |
| `--size`, `-s` | list commands | page size, default `30` |

The commands check no permission; they act with the credentials of the engine connection. The external worker job commands take `--worker-id` instead of `--acting-user`: the engine checks the worker id that holds the lock, and the audit records it as actor.

## Process engine

| Command | Arguments and options | Purpose |
|---|---|---|
| `flowable:health` | | check the engine; prints `status` (`UP`/`DOWN`), `reachable` and the engine info or `detail`; exit code 1 only when the engine is unreachable |
| `flowable:deployments` | `[id]` | list deployments, or show one |
| `flowable:deployments:upload` | `--file`/`-f`, `--name`, `--source`, `--category`, `--tenant`, `-u` | deploy a BPMN, DMN or form resource or a `.bar`/`.zip` |
| `flowable:process-definitions` | `[id]`, `--latest` | list process definitions, or show one |
| `flowable:process-instances` | `[id]` | list process instances, or show one |
| `flowable:process-instances:create` | `-i`/`-f`, `-u` | start a process instance by definition key or id |
| `flowable:tasks` | `[id]` | list tasks, or show one |
| `flowable:tasks:complete` | `<id>`, `-i`/`-f`, `-u` | complete a user task |
| `flowable:executions` | `[id]`, `--process-instance`/`-p`, `--activity-id`/`-a` | list executions, or show one |
| `flowable:executions:trigger` | `<id>`, `-i`/`-f`, `-u` | trigger a waiting execution |
| `flowable:jobs` | `[id]`, `--kind`/`-k` (`async`, `timer`, `suspended`, `deadletter`, `history`; default `async`), `--stacktrace=<id>` | list engine jobs by kind, show one, or print its stacktrace |

## Process bundles and migration

| Command | Arguments and options | Purpose |
|---|---|---|
| `flowable:process:deploy` | `<directory>`, `--name`, `--force`, `--dry-run`, `-u` | deploy a process bundle, only when its models changed, see [process-deployment.md](process-deployment.md) |
| `flowable:process:versions` | `<directory>`, `--update`, `--baseline`/`--no-baseline`, `--amend`, `--date=YYYY-MM-DD`, `--allow-missing-migrations` | check or write the model version file; needs no engine, see [process-deployment.md](process-deployment.md#checking-and-updating-the-file) |
| `flowable:process:migrate` | `--dry-run`, `--instance=<id>`, `-u` | migrate running instances along the `ModelMigration` classes, see [instance-migration.md](instance-migration.md) |

## DMN engine and event registry

| Command | Arguments and options | Purpose |
|---|---|---|
| `flowable:dmn:deployments` | `[id]` | list DMN deployments, or show one |
| `flowable:dmn:deployments:upload` | `--file`/`-f`, `--name`, `--category`, `--tenant`, `-u` | deploy a `.dmn` or `.bar`/`.zip` to the DMN engine |
| `flowable:dmn:decisions` | `[id]`, `--latest`/`-l` | list decisions, or show one |
| `flowable:dmn:rule:execute` | `-i`/`-f`, `-u` (optional) | evaluate a decision by key |
| `flowable:events:deployments` | `[id]` | list event registry deployments, or show one |
| `flowable:events:deployments:upload` | `--file`/`-f`, `--name`, `--category`, `--tenant`, `-u` | deploy one `.event` or `.channel` file |
| `flowable:events:definitions` | `[id]`, `--latest`/`-l` | list event definitions, or show one |
| `flowable:events:channels` | `[id]`, `--latest`/`-l`, `--inbound`, `--outbound` | list channel definitions, or show one |
| `flowable:events:instances:create` | `-i`/`-f`, `-u` | send an event to an inbound channel |

## External worker

| Command | Arguments and options | Purpose |
|---|---|---|
| `flowable:external-worker:run` | `--topic`/`-t` (repeatable), `--worker-id`, `--lock-duration`, `--batch`/`-b`, `--max-jobs`, `--time-limit`, `--once`, `--sleep` | the poll loop, see [external-worker.md](external-worker.md#running-the-poll-loop) |
| `flowable:external-worker-jobs` | `[id]`, `--unlocked`, `--with-exception`, `--process-instance` | list external worker jobs, or show one |
| `flowable:external-worker:complete` | `<id>`, `--worker-id`, `-i`/`-f` | report an acquired job as done |
| `flowable:external-worker:fail` | `<id>`, `--worker-id`, `-i`/`-f` | report an acquired job as failed (spends a retry) |
| `flowable:external-worker:bpmn-error` | `<id>`, `--worker-id`, `--error-code`, `-i`/`-f` | raise a BPMN error from an acquired job |
| `flowable:external-worker:unacquire` | `[id]`, `--worker-id`, `--all`, `--tenant-id`, `-i`/`-f` | release the lock on one job, or with `--all` on every job of the worker |

## Examples

```bash
# Is the engine reachable?
bin/console flowable:health

# Start a process and complete its first task
bin/console flowable:process-instances:create -u <user-uuid> \
  --input '{"processDefinitionKey":"vacationRequest","businessKey":"request:42"}'
bin/console flowable:tasks --size=5
bin/console flowable:tasks:complete <task-id> -u <user-uuid> \
  --input '{"variables":{"vacationApproved":"true"}}'

# Dead-letter jobs and the stacktrace of one
bin/console flowable:jobs --kind=deadletter
bin/console flowable:jobs --kind=deadletter --stacktrace=<job-id>
```

See also: [resources.md](resources.md), [errors-and-audit.md](errors-and-audit.md#audit), [external-worker.md](external-worker.md)
