<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

/**
 * A running instance as an `after` hook sees it: its ids and its variables
 * AFTER the migration (renamed, converted, old names gone), with their
 * engine types. A first run computes them from the state it read before the
 * migration, a repair (`--instance`) from the current state, so a hook sees
 * the same in both cases.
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
