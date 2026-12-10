<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

/** One instance in one migration step (index into {@see MigrationReport::steps()}), with the reasons for a problem. */
final readonly class InstanceResult
{
    /**
     * @param list<string> $messages why it was skipped, failed or is incomplete
     */
    public function __construct(
        public int $step,
        public string $migration,
        public string $processInstanceId,
        public string $businessKey,
        public InstanceOutcome $outcome,
        public array $messages = [],
    ) {
    }
}
