<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# Process bundle deployment and model versions

[Documentation index](README.md) · [Package README](../README.md)

A process bundle is a directory with the models of one application: BPMN, form schemas, DMN tables, event and channel definitions, plus an optional model version file. `flowable:process:deploy` deploys it into the engine on every release, and `flowable:process:versions` keeps its version file honest.

## Deploying a bundle

```bash
bin/console flowable:process:deploy <dir> --acting-user=<uuid> [--name=<deployment name>] [--force] [--dry-run]
```

A bundle directory is flat or split into `bpmn/`, `dmn/` and `event-registry/`. BPMN and form schemas (`*.bpmn20.xml`, `*.schema.json`) go as one flat `.bar`, so a form schema resolves from the deployment of its BPMN; each `*.dmn` goes to the DMN repository, each `*.event` and `*.channel` to the event registry, because the engine does not register them from a `.bar`. The `.bar` goes last. Building it needs the PHP `zip` extension.

Use `--name` when more than one bundle deploys to the same engine. The name defaults to the directory's basename, and the checksum is compared with the newest deployment of that name, so two bundles mounted at e.g. `/config` would compare against each other. The archive file name is derived from it (`BarArchive::fileName()`).

The command is made to run on every release. A checksum over all model files travels in the `.bar` (the file named by `dmstr_flowable.process_bundle.marker_resource`, default `deployment-checksum.txt`); when the newest deployment of that name has the same checksum, nothing is deployed, so unchanged models create no new definition version. A deployment without the checksum counts as changed. `--force` deploys anyway, `--dry-run` lists what would be deployed without contacting the engine. When the bundle has a version file that does not match its models, nothing is deployed. The deploy command checks fingerprints only, not missing migrations: run `flowable:process:versions <dir>` in CI before the deploy for that.

The engine answers an upload only when it has parsed and stored the deployment. The client waits up to 30 seconds for that answer and 60 seconds in total, longer than for its other calls, because the first upload to a freshly started engine is slow.

Every upload is audited (`deployment.upload`, `dmn.deployment.upload`, `event_deployment.upload`, via `cli`), see [errors-and-audit.md](errors-and-audit.md#audit).

### Generated resources

A `Dmstr\Flowable\Deployment\GeneratedResourceProvider` (autoconfigured) adds content built at deploy time, e.g. a snapshot of application data a form schema refers to. It returns `GeneratedResource`s with optional notes and warnings for the command output. The content counts towards the checksum, so it must be deterministic. A model file (`*.bpmn20.xml`, `*.bpmn`, `*.dmn`, `*.cmmn`) cannot be a generated resource: it would be deployed without a fingerprint.

## Model version file

`model-versions.json` lies in the root of a process bundle directory, is committed with the BPMN and travels in every `.bar`:

```json
{
    "orderProcess": { "version": "2026-12-10.1", "previous": "initial", "sha256": "9f2c…" }
}
```

- `version` is a model version, not a Flowable definition version: a date plus a running number that is always present (`2026-12-10.1`, a second change that day `2026-12-10.2`), compared by date, then by number. A deployment without the file, or without an entry for the process, has the version `initial`.
- `previous` is the version the last change replaced.
- `sha256` is a fingerprint of what the engine executes: the `<process>` element plus the definitions it references at `<definitions>` level (`<message>`, `<signal>`, `<error>`, `<escalation>`, `<itemDefinition>`), in exclusive canonical form without comments and whitespace-only text. Diagram layout, `<collaboration>`, unused namespace declarations and indentation do not count; each process of a file has its own fingerprint.

## Checking and updating the file

```bash
bin/console flowable:process:versions <dir>                         # check, exit 1 on any finding
bin/console flowable:process:versions <dir> --update                # after a model change: count the changed processes up
bin/console flowable:process:versions <dir> --update --baseline     # first file, processes already deployed: they stay "initial"
bin/console flowable:process:versions <dir> --update --no-baseline  # first file, processes never deployed: dated versions
```

Findings: a model changed without a new version, a process missing from the file or no longer in any BPMN, and a process whose last change has no `ModelMigration` from `previous` to `version`; without it its running instances stay on the old model. `--allow-missing-migrations` reports the last kind as a warning, for applications that let old instances finish. `--date=YYYY-MM-DD` sets the day of the change (default: today). The command works on files only and needs no engine, so it fits into CI.

**One version per change.** Commit the file with the model change. `--update` compares the file with the one in git `HEAD`: a process whose version is not in `HEAD` yet was already counted up for this change, so a further edit before the commit keeps that version and only refreshes the fingerprint. Counting up twice would put a version into the chain that no deployment ever carries, and the instances on the version before it could not be migrated. Outside a git checkout, or when git refuses the repository (e.g. "dubious ownership" in a container), every run counts up and the command says so; `--amend` then keeps the versions of changed processes. `initial` is never kept: it names the model deployed before the file existed.

**A new process needs a choice.** Without a file, or when a process is new to it, `--update` requires `--baseline` or `--no-baseline`. With the wrong one, the first change of an already deployed process asks for no migration, and its instances stay behind unnoticed.

See also: [instance-migration.md](instance-migration.md), [console-commands.md](console-commands.md), [dmn-and-event-registry.md](dmn-and-event-registry.md), [forms.md](forms.md)
