<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

/** What happened to one instance in one migration step. */
enum InstanceOutcome: string
{
    /** Dry run: `validate-migration` found nothing. */
    case Valid = 'valid';

    /** Migrated, every follow-up step succeeded. */
    case Migrated = 'migrated';

    /** `--instance` on an instance already on the target version: the follow-up steps ran again and succeeded. */
    case Repaired = 'repaired';

    /** `validate-migration` reported a finding; nothing was written. */
    case Skipped = 'skipped';

    /** `migrate` was rejected; the instance stays on its source version, a later run picks it up. */
    case Failed = 'failed';

    /**
     * `migrate` succeeded, a follow-up step failed (typed variables, deleting
     * a renamed name, a hook). The instance is on the target version, so a
     * later run does NOT pick it up: repair it with `--instance`.
     */
    case Incomplete = 'incomplete';

    public function isProblem(): bool
    {
        return match ($this) {
            self::Skipped, self::Failed, self::Incomplete => true,
            self::Valid, self::Migrated, self::Repaired => false,
        };
    }
}
