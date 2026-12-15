<!-- file generated with AI assistance: Claude Code - 2026-07-15 -->

# CLAUDE.md

This is a public open-source package maintained under github.com/dmstr.

Doctrine-less API Platform pass-through resources, an HTTP client and a CLI
bridging API Platform to a Flowable BPMN REST engine. Resources are served
under `/api/flowable/*` (deployments, process definitions/instances, tasks,
executions, historic data).

## Language policy

**Everything in this repository is in English** — commit messages, code,
comments, documentation, and all communication about the repository
(merge/pull request titles and descriptions, code review, issues, and chat
with the coding assistant). Do not write German here, even though related
company/customer projects (e.g. the consuming application) use German. These
packages are public and English-only.

## Requirements

PHP >= 8.5 (see `composer.json`).

## Testing

See [docs/development.md](docs/development.md).

## Permissions

The bundle checks only `flowable:*` permissions (`Dmstr\Flowable\Security\FlowablePermissions`, registered as `za7_core.permission` tags in `config/services.yaml`) with `is_granted('<permission>')` and subject `null`. No `ROLE_*` name appears in `src/` or `config/`, and in the docs only in the example mapping and voter of `docs/permissions.md`: the application maps permissions to roles through its own voter. A new operation or tool gets a permission constant, a tag and a test, and the permission table in `docs/permissions.md` is updated in the same change.

<!-- - revised 2026-10-08 (PHPUnit suite) -->
<!-- - revised 2026-10-28 (PHP 8.5, CI, kernel tests, permissions) -->
<!-- - revised 2026-11-26 (tests use SQLite in memory) -->
