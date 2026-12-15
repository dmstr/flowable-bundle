<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# Errors and audit

[Documentation index](README.md) · [Package README](../README.md)

Both the error log and the audit trail are written to the Monolog channel `flowable`, which the bundle registers when MonologBundle is present (see [configuration.md](configuration.md#prepended-configuration)).

## Errors and correlation id

The bundle maps the engine's answer to the status of its own response and passes on nothing of the engine's internals (host, URL, body, transport error):

| Engine answer | Response |
|---|---|
| 404 | 404 `Flowable resource not found.` |
| 400 | 422 `Flowable rejected the request: <message>`, with the first line of the engine's error message (`message`, else `exception` of its error JSON), at most 200 characters (`...` appended when cut), or `Flowable rejected the request.` when it has none |
| any other status of 400 or above, 401 and 403 included (the credentials are the bundle's, not the caller's) | 502 `Flowable backend error (correlation id: <id>).` |
| a 2xx answer whose body is not the answer the call needs (`validateProcessInstanceMigration()` without a `validationMessages` list) | 502 `Flowable answered with an unusable response (correlation id: <id>).` |
| timeout, refused connection, transport error while reading the body | 504 `Flowable engine unreachable (correlation id: <id>).` |

Only an engine 400 becomes a 422. A 502 or 504 carries only that generic message with a random id of 16 hex characters. Over HTTP the id is also sent as the `X-Correlation-Id` response header; over MCP the message is the JSON-RPC error message, on the CLI the printed error.

The details are logged once, by `FlowableClient`, as `flowable.upstream_error` (level `error`) with the context `correlationId`, `status` (502 or 504) and

- for a 502: `upstreamStatus`, `method`, `url`, `engineMessage` and `body` (excerpts of at most 2000 characters);
- for a 504: `method`, `url`, `exception` (the class) and `exceptionMessage`.

Search the log for the id a user reports. A 404 or 422 hides nothing and is not logged. `FlowableClient::getHealthInfo()` and `flowable:health` report a failed check as `status: DOWN` with the generic message as `detail`; `reachable` is false only for a 504.

### The engine's own status in PHP

PHP code that decides by the engine's own status (e.g. a fallback when the engine is down) reads it from `FlowableApiException::getUpstreamStatus()`. It is for PHP code only and appears in no message, response, MCP error message or CLI output. For every exception built from an engine response it returns the status the engine answered with, unmapped, also behind a 404 or 422 (e.g. 503 or 504 behind a 502, 400 behind a 422, 404 behind a 404; for the 502 of an unusable answer it is the engine's status below 400, e.g. 200); for a transport error (the 504) it is `null`, so an engine that itself answers 504 (status 502, upstream status 504) can be told from a timeout (status 504, `null`). What counts as an outage is the consumer's decision. Do not write the value into a response: that would undo what this section describes.

## Audit

Every write the bundle sends to the engine is logged by `FlowableAuditLogger`:

1. `flowable.<action>.attempt` (level `info`) right before the engine call;
2. then `flowable.<action>` (level `info`) on success, or `flowable.<action>.failure` (level `warning`) when the call throws; the exception is rethrown unchanged.

The success message is the one the single audit entry had before the attempt and failure entries existed, so a consumer that matches it still sees exactly the successful writes. The context keys come in this order:

1. `state`: `attempt`, `success` or `failure`;
2. `via`: `http`, `mcp`, `cli` or `worker`, the transport the write came in over;
3. `tool`: the MCP tool name, only for `via: mcp`;
4. `actor`: for `http` and `mcp` the identifier of the authenticated user; for `cli` the `--acting-user` value, but the worker id for the job commands `flowable:external-worker:complete`, `:fail`, `:bpmn-error` and `:unacquire`; for `worker` (`ExternalWorkerRunner`, the loop of `flowable:external-worker:run`) the worker id; `null` when unknown;
5. the context of the action (ids, file names, hashes), on success followed by the keys taken from the result (e.g. `deployment`, `instance`);
6. on failure only: `status` (the HTTP status of the exception, `null` for another exception), `correlationId` (only for a 502 or 504: the id of its `flowable.upstream_error` entry) and `exception` (the class).

Deployments record what was sent: `file` and `sha256` for a single file (the three upload operations, `flowable_dmn_deploy`, the upload commands), and for `flowable_deploy_bundle`, which packs its files into one `.bar`, `files`, `fileSha256` (file name to hash), `archive` and `archiveSha256`.

Not audited:

- a call the bundle rejects before the engine call (missing permission, invalid input or selector, a write command without its required `--acting-user`);
- reads;
- the acquire call of `ExternalWorkerRunner`, as an idle worker polls every few seconds. `POST /external_worker_jobs/acquire` is a write over HTTP and is audited.

See also: [resources.md](resources.md), [mcp-tools.md](mcp-tools.md), [console-commands.md](console-commands.md)
