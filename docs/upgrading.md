<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:32:39 UTC -->

# Upgrading

[Documentation index](README.md) · [Package README](../README.md)

Steps for the releases that need action. All other changes are listed in the [CHANGELOG](../CHANGELOG.md).

## 0.20.x to the next release

The `$id` of every schema the bundle ships moved from `https://za7.example.com/schemas/<name>.json` to `https://github.com/dmstr/flowable-bundle/schemas/<name>.json`: the operation input schemas under `src/ApiResource/`, which appear in the OpenAPI request bodies and the form-schema endpoints, and the `flowable` configuration schema `schema.json`. The file names after `/schemas/` are unchanged, and so is everything else in the schemas.

1. Search your application, admin UI and tests for `za7.example.com/schemas/` and replace the prefix. A client that does not read `$id` needs no change.
2. Clear the cache (`bin/console cache:clear`) so the OpenAPI document is rebuilt.

See also: [CHANGELOG](../CHANGELOG.md)
