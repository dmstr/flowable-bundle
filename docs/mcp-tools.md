<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# MCP tools

[Documentation index](README.md) · [Package README](../README.md)

The bundle declares 14 [MCP](https://modelcontextprotocol.io/) tools as API Platform `McpTool` entries on its resources. API Platform serves them when its MCP support is installed and enabled; the packages are suggested, not required:

- `symfony/mcp-bundle` serves the tools;
- `mcp/sdk` is the MCP server runtime it runs on.

> **Warning:** tool results contain engine data that users or external systems wrote (variables, task descriptions, exception messages). Treat it as untrusted input to the model, and do not give an agent that reads such data the write or deploy tools without a human confirming each call.

## Switches

Nothing is exposed until the switches `dmstr_flowable.mcp.read` / `mcp.write` / `mcp.deploy` are turned on (see [configuration.md](configuration.md#bundle-configuration)). A tool needs its switch and its permission: the switch decides whether the tool exists, the permission whether the caller may use it (see [permissions.md](permissions.md)).

- A tool whose annotations declare `readOnlyHint: true` is kept only when `mcp.read` is on; every other tool counts as writing and is kept only when `mcp.write` is on.
- The deploy tools `flowable_deploy_bundle` and `flowable_dmn_deploy` need `mcp.deploy` on top of `mcp.write`: a deployed BPMN or DMN definition is code the engine runs (script, shell and HTTP tasks, expressions), so an agent that can deploy and start processes can execute code on the engine.
- A switched-off tool is removed from API Platform's resource metadata, so it is neither listed nor callable.
- MCP resources (`McpResource` entries) of the bundle's API resources are read-only and follow `mcp.read`; the bundle declares none yet.
- Tools and resources of other bundles and of the application are not touched.

The read tools have their own permission, `flowable:mcp_read`, separate from `flowable:read` of the HTTP read operations, because tool results go to a language model and the engine has no per-user access check on tasks, variables and history.

## The tools

| Tool | Switch | Permission | Tag (`_meta` `de.dmstr/tag`) | Backing operation |
|---|---|---|---|---|
| `flowable_list_process_definitions` | read | `flowable:mcp_read` | `Flowable` | `GET /process_definitions` (`FlowProcessDefinitionProvider`) |
| `flowable_list_tasks` | read | `flowable:mcp_read` | `Flowable` | `GET /tasks` (`FlowTaskProvider`) |
| `flowable_get_task_form` | read | `flowable:mcp_read` | `Flowable` | like `GET /tasks/{id}/input_schema` (`FlowTaskFormProvider`) |
| `flowable_get_process_status` | read | `flowable:mcp_read` | `Flowable` | composite: process instance, open tasks, executions (`FlowProcessStatusProvider`) |
| `flowable_history_get` | read | `flowable:mcp_read` | `Flowable/History` | composite: historic activities, historic variables, failed decision executions (`FlowProcessHistoryProvider`) |
| `flowable_system_list_deadletter_jobs` | read | `flowable:mcp_read` | `Flowable/System` | `GET /jobs?kind=deadletter`, kind fixed (`FlowJobProvider`) |
| `flowable_start_process` | write | `flowable:process_start` | `Flowable` | `POST /process_instances`, by key or id (`ProcessInstanceCreateProcessor`) |
| `flowable_complete_task` | write | `flowable:task_complete` | `Flowable` | `POST /tasks/{id}/complete` (`TaskCompleteProcessor`) |
| `flowable_dmn_evaluate` | write | `flowable:decision_evaluate` | `Flowable/DMN` | `POST /decisions/execute` (`DecisionExecuteProcessor`) |
| `flowable_events_send` | write | `flowable:event_send` | `Flowable/Events` | `POST /event_instances` (`EventInstanceCreateProcessor`) |
| `flowable_system_trigger_execution` | write | `flowable:execution_trigger` | `Flowable/System` | `POST /executions/{id}/trigger` (`ExecutionTriggerProcessor`) |
| `flowable_dmn_deploy` | write + deploy | `flowable:deploy` | `Flowable/DMN` | `POST /dmn_deployments/upload` with an inline file (`DmnDeploymentUploadProcessor`) |
| `flowable_deploy_bundle` | write + deploy | `flowable:deploy` | `Flowable` | several inline files as one `.bar` deployment (`DeploymentBundleProcessor`) |
| `flowable_system_execute_timer_job` | write | `flowable:job_execute` | `Flowable/System` | no HTTP operation; `FlowableClientInterface::executeTimerJob()` (`TimerJobExecuteProcessor`) |

Every tool carries `annotations` (`readOnlyHint`, `destructiveHint`, `idempotentHint`), its `security` expression (`is_granted()` with the permission) and the `de.dmstr/tag` entry in `_meta`. Every tool that changes engine state in a way that cannot be undone (start, complete, trigger, send an event, deploy, execute a timer job) declares `destructiveHint: true`, so MCP clients ask before calling it; only `flowable_dmn_evaluate`, which adds no more than a history row, is a write tool with `destructiveHint: false`. Each description is one line that names the fields of the result, because some agent frameworks ignore `structuredContent`.

Notes on individual tools:

- `flowable_start_process` starts by `processDefinitionKey` (latest version) or `processDefinitionId`, so an agent needs no prior lookup of the definition id; it is backed by `POST /process_instances`, not by `POST /process_definitions/{id}/start`.
- `flowable_dmn_evaluate` returns `result` as described in [dmn-and-event-registry.md](dmn-and-event-registry.md#dmn-decision-engine): a list of rows, each the engine's list of result variables `{name, type, value}`, not a map. It changes no engine state except a history row, but it is gated behind its own permission like its HTTP operation, so it is declared a write tool (`readOnlyHint: false`, `idempotentHint: true`) and appears only with `mcp.write`.
- `flowable_get_process_status` answers only for running instances; `flowable_history_get` covers ended ones. Both are composites: when one of their engine calls fails, the tool fails as a whole and never returns a partial result. Each list holds at most 200 rows; the `*Total` fields tell whether it was cut. `flowable_get_process_status` has a total for the open tasks only (`openTasksTotal`): it reads at most 200 executions of the instance and has no total for them, so `activeExecutions` and `currentActivityIds` give no sign when an instance has more. Of the activities and failed decision executions of `flowable_history_get` the newest 200 are kept, oldest first.
- `flowable_system_execute_timer_job` moves the timer job to the executable jobs (`POST management/timer-jobs/{id}` with `{"action": "move"}`); the bundle does not run the job itself. Precondition: the engine has an active async executor, which then runs the moved job; without one the call has no visible effect. The remaining wait cannot be restored, hence `destructiveHint: true`. The call is pinned against a simulated engine, not verified against a real one.
- `flowable_deploy_bundle` refuses `.dmn` and `.dmn.xml` files (and `.cmmn`, `.cmmn.xml`), in any case: a process deployment does not register decision tables in the DMN engine, so they go to `flowable_dmn_deploy`. Building the archive needs the PHP `zip` extension.

## Results and errors

A successful call returns a result whose text content is the serialised resource (or result object) in API Platform's MCP output format and whose `structuredContent` is the same data before encoding. The tools that return `null` (complete, trigger, send an event, execute a timer job) declare `structuredContent: false`, publish no `outputSchema` and return the text `null` without `structuredContent`.

A failing call is answered with a JSON-RPC error (code `-32603`), not with a tool result carrying `isError`: API Platform's MCP handler turns the HTTP exception of a failed call (403, 404, 422, the 502/504 of [errors-and-audit.md](errors-and-audit.md#errors-and-correlation-id)) into a JSON-RPC error with the exception's message, and the MCP SDK answers any other exception with its own generic message.

`structuredContent` and the published `outputSchema` are both built for the tool's output format, the first format of the application's API Platform configuration (`jsonld` with the defaults), but they do not name the same keys:

- for a tool that returns one API resource (`flowable_dmn_evaluate`, `flowable_start_process`, the two deploy tools) the schema is the JSON-LD schema with `@context`, `@id` and `@type`;
- for the list tools the collection schema names `totalItems`, `member`, `view` and `search`, but not the `@context`, `@id` (`null`) and `@type` (`Collection`) that `structuredContent` carries at the top;
- for a tool that returns a plain result class (`flowable_get_process_status`, `flowable_history_get`, `flowable_get_task_form`) the schema names only the fields of the class, while `structuredContent` also carries `@context`, `@id` and `@type`.

No published `outputSchema` sets `additionalProperties: false`, so the extra keys pass a validator that follows the schema, but a client that compares `structuredContent` strictly with `outputSchema` sees these differences.

## Tool arguments

All arguments are top-level. Operations with a JSON body take the body properties plus the URI variable (`id`), which is not part of the body; `apiConfiguration` selects the engine connection (see [configuration.md](configuration.md#selecting-a-configuration)). List tools take `page`, `itemsPerPage` (at most 200), `sort`, `order` and the filters their input schema names, e.g. `processDefinition` (id or IRI) and `processInstanceId` on `flowable_list_tasks`. Variables are passed preferably as a map `{"name": value}`; the explicit list `[{"name", "value", "type"}]` is accepted too.

The advertised input schema of a tool is the operation input file next to its resource class (e.g. `src/ApiResource/FlowTask/complete.input.json`; tool-only files are named `mcp<Verb>.input.json`), with the URI variables added as required properties. Top-level `allOf`/`anyOf`/`oneOf` alternatives ("one of these keys is required") are left out of the advertised schema because several MCP clients cannot represent them; the tool description names the rule, and the processor validates the full file.

The arguments are validated before the tool runs: the arguments of every tool are checked against exactly the advertised schema, URI variables included, in one central place, and the write tools' processors then check the body against the full input file. A violation is answered with 422 `Input validation failed: …`: unknown keys (e.g. `kind` on `flowable_system_list_deadletter_jobs`, `processInstance` on `flowable_list_tasks`), strings for numbers (`"page": "2"`) and values outside the bounds are rejected, not ignored. A tool whose input schema cannot be built (missing file, invalid JSON, `..` in the path) is removed from the metadata, so it is neither listed nor callable, and logged as `flowable.mcp.tool_hidden` (level `error`) on the `flowable` channel when the API Platform metadata cache is built. The HTTP read operations and their query parameters are not affected.

**Central validation.** In front of every tool's provider, the bundle validates the arguments of each tool call of its own resources (classes under `Dmstr\Flowable\ApiResource\`) against the advertised schema, so a tool stays validated when your application replaces the bundle's provider with one of its own. The check is a decorator (`State\McpToolInputValidationProvider`) of the read step of API Platform's MCP provider chain: `api_platform.mcp.state_provider.read` with `use_symfony_listeners: true`, otherwise `api_platform.state_provider.read`. It runs after the `pre_read` security check and before the provider; a call without MCP arguments (every HTTP request) passes through unchanged. It is fail-closed: a bundle tool without a buildable input schema is rejected, and when API Platform's MCP support is on but neither chain exists, the container build fails with a `LogicException`; with MCP off nothing is registered. Write tools are checked here first and then against the full input file by their processor, so an invalid URI variable (e.g. a numeric `id`) is rejected before the processor runs. Tools of other bundles and of the application are not touched. Limitation: a tool whose `security` expression uses `object` is checked against the object only after reading, so its arguments are validated before that object-level check.

## Inline files

The deploy tools take files inline instead of as a multipart upload:

```json
{
    "name": "rates.dmn",
    "content": "<?xml version=\"1.0\"?><definitions …>…</definitions>",
    "deploymentName": "rates"
}
```

`name` is the file name including its extension (a plain file name, see [resources.md](resources.md#uploads)), `content` the file content as text, or base64-encoded with `"contentEncoding": "base64"`. `flowable_dmn_deploy` takes a single `.dmn` only; archives (`.bar`, `.zip`) are deployed through the HTTP upload `POST /dmn_deployments/upload`. `flowable_deploy_bundle` takes a list of such files plus `deploymentName`:

```json
{
    "deploymentName": "order-process",
    "files": [
        {"name": "order.bpmn20.xml", "content": "<?xml …"},
        {"name": "approve.schema.json", "content": "{\"type\": \"object\", …}"}
    ]
}
```

Limits, fixed and not configurable: at most 1 MiB per file after decoding, and for `flowable_deploy_bundle` at most 20 files and 4 MiB in total after decoding; file names and `deploymentName`, `deploymentSource`, `category`, `tenantId` at most 255 characters each. Two limits in front of the bundle apply first. The web server's request size limit (nginx `client_max_body_size`, default `1m`) already refuses a tool call carrying a 1 MiB file, so raise it on the MCP endpoint if agents deploy files of that size. The HTTP transport of `mcp/sdk` refuses request bodies above 4 MiB (4194304 bytes, `StreamableHttpTransport::DEFAULT_MAX_BODY_BYTES`); as the whole JSON-RPC request counts and base64 is a third larger than the decoded bytes, a bundle near the 4 MiB total is refused by the transport before the bundle's own check.

## Rate limiting

The bundle ships no rate limiter: how many tool calls a user or an agent may make is a decision of the application, and the MCP endpoint belongs to `symfony/mcp-bundle`, not to the bundle. To put one in front of it, install `symfony/rate-limiter`, define a limiter and consume it in a small `kernel.request` listener for the MCP path (`http.path` of the `symfony/mcp-bundle` server, `/mcp/<server name>` by default). The firewall's `login_throttling` is not the tool for this: it limits login attempts, not requests. The listener runs after the firewall (priority 8), so it can key the limiter by the authenticated user, with the client IP as fallback. Every JSON-RPC request counts, `initialize` and `tools/list` included. An example for Symfony 7.4, written against the documented API and not run in this bundle's suite:

```yaml
# config/packages/rate_limiter.yaml
framework:
    rate_limiter:
        mcp:
            policy: sliding_window
            limit: 60
            interval: '1 minute'
```

```php
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

#[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
final class McpRateLimitListener
{
    public function __construct(
        private readonly RateLimiterFactoryInterface $mcpLimiter, // the "mcp" limiter above
        private readonly Security $security,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->getPathInfo() !== '/mcp') { // your MCP path
            return;
        }

        $key = $this->security->getUser()?->getUserIdentifier() ?? $request->getClientIp() ?? 'unknown';
        $limit = $this->mcpLimiter->create($key)->consume();
        if (!$limit->isAccepted()) {
            $event->setResponse(new JsonResponse(
                ['error' => 'Too many MCP requests.'],
                429,
                ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
            ));
        }
    }
}
```

The limit applies per HTTP request; a client gets a 429 with `Retry-After` instead of a JSON-RPC answer. The same listener can cover the HTTP operations under `/api/flowable/*` by matching that prefix.

See also: [permissions.md](permissions.md), [configuration.md](configuration.md), [errors-and-audit.md](errors-and-audit.md)
