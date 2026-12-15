<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# Upgrading

[Documentation index](README.md) · [Package README](../README.md)

Steps for the releases that need action. All other changes, and the full list of each breaking change, are in the [CHANGELOG](../CHANGELOG.md).

## 0.22.x to 0.23.0

Affected is code that calls the PHP client directly, and the migration runner (`flowable:process:migrate`): where the engine's validation answer is unusable, it now skips the instance with the message instead of migrating it. The HTTP resources and MCP tools need no change.

1. `validateProcessInstanceMigration()` now throws a `FlowableApiException` (status 502) when the engine's answer carries no `validationMessages` list of strings, where it returned an empty list before. An empty list still means the instance can be migrated. Code that treats every exception of the call as "cannot be migrated" keeps working; code that expected an empty list for an empty or unreadable answer has to catch the exception.
2. `setProcessInstanceVariables()` now rejects an entry without a `value` key with `\InvalidArgumentException`. Pass `'value' => null` explicitly where a missing key was meant as `null`.

An engine configured to omit empty collections from its JSON would answer `{}` for an instance that can be migrated, and that answer is now a 502. Check a validation against your engine once after the upgrade.

## 0.21.x to 0.22.0

The `$id` of every schema the bundle ships moved from `https://za7.example.com/schemas/<name>.json` to `urn:dmstr:flowable:schema:<name>`: the operation input schemas under `src/ApiResource/`, which appear in the OpenAPI request bodies and the form-schema endpoints, and the `flowable` configuration schema `schema.json`. `<name>` is the former file name without `.json`, and everything else in the schemas is unchanged. The new ids are URNs, like those of the other dmstr bundles: they name a schema and are not meant to be fetched.

1. Search your application, admin UI and tests for `za7.example.com/schemas/` and replace the prefix. A client that does not read `$id` needs no change.
2. Clear the cache (`bin/console cache:clear`) so the OpenAPI document is rebuilt.

The bundle now requires `symfony/monolog-bundle`; it needed the service `monolog.logger.flowable` before as well, so an application that ran the bundle already has it. Without Flex, register `Symfony\Bundle\MonologBundle\MonologBundle` in `config/bundles.php`.

## 0.18.x to 0.19.0

`FlowableClientInterface` has five new methods (`validateProcessInstanceMigration()`, `migrateProcessInstance()`, `setProcessInstanceVariables()`, `deleteProcessInstanceVariable()`, `updateTask()`). A class of your own that implements the interface, such as a test double, has to add them.

## 0.17.x to 0.18.0

1. Require `dmstr/api-platform-utils-bundle` `^0.11`.
2. Set `api_platform.serializer.hydra_prefix: true`; without it `/api/docs.jsonld` has no classes.
3. Read the OpenAPI document, the Hydra documentation and the entrypoint after login: they now list only the operations the caller holds the permission for (see [permissions.md](permissions.md#discovery-documents-per-caller)). `dmstr_api_platform_utils.discovery.filter_operations_by_security: false` turns that off.

## 0.14.x to 0.15.0

Require `dmstr/api-platform-utils-bundle` `^0.8` and `dmstr/api-configuration-bundle` `^0.9` (which brings `dmstr/openapi-json-schema-bundle` `^0.6`).

## 0.13.x to 0.14.0

1. **Error messages:** a 502 or 504 now carries only a generic message with a correlation id, and a 422 only the first line of the engine's message. Change callers, alerts and tests that match the old messages; find the details in the log entry `flowable.upstream_error`, see [errors-and-audit.md](errors-and-audit.md).
2. **Audit entries:** every write logs an attempt and then a success or failure entry, with the keys `state`, `via`, `tool`, `actor` first; `flowable.external_worker.bpmnError` is now `flowable.external_worker.bpmn_error`. Adapt log pipelines that parse these entries.
3. **MCP switches:** set `dmstr_flowable.mcp.*` to literal `true` or `false`, per environment if needed; an env placeholder or string fails the container build.
4. **Uploads:** `.dmn.xml` and `.cmmn.xml` are refused where DMN or CMMN is not accepted, and the upload commands apply the HTTP upload rules.
5. **PHP API:** subclasses of `AbstractFlowableProcessor`, `AbstractFlowableProvider` and `AbstractFlowableCommand`, and code that builds `FlowableApiException`s, follow the changed signatures listed in the CHANGELOG.

## 0.12.x to 0.13.0

1. **Selector:** an explicit `apiConfiguration` or `--api-configuration` must be the first 8 characters or the full UUID, lowercase, of an active `flowable` configuration (see [configuration.md](configuration.md#selecting-a-configuration)).
2. **Ids:** ids outside `^[A-Za-z0-9][A-Za-z0-9:._-]*$` are refused with 400; a process definition whose key starts with `_` cannot be addressed by id any more.
3. **Uploads and MCP arguments:** upload file names follow one rule, `flowable_dmn_deploy` takes `.dmn` only, inline files are limited to 1 MiB (20 files and 4 MiB per bundle), and the arguments of the read tools are validated against their schema.
4. If you construct `FlowableClientLocator` yourself, drop the `UuidResolver` argument.

## 0.10.x to 0.11.0

0.10 checked fixed roles: the read operations required the application's base user role, all write operations and all 14 MCP tools required its administrator role. The job stacktrace and the two input-schema operations declared a role but did not enforce it, so any request that passed the firewall got them. 0.11 checks the permissions in [permissions.md](permissions.md), so an application without a voter for them loses all access after the upgrade. It also requires PHP >= 8.5, `dmstr/api-configuration-bundle` `^0.6` (and `doctrine/orm` `^3`), `symfony/expression-language` and `symfony/object-mapper`.

The old behaviour is reproduced by mapping the former user role to `flowable:read` and the former administrator role to all 13 permissions. The map has no hierarchy, so the administrator needs `flowable:read` explicitly. A minimal voter, with `<your-admin-role>` and `<your-user-role>` replaced by the roles your application uses:

```php
<?php

declare(strict_types=1);

namespace App\Security;

use Dmstr\Flowable\Security\FlowablePermissions;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, mixed> */
final class FlowablePermissionVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, FlowablePermissions::all(), true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $roles = $token->getRoleNames();

        if (\in_array('<your-admin-role>', $roles, true)) {
            return true;
        }

        return $attribute === FlowablePermissions::READ && \in_array('<your-user-role>', $roles, true);
    }
}
```

With autoconfiguration the voter is registered by itself. If the application already has a permission voter driven by a role-to-permission map, add the permissions to the entries of your roles instead.

## 0.9.0-beta2 to 0.9.0

`password` and `token` of a `flowable` configuration are stored encrypted, so a usable `CREDENTIALS_ENCRYPTION_KEY` is required as soon as a configuration holds one (see [configuration.md](configuration.md#secrets)). Records written before stay in clear text until they are written again; encrypt them with `bin/console app:api-configuration:encrypt-secrets` of dmstr/api-configuration-bundle.

See also: [CHANGELOG](../CHANGELOG.md), [permissions.md](permissions.md), [configuration.md](configuration.md)
