<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

/**
 * A running instance as an `after` hook sees it: its ids and its variables
 * as the runner read them BEFORE the migration, with their engine types.
 */
final readonly class MigratedInstance
{
    /**
     * @param array<string, mixed>   $variables
     * @param array<string, ?string> $types     name => engine type (`string`, `date`, `json`, ...)
     */
    public function __construct(
        public string $processInstanceId,
        public string $businessKey,
        private array $variables,
        private array $types = [],
    ) {
    }

    public function variable(string $name): mixed
    {
        return $this->variables[$name] ?? null;
    }

    /** @return array<string, mixed> */
    public function variables(): array
    {
        return $this->variables;
    }

    /** @return array<string, ?string> */
    public function types(): array
    {
        return $this->types;
    }
}
