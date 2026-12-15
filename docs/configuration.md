<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# Configuration

[Documentation index](README.md) · [Package README](../README.md)

The bundle is configured in two places: the engine connection is data, an `ApiConfiguration` of type `flowable` stored by [dmstr/api-configuration-bundle](https://github.com/dmstr/api-configuration-bundle), and the bundle's own switches live under the config root `dmstr_flowable`.

## Engine connection

Create an `ApiConfiguration` of type `flowable`. Its `configJson` is validated against [`schema.json`](../schema.json):

```json
{
    "base_url": "http://flowable-rest:8080/flowable-rest",
    "auth_type": "basic",
    "username": "rest-admin",
    "password": "..."
}
```

| Key | Required | Meaning |
|---|---|---|
| `base_url` | yes | Root of the `flowable-rest` web app, `http://` or `https://`. The client appends the engine prefixes itself: `/service` for the process engine, `/dmn-api` for the DMN engine, `/event-registry-api` for the event registry. Do not end it with `/service`. |
| `auth_type` | yes | `basic` (needs `username` and `password`) or `bearer` (needs `token`) |
| `username` | with `basic` | technical engine user |
| `password` | with `basic` | `writeOnly`, stored encrypted |
| `token` | with `bearer` | `writeOnly`, stored encrypted |
| `verify_ssl` | no | verify the engine's TLS certificate, default `true` |
| `flowable`, `type`, `endpoint_type` | yes | read-only constants (`true`, `flowable`, `rest`), filled in by their defaults |

Other keys are rejected (`additionalProperties: false`).

### Secrets

`password` and `token` are marked `writeOnly` in the schema, so dmstr/api-configuration-bundle stores them encrypted at rest and returns them masked as `********` on read; sending the mask back on update keeps the stored value. This needs the encryption key `CREDENTIALS_ENCRYPTION_KEY` of [dmstr/api-platform-utils-bundle](https://github.com/dmstr/api-platform-utils-bundle), configured as described in the api-configuration-bundle documentation. `FlowableClientLocator` decrypts the secrets only to build the client; if decryption fails, the request fails with a `SecretEncryptionException` instead of sending the ciphertext to the engine.

### Selecting a configuration

Without a selector, the bundle uses the only active configuration of type `flowable`; with none or several it answers 400 and asks for a selector.

An explicit selector is the first 8 characters or the full UUID, lowercase, of exactly one **active** configuration of type `flowable`, for example `0a1b2c3d`. It is accepted as:

- `apiConfiguration` in the query string (a string only);
- `apiConfiguration` in a JSON body or as MCP argument, as a string or as `{"uuid": "…"}`;
- `--api-configuration` (`-c`) of the console commands.

Longer or shorter prefixes, uppercase, an unknown id, an inactive configuration, another type and a prefix shared by two configurations all get the same 400 (`apiConfiguration does not select an active Flowable API configuration. …`), which names no other configuration. Where a JSON body or MCP arguments are validated against their schema first, a malformed selector gets the schema's 422. The `{"uuid": "…"}` form does not work in the query string: `?apiConfiguration[uuid]=…` is answered with 400. The selector is compared in PHP with the ids of the active configurations and never reaches a database query.

## Bundle configuration

All keys are optional; these are the defaults:

```yaml
# config/packages/dmstr_flowable.yaml
dmstr_flowable:
    mcp:
        read: false   # publish tools with readOnlyHint: true
        write: false  # publish every other tool
        deploy: false # also publish the deploy tools; needs write
    forms:
        validate_input: false # validate complete and start against the form schema
    process_bundle:
        marker_resource: deployment-checksum.txt
```

| Key | Default | Meaning |
|---|---|---|
| `mcp.read` | `false` | publish the read-only MCP tools |
| `mcp.write` | `false` | publish every tool without `readOnlyHint: true` |
| `mcp.deploy` | `false` | also publish `flowable_deploy_bundle` and `flowable_dmn_deploy`; needs `mcp.write` |
| `forms.validate_input` | `false` | validate the body of `POST /tasks/{id}/complete` and `POST /process_definitions/{id}/start`, and of their MCP tools, against the form schema the `input_schema` endpoints deliver; a violation is a 422, see [forms.md](forms.md#validating-form-input) |
| `process_bundle.marker_resource` | `deployment-checksum.txt` | file name of the checksum marker inside the `.bar` of [`flowable:process:deploy`](process-deployment.md); a plain file name. Changing it makes the next deploy of every bundle count as changed. |

What the switches do and why the deploy tools have their own one is described in [mcp-tools.md](mcp-tools.md#switches).

**Literal booleans only.** API Platform caches its resource metadata, and the bundle filters the tools before that cache stores them, so the switches take effect when the cache is built: run `bin/console cache:clear` after changing a switch. For the same reason a switch must be `true` or `false` when the container is built. An environment variable placeholder such as `'%env(bool:FLOWABLE_MCP_READ)%'` would be frozen in the metadata cache at warmup, so the container build fails with an error naming the switch, for a placeholder or any other non-boolean value (`'true'`, `'1'`), whether it comes from the `dmstr_flowable` configuration or from an application override of the parameters below. To differ per environment, set literal values per environment, e.g. in `config/packages/prod/dmstr_flowable.yaml` or under `when@prod:`.

## Container parameters

| Parameter | Value |
|---|---|
| `dmstr_flowable.dir` | absolute directory of the installed bundle |
| `dmstr_flowable.mcp.read`, `dmstr_flowable.mcp.write`, `dmstr_flowable.mcp.deploy` | the switches above |
| `dmstr_flowable.forms.validate_input` | the form validation switch above |
| `dmstr_flowable.process_bundle.marker_resource` | the marker file name above |

## Prepended configuration

When MonologBundle is registered, the bundle prepends the Monolog channel `flowable`. The audit entries and the error log entries behind every 502 and 504 go there, see [errors-and-audit.md](errors-and-audit.md). Route the channel to a handler of its own if you want to keep the audit trail apart.

## Environment variables

The bundle reads no environment variable itself. The secrets of the engine connection need `CREDENTIALS_ENCRYPTION_KEY`, see [Secrets](#secrets).

See also: [permissions.md](permissions.md), [mcp-tools.md](mcp-tools.md), [resources.md](resources.md)
