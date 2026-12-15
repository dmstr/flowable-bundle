<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# API resources

[Documentation index](README.md) · [Package README](../README.md)

Every resource is a DTO without Doctrine mapping: its state provider or processor calls the engine during the request, and nothing is stored in the application's database. All resources use the route prefix `/flowable`; with API Platform's usual `/api` prefix the routes are `/api/flowable/...`. Which permission guards which operation is listed in [permissions.md](permissions.md).

## Routes

| Resource | Operations | OpenAPI tag |
|---|---|---|
| `FlowDeployment` | `GET /deployments`, `GET /deployments/{id}`, `POST /deployments/upload`, `DELETE /deployments/{id}` | `Flowable/System` |
| `FlowProcessDefinition` | `GET /process_definitions`, `GET /process_definitions/{id}`, `POST /process_definitions/{id}/start`, `GET /process_definitions/{id}/input_schema` | `Flowable` |
| `FlowProcessInstance` | `GET /process_instances`, `GET /process_instances/{id}`, `POST /process_instances`, `DELETE /process_instances/{id}` | `Flowable` |
| `FlowTask` | `GET /tasks`, `GET /tasks/{id}`, `POST /tasks/{id}/complete`, `GET /tasks/{id}/input_schema` | `Flowable` |
| `FlowExecution` | `GET /executions`, `GET /executions/{id}`, `POST /executions/{id}/trigger` | `Flowable/System` |
| `FlowHistoricProcessInstance` | `GET /historic_process_instances`, `GET /historic_process_instances/{id}` | `Flowable/History` |
| `FlowHistoricTask` | `GET /historic_tasks`, `GET /historic_tasks/{id}` | `Flowable/History` |
| `FlowHistoricActivity` | `GET /historic_activities` | `Flowable/History` |
| `FlowHistoricVariable` | `GET /historic_variables` | `Flowable/History` |
| `FlowDmnDeployment` | `GET /dmn_deployments`, `GET /dmn_deployments/{id}`, `POST /dmn_deployments/upload`, `DELETE /dmn_deployments/{id}` | `Flowable/DMN` |
| `FlowDecision` | `GET /decisions`, `GET /decisions/{id}`, `POST /decisions/execute` | `Flowable/DMN` |
| `FlowHistoricDecisionExecution` | `GET /historic_decision_executions`, `GET /historic_decision_executions/{id}` | `Flowable/DMN` |
| `FlowEventDeployment` | `GET /event_deployments`, `GET /event_deployments/{id}`, `POST /event_deployments/upload`, `DELETE /event_deployments/{id}` | `Flowable/Events` |
| `FlowEventDefinition` | `GET /event_definitions`, `GET /event_definitions/{id}` | `Flowable/Events` |
| `FlowChannelDefinition` | `GET /channel_definitions`, `GET /channel_definitions/{id}` | `Flowable/Events` |
| `FlowEventInstance` | `POST /event_instances` | `Flowable/Events` |
| `FlowExternalWorkerJob` | `GET /external_worker_jobs`, `GET /external_worker_jobs/{id}`, `POST /external_worker_jobs/acquire`, `POST /external_worker_jobs/{id}/complete`, `.../fail`, `.../bpmnError`, `.../unacquire` | `Flowable/System` |
| `FlowJob` | `GET /jobs?kind=async\|timer\|suspended\|deadletter\|history` (default `async`), `GET /jobs/{id}`, `GET /jobs/{id}/stacktrace` | `Flowable/System` |

The operations behind the DMN engine and the event registry are described in [dmn-and-event-registry.md](dmn-and-event-registry.md), the external worker operations in [external-worker.md](external-worker.md), the two `input_schema` operations in [forms.md](forms.md).

## Collections

- **Pagination:** `page` (from 1) and `itemsPerPage` (default 30, at most 200) are translated into the engine's `start` and `size`.
- **Sorting:** `sort` and `order` (`asc` or `desc`) are passed to the engine; without `sort` a resource may apply its own default.
- **Filters:** each provider forwards a fixed list of the engine's query parameters and drops every other one. For example `FlowTask` takes `processInstanceId`, `assignee` and `taskDefinitionKey`, `FlowProcessInstance` `processDefinitionKey`, `processDefinitionId` and `businessKey`, `FlowDeployment` `name`, `category` and `tenantId`. The lists are the `FILTERS` constants of the providers in `src/State/`.
- **Relation filters:** a related resource is accepted as id or IRI, as an admin UI sends it for a relation tab, e.g. `GET /tasks?processDefinition=/api/flowable/process_definitions/order:1:42` or `GET /process_instances?processDefinition=...`.

Each item carries the mapped fields of the engine's answer. The engine's raw payload is in the `raw` field, which only a normalization context with the resource's raw group (e.g. `flow_task:raw`) serializes; the bundle's own operations do not.

## Ids

Every id that becomes a segment of an engine path must match `^[A-Za-z0-9][A-Za-z0-9:._-]*$`; any other id is answered with 400 before a request reaches the engine. Over HTTP, an id that decodes to `.` or `..` is refused by recent `symfony/routing` releases already, with 404. The rule sits in `FlowableClient`, so it applies to HTTP, MCP, the CLI, the external worker and direct use of the client alike. It covers the id formats Flowable generates (UUID, numeric, `key:version:id`) but is not verified against a live engine; a process definition whose BPMN key starts with `_` or contains non-ASCII letters (id e.g. `_key:1:5`) cannot be addressed by id through the bundle. Deployment resource names (e.g. `<formKey>.schema.json`) only must not contain `.` or `..` segments.

## Uploads

The upload operations (`/deployments/upload`, `/dmn_deployments/upload`, `/event_deployments/upload`), the deploy tools and the upload commands (`flowable:deployments:upload`, `flowable:dmn:deployments:upload`, `flowable:events:deployments:upload`, which take the base name of `--file`) accept a plain file name only: at most 255 characters, no `/`, no `\`, no `..`, no leading `.`, no quotes and no control characters.

Each accepts only the extensions its repository deploys, and a command the same ones as its HTTP upload, with the same messages:

| Upload | Extensions |
|---|---|
| process (`/deployments/upload`, `flowable:deployments:upload`) | `bpmn`, `xml`, `dmn`, `form`, `json`, `bar`, `zip` |
| DMN (`/dmn_deployments/upload`, `flowable:dmn:deployments:upload`) | `dmn`, `bar`, `zip` |
| event registry (`/event_deployments/upload`, `flowable:events:deployments:upload`) | `event`, `channel` |
| MCP `flowable_dmn_deploy` | `dmn` |
| MCP `flowable_deploy_bundle` | `bpmn`, `xml`, `form`, `json` |

The check uses the full suffix, in any case: where DMN or CMMN is not accepted, `.dmn.xml` and `.cmmn.xml` are refused like `.dmn` and `.cmmn`, so the process upload, its command and `flowable_deploy_bundle` refuse `.cmmn.xml`, and `flowable_deploy_bundle` also `.dmn.xml`; the DMN and event uploads refuse `.dmn.xml` or `.event.xml` as `.xml`. A refused file name or extension is rejected before anything is sent (over HTTP with 400).

The bundle sets no size limit for a multipart upload; it is bounded by the web server in front of the application (nginx `client_max_body_size`, default `1m`) and PHP's `upload_max_filesize` / `post_max_size`, so raise those for larger BPMN or DMN files. The limits of inline files over MCP are in [mcp-tools.md](mcp-tools.md#inline-files).

## Custom actions in the Hydra documentation

The operations that are actions rather than CRUD carry the marker `extraProperties: ['custom_action' => true]`, 14 operations in all:

- `POST /decisions/execute`
- `POST /deployments/upload`, `POST /dmn_deployments/upload`, `POST /event_deployments/upload`
- `POST /event_instances`
- `POST /executions/{id}/trigger`
- `POST /external_worker_jobs/acquire`, `POST /external_worker_jobs/{id}/{complete,fail,bpmnError,unacquire}`
- `POST /process_definitions/{id}/start`, `POST /tasks/{id}/complete`
- `GET /jobs/{id}/stacktrace`

The marker changes nothing about how an operation behaves. [dmstr/api-platform-utils-bundle](https://github.com/dmstr/api-platform-utils-bundle) reads it and lists each marked operation in the Hydra documentation (`/api/docs.jsonld`), for callers holding its permission, as a custom action: `@type` contains `schema:Action`, `hydra:title` is the operation name (e.g. `flow_task_complete`, `flow_external_worker_job_bpmnError`), and the URL is in `@id` for a path without placeholder (`/api/flowable/decisions/execute`) or in `hydra:uriTemplate` for a path with `{id}` (`/api/flowable/tasks/{id}/complete`). API Platform lists the POST actions under the entrypoint property of their resource and the stacktrace GET under its class. A client, such as an admin UI building an actions menu, can thus tell the actions from CRUD without hard-coding paths.

Not marked, on purpose: the two `input_schema` GETs (they read a schema for a form, they do not act), `POST /process_instances` (it creates a resource, so API Platform's own `schema:CreateAction` fits), every other CRUD operation including the `DELETE`s, and the MCP tools, which the marker does not concern. `tests/Metadata/CustomActionMarkerTest.php` and `tests/Http/CustomActionHydraDocumentationTest.php` pin the set.

## Acting user and tenant

The acting user is taken from the authenticated identity, never from the request body, and propagated to the engine as `startUserId` and as the process variables `startedBy` and `triggeredBy`. `tenantId` is passed through unchanged. Details and the recommended deployment model: [tenant-and-user.md](tenant-and-user.md).

See also: [permissions.md](permissions.md), [errors-and-audit.md](errors-and-audit.md), [forms.md](forms.md), [mcp-tools.md](mcp-tools.md)
