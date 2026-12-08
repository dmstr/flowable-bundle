<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

/** A Flowable process definition with the model version it carries. */
final readonly class ProcessDefinitionVersion
{
    public function __construct(
        public string $id,
        public int $engineVersion,
        public ModelVersion $modelVersion,
    ) {
    }
}
