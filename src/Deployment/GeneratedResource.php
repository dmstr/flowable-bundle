<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Deployment;

/**
 * A resource built at deploy time, with what the deploy command should tell
 * the person running it.
 */
final readonly class GeneratedResource
{
    /**
     * @param string       $filename plain file name inside the `.bar`
     * @param list<string> $notes    shown as information, e.g. what the content holds
     * @param list<string> $warnings shown as warnings; the deployment still runs
     */
    public function __construct(
        public string $filename,
        public string $content,
        public array $notes = [],
        public array $warnings = [],
    ) {
    }
}
