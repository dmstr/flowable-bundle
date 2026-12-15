<!-- file generated with AI assistance: Claude Code - 2026-07-01 17:10:01 UTC -->

# dmstr/flowable-bundle

[![Packagist](https://img.shields.io/packagist/v/dmstr/flowable-bundle)](https://packagist.org/packages/dmstr/flowable-bundle) [![Tests](https://github.com/dmstr/flowable-bundle/actions/workflows/tests.yml/badge.svg)](https://github.com/dmstr/flowable-bundle/actions/workflows/tests.yml) [![License](https://img.shields.io/packagist/l/dmstr/flowable-bundle)](LICENSE)

Exposes a remote [Flowable](https://www.flowable.com/) REST engine, with its BPMN process engine, DMN decision engine and event registry, as Doctrine-less [API Platform](https://api-platform.com/) pass-through resources under `/api/flowable/*`. The bundle owns no database tables: every request is forwarded to the engine at request time, with the connection taken from an `ApiConfiguration` of type `flowable`. It adds matching `flowable:*` console commands, external worker handlers, opt-in MCP tools, process bundle deployment and the migration of running instances, all guarded by `flowable:*` permission attributes instead of roles.

## Installation

Requirements: PHP >= 8.5, Symfony 7 with SecurityBundle, MonologBundle, ExpressionLanguage and ObjectMapper, API Platform >= 4.3.18 (earlier releases do not enforce `security` on MCP tools), Doctrine ORM 3, [dmstr/api-configuration-bundle](https://github.com/dmstr/api-configuration-bundle) ^0.9, [dmstr/api-platform-utils-bundle](https://github.com/dmstr/api-platform-utils-bundle) ^0.11, [dmstr/openapi-json-schema-bundle](https://github.com/dmstr/openapi-json-schema-bundle) ^0.7, and a reachable `flowable-rest` engine (>= 8.0.0 for the DMN resources). Optional: `ext-pcntl` for a graceful stop of the external worker, `ext-zip` to build `.bar` archives, `symfony/mcp-bundle` to serve the MCP tools.

```bash
composer require dmstr/flowable-bundle
```

Symfony Flex registers the bundle. Without Flex, add it and the bundles it needs to `config/bundles.php` (next to FrameworkBundle, SecurityBundle, DoctrineBundle, DoctrineMigrationsBundle and ApiPlatformBundle):

```php
Symfony\Bundle\MonologBundle\MonologBundle::class => ['all' => true],
Dmstr\ApiPlatformUtils\ApiPlatformUtilsBundle::class => ['all' => true],
Dmstr\OpenApiJsonSchema\OpenApiJsonSchemaBundle::class => ['all' => true],
Dmstr\ApiConfiguration\ApiConfigurationBundle::class => ['all' => true],
Dmstr\Flowable\FlowableBundle::class => ['all' => true],
```

The bundle wires its own services and needs no entry in the application's `services.yaml`; API Platform discovers the resources from the bundle's `src/ApiResource`.

## Configuration

Create an `ApiConfiguration` of type `flowable` (validated against [`schema.json`](schema.json)). `base_url` is the root of the `flowable-rest` web app; the bundle appends `/service`, `/dmn-api` and `/event-registry-api` itself:

```json
{
    "base_url": "http://flowable-rest:8080/flowable-rest",
    "auth_type": "basic",
    "username": "rest-admin",
    "password": "..."
}
```

`auth_type` is `basic` (with `username` and `password`) or `bearer` (with `token`); `verify_ssl` defaults to `true`. `password` and `token` are stored encrypted, which needs the key `CREDENTIALS_ENCRYPTION_KEY` of dmstr/api-platform-utils-bundle. With several active configurations, callers pick one by the first 8 characters of its UUID.

The bundle's own options are optional; the MCP tools stay off until switched on:

```yaml
# config/packages/dmstr_flowable.yaml
dmstr_flowable:
    mcp:
        read: false   # tools with readOnlyHint: true
        write: false  # every other tool
        deploy: false # the deploy tools, in addition to write
    process_bundle:
        marker_resource: deployment-checksum.txt
```

Every operation and MCP tool checks one of 13 permission attributes; the application decides who holds them:

| Permission | Grants |
|---|---|
| `flowable:read` | all read operations, the input schemas, engine jobs |
| `flowable:read_stacktrace` | job stacktraces |
| `flowable:mcp_read` | the 6 read MCP tools |
| `flowable:deploy`, `flowable:deploy_delete` | upload and delete deployments (BPMN, DMN, event registry) |
| `flowable:process_start`, `flowable:process_delete` | start and delete process instances |
| `flowable:task_complete` | complete user tasks |
| `flowable:decision_evaluate`, `flowable:event_send`, `flowable:execution_trigger` | evaluate decisions, send events, trigger executions |
| `flowable:worker`, `flowable:job_execute` | external worker operations, move a timer job |

The application needs a security voter that decides these attributes. Without one, every authenticated request gets 403, administrators included. [docs/permissions.md](docs/permissions.md) describes the voter contract and shows a minimal voter. The full configuration reference is in [docs/configuration.md](docs/configuration.md).

## Usage

```bash
# Start a process by key, then list its open tasks
curl -X POST -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/ld+json" \
  -d '{"processDefinitionKey":"vacationRequest","businessKey":"request:42"}' \
  https://example.com/api/flowable/process_instances
curl -H "Authorization: Bearer $TOKEN" \
  "https://example.com/api/flowable/tasks?processInstanceId=<instance-id>"

# The same from the console; write commands need the acting user
bin/console flowable:health
bin/console flowable:tasks:complete <task-id> -u <user-uuid> --input '{"variables":{"approved":true}}'
```

| Entry point | Purpose |
|---|---|
| `/api/flowable/deployments`, `process_definitions`, `process_instances`, `tasks`, `executions` | the process engine: deploy, start, complete, trigger |
| `/api/flowable/historic_*` | history of process instances, tasks, activities, variables |
| `/api/flowable/dmn_deployments`, `decisions`, `event_deployments`, `event_instances` | DMN engine and event registry |
| `/api/flowable/external_worker_jobs`, `jobs` | external worker jobs, engine jobs and dead letters |
| `GET /api/flowable/{tasks,process_definitions}/{id}/input_schema` | JSON Schema of the task or start form |
| `flowable:*` (29 commands) | console mirror of the operations, plus `flowable:process:deploy`, `:versions`, `:migrate` and `flowable:external-worker:run` |
| 14 MCP tools `flowable_*` | opt-in tools for agents |
| `FlowableClientLocator` | the engine client for application code |

## Features

- Pass-through resources for deployments, definitions, instances, tasks, executions and history, with pagination and filters ([docs/resources.md](docs/resources.md))
- DMN evaluation and event registry, including events sent straight into an inbound channel ([docs/dmn-and-event-registry.md](docs/dmn-and-event-registry.md))
- Runtime form schemas for start and task forms, with business key composition and prefill from process variables ([docs/forms.md](docs/forms.md))
- Optional server-side validation of `complete` and `start` against the form schema (`forms.validate_input`, [docs/forms.md](docs/forms.md#validating-form-input))
- External worker handlers by interface, with a poll loop that stops gracefully ([docs/external-worker.md](docs/external-worker.md))
- Process bundle deployment once per change, with model versions and fingerprints ([docs/process-deployment.md](docs/process-deployment.md))
- Migration of running instances along `ModelMigration` classes, with dry run and repair ([docs/instance-migration.md](docs/instance-migration.md))
- 14 MCP tools behind switches and permissions, with central argument validation ([docs/mcp-tools.md](docs/mcp-tools.md))
- Generic 502/504 messages with a correlation id, and an attempt/success/failure audit trail for every write ([docs/errors-and-audit.md](docs/errors-and-audit.md))
- A console command for every operation ([docs/console-commands.md](docs/console-commands.md))
- Permission attributes instead of roles, declared at a container tag ([docs/permissions.md](docs/permissions.md))
- A PHP client for application code, including the calls that change running instances ([docs/php-client.md](docs/php-client.md))

## Documentation

Detailed documentation: [docs/README.md](docs/README.md). Changes per release: [CHANGELOG.md](CHANGELOG.md).

## License

MIT, see [LICENSE](LICENSE).
