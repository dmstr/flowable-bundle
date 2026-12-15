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

## Validating form input

By default `POST /tasks/{id}/complete` and `POST /process_definitions/{id}/start` (and the MCP tools they serve) check the body only against the static input file of the operation, which describes the envelope: any value passes as a variable, so the rules of a form (required fields, types, enums, bounds) hold only in the client that renders it. With `dmstr_flowable.forms.validate_input: true` the body is, after that check, also validated against the schema the matching `input_schema` endpoint delivers, resolved through the same chain. A violation is answered with 422 and no call reaches the engine.

- A task or definition without a form is not affected: the static input file stays its only contract.
- The form schema describes `variables` as a map. The explicit list `[{name, value, type}]` is validated as the map `{name: value}`, so both shapes stay usable and neither bypasses the form. The `type` of a list entry does not convert the value for the check (`"5"` with type `integer` is a string to the schema); a name given twice is a 422.
- Variables the form does not name pass unless its schema says `additionalProperties: false`.
- The schema must be valid for the server-side validator (`opis/json-schema`): a `$ref` has to resolve inside the delivered document. A schema that cannot be processed fails the request (500) instead of letting the input pass. An application that adds to the delivered schema (e.g. shared `$defs`) has to do so in the resolver chain, by decorating the form resolver, so the server validates what the client renders.
- An application that changes the body on the server before the bundle's processor runs (for example adds a variable no form names, which a form with `additionalProperties: false` rejects) or that writes in a decorator before the engine call leaves the switch off and calls `Service\FormInputValidator::assertValid()` itself, on the original request body and before its own writes. It is the same check without the switch and expects a body already valid against the static input file.
- Each validated call costs the engine requests of the `input_schema` endpoint (form data, the schema resource, task or definition, variables when the schema uses placeholders).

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
