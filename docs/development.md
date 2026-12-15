<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# Development

[Documentation index](README.md) · [Package README](../README.md)

PHPUnit 12 runs in a CLI-only container with PHP 8.5 and the extensions `pdo_sqlite` and `zip`; no host PHP, no Flowable engine and no database server are needed:

```bash
docker compose run --rm php
```

The container runs `composer install` and then PHPUnit with `memory_limit=-1`. Without Docker, `composer install && php -d memory_limit=-1 vendor/bin/phpunit` works on any PHP 8.5 setup with those extensions. The same suite runs on GitHub Actions (`.github/workflows/tests.yml`) for pushes to `main`, `master` and `feature/**` and for pull requests.

## The suite

- **Unit tests** use a `FlowableClientInterface` double; the MCP tool metadata is built from the resource attributes.
- **Kernel tests** under `tests/Kernel` and `tests/Http` boot `tests/Kernel/TestKernel.php` and send HTTP and MCP requests. The test kernel stores the `ApiConfiguration` records in SQLite in memory (empty for every booted kernel) and answers the engine requests of the real `FlowableClient` with a `MockHttpClient`.
- **Authentication** in the kernel tests is a test-only firewall that reads the roles from the `X-Test-Roles` header and the user from `X-Test-User`; `tests/Kernel/TestPermissionVoter.php` follows the contract described in [permissions.md](permissions.md). Both exist only under `tests/`.
- **Schema snapshots** in `tests/Schema/snapshot-0.12.1/` pin every input schema the bundle delivers, byte for byte. After an intended schema change, write the new outputs over the fixtures and review the diff (see `tests/Schema/InputSchemaSnapshotTest.php`).

A new operation or MCP tool gets a permission constant, a `za7_core.permission` tag in `config/services.yaml` and a test, and the permission table in [permissions.md](permissions.md) is updated in the same change.

See also: [permissions.md](permissions.md), [mcp-tools.md](mcp-tools.md)
