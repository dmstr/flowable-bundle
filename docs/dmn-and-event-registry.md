<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# DMN engine and event registry

[Documentation index](README.md) · [Package README](../README.md)

`flowable-rest` ships two more engines next to the process engine (`/service`): the DMN engine under `/dmn-api` and the event registry under `/event-registry-api`. All three are reached through the same `flowable` `ApiConfiguration`.

## DMN (decision) engine

> **Engine version:** the DMN resources require a Flowable engine **>= 8.0.0** (the DMN repository resource is named `decisions`; earlier engines exposed `decision-tables`).

The DMN engine keeps a **separate repository**, so a `.dmn` packaged inside a process (`.bar`) deployment is *not* registered as a decision. Deploy decision tables via `POST /dmn_deployments/upload`, `flowable:dmn:deployments:upload` or the MCP tool `flowable_dmn_deploy`; `flowable:process:deploy` sends each `*.dmn` of a bundle there by itself.

`POST /decisions/execute` evaluates a decision by key:

```json
{ "decisionKey": "rates", "inputVariables": { "amount": 1200 }, "singleResult": false }
```

It returns the matching rule outputs on the response's `result`: a list of rows, one per matched rule, each the list of result variables `{"name", "type", "value"}` as the engine returns it, not a map of output name to value. With `"singleResult": true` the engine's single result is the only row; no matching rule gives an empty list. Every evaluation adds a row to the engine's decision history (`FlowHistoricDecisionExecution`, with a `failed` flag), so it is not a read and has its own permission, `flowable:decision_evaluate`.

The console mirror is `flowable:dmn:rule:execute`.

## Event registry

The event registry stores **event definitions** (`.event`, the payload contract and correlation keys of a business event) and **channel definitions** (`.channel`, how events travel: `type` is `inbound` or `outbound`, `implementation` the transport).

The operation worth having is `POST /event_instances`: it hands an event **straight to an inbound channel inside the engine, with no message broker in between**.

```json
{
  "eventDefinitionKey": "myEvent",
  "channelDefinitionKey": "myInboundChannel",
  "eventPayload": { "customerId": "42", "amount": 19.99 }
}
```

Inbound event correlation (BPMN event sub-processes, receive events, boundary events) is therefore usable and verifiable without running Kafka or RabbitMQ. The outbound direction (engine to broker) leaves the engine and is a separate, broker-dependent concern that this bundle does not cover.

Both an event definition reference (`eventDefinitionKey` **or** `eventDefinitionId`) and a channel definition reference (`channelDefinitionKey` **or** `channelDefinitionId`) are required: the channel is what turns the payload into a correlated event. `eventPayload` must be a JSON object. The engine answers **204 No Content**, so the operation returns no body. The console mirror is `flowable:events:instances:create`.

> **No `.bar`/`.zip` bundles here.** Unlike the process and DMN repositories, `POST /event_deployments/upload` accepts only a single `.event` or `.channel` file (the engine's own API description claims otherwise, but it only ever tests those two suffixes). A deployment needing several resources is uploaded one file at a time; `flowable:process:deploy` does that for the `event-registry/` folder of a bundle.

See also: [resources.md](resources.md), [process-deployment.md](process-deployment.md), [mcp-tools.md](mcp-tools.md)
