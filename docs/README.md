<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# Documentation

[Package README](../README.md)

| File | Content |
|---|---|
| [configuration.md](configuration.md) | Engine connection (`ApiConfiguration` of type `flowable`), selector, bundle config tree, container parameters |
| [permissions.md](permissions.md) | The 13 permission attributes, the container tag, writing a voter, discovery documents per caller |
| [resources.md](resources.md) | API resources: routes, pagination, filters, the id rule, uploads, custom actions |
| [errors-and-audit.md](errors-and-audit.md) | Error mapping, correlation id, the audit entries on the `flowable` channel |
| [console-commands.md](console-commands.md) | All 29 `flowable:*` commands with arguments and options |
| [mcp-tools.md](mcp-tools.md) | The 14 MCP tools: switches, permissions, results, arguments, inline files, rate limiting |
| [forms.md](forms.md) | Start and task form schemas, form sources, form extensions |
| [start-form-business-key.md](start-form-business-key.md) | The `x-businessKey` start-form extension |
| [task-form-prefill.md](task-form-prefill.md) | The `x-process-data-var` task-form extension |
| [dmn-and-event-registry.md](dmn-and-event-registry.md) | Decision tables and evaluation, event and channel definitions, sending events |
| [external-worker.md](external-worker.md) | External worker handlers, the poll loop, graceful shutdown |
| [process-deployment.md](process-deployment.md) | Deploying a process bundle directory, the model version file |
| [instance-migration.md](instance-migration.md) | Migrating running instances along model migrations |
| [php-client.md](php-client.md) | Using `FlowableClientInterface` from application code |
| [tenant-and-user.md](tenant-and-user.md) | Acting user, tenant id, the recommended deployment model |
| [walkthrough-vacation-request.md](walkthrough-vacation-request.md) | End-to-end walkthrough of a human-task process in an admin UI |
| [upgrading.md](upgrading.md) | Upgrade steps for breaking releases |
| [development.md](development.md) | Running the tests |

Where to start: [configuration.md](configuration.md) for the engine connection, then [permissions.md](permissions.md), because without a voter every request is denied.
