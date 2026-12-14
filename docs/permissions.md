<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# Permissions

[Documentation index](README.md) · [Package README](../README.md)

The bundle checks no role names. Every HTTP operation and every one of the 14 MCP tools checks its own permission attribute with `is_granted('<permission>')` and subject `null`. Which roles or users hold a permission is decided by the application, so the bundle ships no default.

| Permission | Constant on `Dmstr\Flowable\Security\FlowablePermissions` | Operations |
|---|---|---|
| `flowable:read` | `READ` | all read operations of the engine resources, the two input-schema operations (`/process_definitions/{id}/input_schema`, `/tasks/{id}/input_schema`) and `GET /jobs` with any `kind` |
| `flowable:read_stacktrace` | `READ_STACKTRACE` | `GET /jobs/{id}/stacktrace` |
| `flowable:mcp_read` | `MCP_READ` | the 6 read MCP tools, including `flowable_system_list_deadletter_jobs` |
| `flowable:deploy` | `DEPLOY` | the three upload operations (`/deployments/upload`, `/dmn_deployments/upload`, `/event_deployments/upload`) and the tools `flowable_deploy_bundle` and `flowable_dmn_deploy` |
| `flowable:deploy_delete` | `DEPLOY_DELETE` | `DELETE /deployments/{id}`, `/dmn_deployments/{id}`, `/event_deployments/{id}` |
| `flowable:decision_evaluate` | `DECISION_EVALUATE` | `POST /decisions/execute` and `flowable_dmn_evaluate` |
| `flowable:process_start` | `PROCESS_START` | `POST /process_definitions/{id}/start`, `POST /process_instances` and `flowable_start_process` |
| `flowable:process_delete` | `PROCESS_DELETE` | `DELETE /process_instances/{id}` |
| `flowable:task_complete` | `TASK_COMPLETE` | `POST /tasks/{id}/complete` and `flowable_complete_task` |
| `flowable:event_send` | `EVENT_SEND` | `POST /event_instances` and `flowable_events_send` |
| `flowable:execution_trigger` | `EXECUTION_TRIGGER` | `POST /executions/{id}/trigger` and `flowable_system_trigger_execution` |
| `flowable:worker` | `WORKER` | the five external worker operations (`acquire`, `complete`, `fail`, `bpmnError`, `unacquire` under `/external_worker_jobs`) |
| `flowable:job_execute` | `JOB_EXECUTE` | `flowable_system_execute_timer_job` |

`FlowablePermissions::all()` returns the 13 values. The MCP switches `dmstr_flowable.mcp.read` / `mcp.write` / `mcp.deploy` are independent of the permissions: a tool needs its switch and its permission, see [mcp-tools.md](mcp-tools.md#switches). The console commands check no permission; whoever runs `bin/console` has the rights of the engine connection.

The bundle requires Symfony SecurityBundle: without it API Platform ignores the `security` expressions and the resources would be open to anyone.

## The voter contract

The bundle declares its permission strings via the container tag `za7_core.permission` (attribute `permission`) on the carrier service `FlowablePermissions`, 13 tags in all. A platform bundle can collect this tag and map the permissions to roles in its configuration. The tag is a plain string, so the bundle depends on no such package: without a collector the tag has no effect. For example, a voter configured under `za7_core.permissions` takes:

```yaml
za7_core:
    permissions:
        flowable:read: [ROLE_ADMIN]
        flowable:read_stacktrace: [ROLE_ADMIN]
        flowable:mcp_read: [ROLE_ADMIN]
        flowable:deploy: [ROLE_ADMIN]
        flowable:deploy_delete: [ROLE_ADMIN]
        flowable:decision_evaluate: [ROLE_ADMIN]
        flowable:process_start: [ROLE_ADMIN]
        flowable:process_delete: [ROLE_ADMIN]
        flowable:task_complete: [ROLE_ADMIN]
        flowable:event_send: [ROLE_ADMIN]
        flowable:execution_trigger: [ROLE_ADMIN]
        flowable:worker: [ROLE_ADMIN]
        flowable:job_execute: [ROLE_ADMIN]
```

Without any voter that supports the attributes, all access is denied: 403 for authenticated requests, administrators included, and 401 or a login redirect for anonymous ones. This is deliberate: a missing voter fails closed.

## A minimal voter

Without such a platform bundle, the smallest voter grants all permissions to one role:

```php
<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, mixed> */
final class FlowableVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return str_starts_with($attribute, 'flowable:');
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return \in_array('ROLE_ADMIN', $token->getRoleNames(), true);
    }
}
```

With autoconfiguration the voter is registered automatically. `getRoleNames()` does not resolve the role hierarchy; inject `RoleHierarchyInterface` if a parent role should grant the permissions too. To give a second role read access only, return `true` for `flowable:read` when the token has that role.

## Discovery documents per caller

The permissions also decide what a caller sees in the discovery documents. The discovery filter of [dmstr/api-platform-utils-bundle](https://github.com/dmstr/api-platform-utils-bundle), on by default, lists an operation of the bundle in the OpenAPI document, the Hydra documentation (`/api/docs.jsonld`) and the entrypoint (`/api`) only for a caller holding its permission (and allowed by the application's `access_control` rule for its path), so these documents are per caller and are read after login. The filter requires `api_platform.serializer.hydra_prefix: true` in the application; without it `/api/docs.jsonld` has no classes. `dmstr_api_platform_utils.discovery.filter_operations_by_security: false` turns the filter off.

See also: [mcp-tools.md](mcp-tools.md), [resources.md](resources.md), [upgrading.md](upgrading.md)
