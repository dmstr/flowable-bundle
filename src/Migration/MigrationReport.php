<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

/**
 * The result of one run: per migration step the instances and their outcome,
 * and findings that concern a whole step (target version not deployed,
 * invalid migration, versions not resolvable).
 */
final class MigrationReport
{
    /** @var list<array{migration: string, process: string, from: string, to: string}> steps in run order */
    private array $steps = [];

    /** @var list<InstanceResult> */
    private array $results = [];

    /** @var list<string> */
    private array $findings = [];

    public function __construct(
        public readonly bool $dryRun,
    ) {
    }

    /** @return int the index of the step */
    public function step(string $migration, string $process, string $from, string $to): int
    {
        $this->steps[] = ['migration' => $migration, 'process' => $process, 'from' => $from, 'to' => $to];

        return \count($this->steps) - 1;
    }

    public function add(InstanceResult $result): void
    {
        $this->results[] = $result;
    }

    public function finding(string $text): void
    {
        $this->findings[] = $text;
    }

    /** @return list<array{migration: string, process: string, from: string, to: string}> */
    public function steps(): array
    {
        return $this->steps;
    }

    /** @return list<InstanceResult> */
    public function results(?int $step = null): array
    {
        return null === $step ? $this->results : array_values(array_filter($this->results, static fn (InstanceResult $r): bool => $r->step === $step));
    }

    /** @return list<string> */
    public function findings(): array
    {
        return $this->findings;
    }

    /** @return array<value-of<InstanceOutcome>, int> */
    public function counts(?int $step = null): array
    {
        $counts = [];
        foreach ($this->results($step) as $result) {
            $counts[$result->outcome->value] = ($counts[$result->outcome->value] ?? 0) + 1;
        }

        return $counts;
    }

    /** True when a step finding exists or any instance is not (or would not be) migrated cleanly. */
    public function hasProblems(): bool
    {
        if ([] !== $this->findings) {
            return true;
        }
        foreach ($this->results as $result) {
            if ($result->outcome->isProblem()) {
                return true;
            }
        }

        return false;
    }
}
