<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# Forms

[Documentation index](README.md) · [Package README](../README.md)

Two operations serve the JSON Schema of the form a caller fills in before it starts a process or completes a task:

| Operation | Form |
|---|---|
| `GET /process_definitions/{id}/input_schema` | start form of the definition, wrapped in the body envelope of `POST /process_definitions/{id}/start` |
| `GET /tasks/{id}/input_schema` | task form, wrapped in the body envelope of `POST /tasks/{id}/complete` |

The `start` and `complete` operations advertise these URLs in OpenAPI with the extension `x-input-schema-url`, so a client such as an admin UI fetches the live form instead of rendering the static request body. The OpenAPI document is per caller (it lists only the operations the caller's permissions allow), so read it after login. The MCP tool `flowable_get_task_form` returns the same task form.

## Where a form comes from

The schema is resolved at runtime through the chain of services tagged `flowable.task_form_source`, highest priority first:

| Source | Priority | Applies when |
|---|---|---|
| `DeploymentResourceFormSchemaSource` | 20 | the deployment holds an authored `<formKey>.schema.json` |
| `FlowableFormDataConverter` | 10 | otherwise: the engine's inline form-data (`/form/form-data`) is converted to JSON Schema |

An application adds a source by implementing `Dmstr\Flowable\Schema\TaskFormSchemaSourceInterface` (`build(array $formData, FlowableClientInterface $client): ?array`, `null` when it does not apply) and tagging the service with `flowable.task_form_source` and a priority. The tag is not autoconfigured.

Start forms work exactly like task forms: put `flowable:formKey="<key>"` on the BPMN `startEvent` and ship `<key>.schema.json` in the same deployment (`.bar`/`.zip`); the resolved fields are wrapped in the `businessKey` / `variables` / `apiConfiguration` envelope of the `start` operation. A form schema only resolves from the deployment of its BPMN, which is why [`flowable:process:deploy`](process-deployment.md) sends BPMN and form schemas as one `.bar`.

## Form extensions

| Keyword | Where | Effect | Details |
|---|---|---|---|
| `x-businessKey` | top level of a start-form schema | merged over the envelope's `businessKey` property and removed from `variables`, so the composition rule of the key ships with the deployment | [start-form-business-key.md](start-form-business-key.md) |
| `x-process-data-var` | any field of a task-form schema | the named process variable's value, arrays and objects included, becomes the field's `default`; the keyword is removed | [task-form-prefill.md](task-form-prefill.md) |
| `{{ name }}` | inside a string of a task-form schema | replaced by the scalar process variable `name` | [task-form-prefill.md](task-form-prefill.md#relation-to-the-other-placeholder-mechanisms) |

A start-form example with a business key composed live from two fields:

```json
{
  "type": "object",
  "x-businessKey": {
    "title": "Business Key",
    "x-watch": { "year": "#/variables/year", "regionId": "#/variables/regionId" },
    "x-template": "order-{{ year.value }}-{{ regionId.value }}"
  },
  "properties": { "…": {} }
}
```

A task-form field that shows the data a previous step stored in the variable `districts`, and writes the edited rows back to it on completion:

```json
{
  "districts": {
    "type": "array",
    "x-process-data-var": "districts"
  }
}
```

A missing variable leaves the field without a `default` and keeps the keyword visible for debugging.

See also: [start-form-business-key.md](start-form-business-key.md), [task-form-prefill.md](task-form-prefill.md), [walkthrough-vacation-request.md](walkthrough-vacation-request.md), [resources.md](resources.md)
