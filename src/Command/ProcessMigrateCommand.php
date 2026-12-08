<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Command;

use Dmstr\Flowable\Client\FlowableClientLocator;
use Dmstr\Flowable\Migration\InstanceOutcome;
use Dmstr\Flowable\Migration\MigrationReport;
use Dmstr\Flowable\Migration\MigrationRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Migrates running process instances along the application's model
 * migrations ({@see \Dmstr\Flowable\Migration\ModelMigration}).
 *
 * Meant to be run by hand: first with --dry-run, which validates every
 * affected instance and lists each finding with its reason, then without,
 * which migrates every instance that works and reports the rest. Exit code 1
 * whenever an instance is not migrated cleanly or a step has a finding.
 */
#[AsCommand(name: 'flowable:process:migrate', description: 'Migrate running process instances along the model migrations (--dry-run only validates)')]
final class ProcessMigrateCommand extends Command
{
    public function __construct(
        private readonly FlowableClientLocator $locator,
        private readonly MigrationRunner $runner,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Validate and report, write nothing')
            ->addOption('instance', null, InputOption::VALUE_REQUIRED, 'Process only this instance; on a target version its follow-up steps run again')
            ->addOption('api-configuration', 'c', InputOption::VALUE_REQUIRED, 'Active Flowable ApiConfiguration: first 8 characters or full UUID, lowercase')
            ->addOption('acting-user', 'u', InputOption::VALUE_REQUIRED, 'Acting user, for the audit entries');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = true === $input->getOption('dry-run');
        $configuration = $input->getOption('api-configuration');
        $instance = $input->getOption('instance');
        $actor = $input->getOption('acting-user');

        $io->title(sprintf('Migrate process instances (%s)', $dryRun ? 'dry run, nothing is written' : 'writing'));
        try {
            $report = $this->runner->run(
                $this->locator->resolve(null !== $configuration ? (string) $configuration : null),
                $dryRun,
                null !== $instance && '' !== $instance ? (string) $instance : null,
                null !== $actor && '' !== $actor ? (string) $actor : null,
            );
        } catch (\Throwable $e) {
            $io->error($e->getMessage());

            return self::FAILURE;
        }
        $this->render($io, $report);

        return $report->hasProblems() ? self::FAILURE : self::SUCCESS;
    }

    private function render(SymfonyStyle $io, MigrationReport $report): void
    {
        foreach ($report->steps() as $index => $step) {
            $io->section(sprintf('%s: %s %s → %s', $step['migration'], $step['process'], $step['from'], $step['to']));
            $counts = $report->counts($index);
            if ([] === $counts) {
                $io->text('No instance on the source version.');
                continue;
            }
            $io->text(implode(', ', array_map(static fn (string $outcome, int $count): string => sprintf('%d %s', $count, $outcome), array_keys($counts), $counts)));
            $rows = [];
            foreach ($report->results($index) as $result) {
                if ($result->outcome->isProblem() || [] !== $result->messages) {
                    $rows[] = [$result->processInstanceId, $result->businessKey, $result->outcome->value, implode("\n", $result->messages)];
                }
            }
            if ([] !== $rows) {
                $io->table(['Instance', 'Business key', 'Outcome', 'Reason'], $rows);
            }
        }
        foreach ($report->findings() as $finding) {
            $io->warning($finding);
        }

        $incomplete = \count(array_filter($report->results(), static fn ($r): bool => InstanceOutcome::Incomplete === $r->outcome));
        if ($incomplete > 0) {
            $io->error(sprintf('%d instance(s) incomplete: already on the target version, a new run does not pick them up. Fix the cause, then run again with --instance <id>.', $incomplete));
        } elseif ($report->hasProblems()) {
            $io->warning($report->dryRun ? 'Findings above: a real run would migrate the rest.' : 'Not every instance was migrated; skipped and failed ones stay on their source version, a new run picks them up.');
        } elseif ($report->dryRun) {
            $io->success('Dry run without findings, nothing written.');
        } else {
            $io->success('Done.');
        }
    }
}
