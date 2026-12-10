<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

/**
 * Where the runner gets its migrations from. The bundle ships
 * {@see TaggedMigrationSource} (PHP classes); a later source may read
 * migrations shipped as data, without touching the runner.
 */
interface MigrationSource
{
    /** @return iterable<ModelMigration> */
    public function migrations(): iterable;
}
