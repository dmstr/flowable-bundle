<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# PHP client

[Documentation index](README.md) · [Package README](../README.md)

Every resource, command, MCP tool and the external worker talk to the engine through `Dmstr\Flowable\Client\FlowableClientInterface`. Application code can use it the same way.

## Getting a client

The client is not a service of its own, because its connection comes from an `ApiConfiguration` chosen per call. Inject `Dmstr\Flowable\Client\FlowableClientLocator` and resolve a client:

```php
use Dmstr\Flowable\Client\FlowableClientLocator;

final class OrderStarter
{
    public function __construct(private readonly FlowableClientLocator $flowable)
    {
    }

    public function start(string $orderId): string
    {
        $client = $this->flowable->resolve(); // or ->resolve('0a1b2c3d')

        $instance = $client->startProcessInstance([
            'processDefinitionKey' => 'orderProcess',
            'businessKey' => 'order:'.$orderId,
        ]);

        return $instance['id'];
    }
}
```

`resolve()` without an argument uses the only active configuration of type `flowable`; with an argument it takes the selector described in [configuration.md](configuration.md#selecting-a-configuration). Clients are cached per configuration for the lifetime of the locator.

The client returns the engine's JSON as arrays: list methods the raw Flowable envelope (`data`, `total`, `start`, `size`, ...), `find*()` methods the resource or `null` when the engine answers 404. Errors are `FlowableApiException`s as described in [errors-and-audit.md](errors-and-audit.md); a call through the client directly writes no audit entry, only the resources, tools, commands and the worker do.

The interface groups the calls by engine: deployments, process definitions and instances, tasks, executions, form data, history, the DMN engine, the event registry, external worker jobs and management jobs. See the docblocks of `FlowableClientInterface` for each method.

## Changing running instances

These calls change a running process instance. They have no HTTP operation and no MCP tool.

| Method | Engine endpoint |
|---|---|
| `validateProcessInstanceMigration($processInstanceId, $document)` | `POST runtime/process-instances/{id}/validate-migration` |
| `migrateProcessInstance($processInstanceId, $document)` | `POST runtime/process-instances/{id}/migrate` |
| `setProcessInstanceVariables($processInstanceId, $variables)` | `PUT runtime/process-instances/{id}/variables` |
| `deleteProcessInstanceVariable($processInstanceId, $name)` | `DELETE runtime/process-instances/{id}/variables/{name}` |
| `updateTask($taskId, $payload)` | `PUT runtime/tasks/{id}` |

```php
$document = [
    'toProcessDefinitionId' => 'order:2:42',
    'activityMappings' => [['fromActivityId' => 'review', 'toActivityId' => 'review_backoffice']],
];

// throws FlowableApiException (502) when the answer is no validation result
// (empty body, not JSON, no `validationMessages` list): never treat that as "can be migrated"
if ($client->validateProcessInstanceMigration($id, $document) === []) {
    $client->migrateProcessInstance($id, $document);
    // types JSON does not carry are lost in processInstanceVariables: write them typed
    $client->setProcessInstanceVariables($id, [
        ['name' => 'dueOn', 'type' => 'date', 'value' => '2026-12-07T00:00:00.000+0000'],
    ]);
}
```

The migration document is the engine's and is passed through unchanged; the client never adds a `preUpgradeScript`. Validation is read-only; an empty list means the instance can be migrated, a non-empty list holds the engine's findings, and an answer without a `validationMessages` list is a `FlowableApiException` with status 502, logged like any bad engine answer (a runner catches it and skips the instance). `setProcessInstanceVariables()` rejects an entry without a `value` key with `\InvalidArgumentException` (an explicit `null` is allowed); invalid ids and variable names for the path throw `BadRequestHttpException`. The migration calls use longer timeouts than the other calls. For migrating many instances along model changes, use the runner described in [instance-migration.md](instance-migration.md) instead of these calls.

See also: [instance-migration.md](instance-migration.md), [errors-and-audit.md](errors-and-audit.md), [configuration.md](configuration.md)
