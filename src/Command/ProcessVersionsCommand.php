<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Command;

use Dmstr\Flowable\Deployment\ProcessBundle;
use Dmstr\Flowable\Migration\CommittedVersionFile;
use Dmstr\Flowable\Migration\MigrationSource;
use Dmstr\Flowable\Migration\ModelVersion;
use Dmstr\Flowable\Migration\ModelVersionLock;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Checks the version file of a process bundle ({@see ModelVersionLock}) and
 * writes it after a model change. Works on files only, never on the engine.
 *
 * Findings, each with exit code 1, so CI stops:
 *
 *  - a process whose model changed without a new version, a process missing
 *    from the file, an entry no BPMN defines;
 *  - a process whose last change has no migration from its previous version
 *    to its current one. Without that migration its running instances stay on
 *    the old model. `--allow-missing-migrations` turns this into a warning,
 *    for applications that let old instances finish on the old model.
 *
 * `--update` writes the file: a changed process gets the next version of
 * the day. Commit the file with the change. Running it again before the
 * commit keeps that version: the file is compared with the one in git
 * `HEAD` ({@see CommittedVersionFile}), and a version that is not in `HEAD`
 * yet belongs to the change at hand. Counting up again would leave a version
 * in the chain that is never deployed, and its predecessor's instances could
 * not be migrated. Outside a git checkout, or when git refuses the
 * repository, every run counts up and the command says so; `--amend` keeps
 * the versions of changed processes and only refreshes their fingerprints.
 *
 * An `--update` that adds a process to the file, the first one when the file
 * does not exist yet or a later one for a process new to it, needs a choice:
 * `--baseline` gives it the version `initial`, for processes that are
 * deployed since before the file listed them (their deployments already
 * count as `initial`); `--no-baseline` gives them dated versions, for
 * processes that were never deployed. Getting this wrong silently skips
 * the first migration, so there is no default.
 */
#[AsCommand(name: 'flowable:process:versions', description: 'Check the model version file of a process bundle (--update writes it after a model change)')]
final class ProcessVersionsCommand extends Command
{
    public function __construct(
        private readonly MigrationSource $migrations,
        private readonly CommittedVersionFile $committedFile,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('directory', InputArgument::REQUIRED, 'Bundle directory; the version file lies in its root')
            ->addOption('update', null, InputOption::VALUE_NONE, 'Write the file: changed processes get the next version')
            ->addOption('baseline', null, InputOption::VALUE_NEGATABLE, 'With --update: processes new to the file get "initial" (already deployed) or, negated, a dated version (never deployed); required when the file does not exist yet or a process is new to it')
            ->addOption('amend', null, InputOption::VALUE_NONE, 'With --update: changed processes keep their version, only the fingerprint is refreshed')
            ->addOption('date', null, InputOption::VALUE_REQUIRED, 'With --update: the day of the change, YYYY-MM-DD (default: today)')
            ->addOption('allow-missing-migrations', null, InputOption::VALUE_NONE, 'Report a missing migration as a warning, not as a finding');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $update = true === $input->getOption('update');
            $baseline = $input->getOption('baseline');
            if (!$update && (null !== $baseline || true === $input->getOption('amend') || null !== $input->getOption('date'))) {
                throw new \InvalidArgumentException('--baseline, --amend and --date only apply with --update.');
            }

            $bundle = ProcessBundle::fromDirectory((string) $input->getArgument('directory'));
            $file = $bundle->directory . '/' . ModelVersionLock::FILE;
            $fingerprints = ModelVersionLock::fingerprintsOfFiles($bundle->bpmnFiles());
            $existing = ModelVersionLock::fromDirectory($bundle->directory);
            $lock = $existing ?? ModelVersionLock::empty();

            if ($update) {
                $added = array_keys(array_diff_key($fingerprints, $lock->versions()));
                if (null === $baseline && (null === $existing || [] !== $added)) {
                    throw new \InvalidArgumentException(sprintf(
                        '%s. Pass --baseline if %s already deployed (their instances count as "initial" and the first change asks for a migration), or --no-baseline if they were never deployed.',
                        null === $existing ? sprintf('%s does not exist yet', ModelVersionLock::FILE) : sprintf('%s is new to %s', implode(', ', $added), ModelVersionLock::FILE),
                        null === $existing ? 'these processes are' : 'it is',
                    ));
                }
                $date = self::date($input->getOption('date'));
                $committed = true === $input->getOption('amend') ? ModelVersionLock::empty() : $this->committed($io, $bundle->directory);
                $lock = $this->update($io, $lock, $fingerprints, $file, $date, true === $baseline, $committed);
            }

            $io->table(['Process', 'Version', 'Previous'], array_map(
                static fn (string $key, ModelVersion $version): array => [$key, (string) $version, (string) ($lock->previous($key) ?? '')],
                array_keys($lock->versions()),
                $lock->versions(),
            ));

            $findings = $lock->findings($fingerprints);
            $missing = $this->missingMigrations($lock);
            if (true === $input->getOption('allow-missing-migrations')) {
                foreach ($missing as $message) {
                    $io->warning($message);
                }
            } else {
                $findings = [...$findings, ...$missing];
            }

            if ([] === $findings) {
                $io->success(sprintf('%s matches the models.', ModelVersionLock::FILE));

                return self::SUCCESS;
            }
            $io->error(sprintf("%d finding(s):\n- %s", \count($findings), implode("\n- ", $findings)));

            return self::FAILURE;
        } catch (\Throwable $e) {
            $io->error($e->getMessage());

            return self::FAILURE;
        }
    }

    /** The committed version file, null with a note when git cannot tell. */
    private function committed(SymfonyStyle $io, string $directory): ?ModelVersionLock
    {
        try {
            return $this->committedFile->read($directory);
        } catch (\RuntimeException $e) {
            $io->note(sprintf(
                "Cannot compare with the committed %s (%s).\nEvery changed process counts up. If --update already ran for this change, use --amend instead.",
                ModelVersionLock::FILE,
                $e->getMessage(),
            ));

            return null;
        }
    }

    /** @param array<string, string> $fingerprints */
    private function update(SymfonyStyle $io, ModelVersionLock $lock, array $fingerprints, string $file, \DateTimeImmutable $today, bool $baseline, ?ModelVersionLock $committed): ModelVersionLock
    {
        $updated = $lock->updated($fingerprints, $today, $baseline, $committed);
        $json = $updated->toJson();
        if (is_file($file) && file_get_contents($file) === $json) {
            $io->writeln(sprintf('%s is up to date.', ModelVersionLock::FILE));

            return $updated;
        }
        if (false === @file_put_contents($file, $json)) {
            throw new \RuntimeException(sprintf('Cannot write %s', $file));
        }
        foreach ($updated->versions() as $key => $version) {
            $before = $lock->version($key);
            if (null === $before || !$before->equals($version)) {
                $io->writeln(sprintf('%s: %s → %s', $key, $before ?? '(new)', $version));
            }
        }
        $io->writeln(sprintf('Wrote %s.', $file));

        return $updated;
    }

    /**
     * One message per process whose last change has no migration.
     *
     * @return list<string>
     */
    private function missingMigrations(ModelVersionLock $lock): array
    {
        $steps = [];
        foreach ($this->migrations->migrations() as $migration) {
            $steps[$migration->process() . "\0" . $migration->from() . "\0" . $migration->to()] = true;
        }

        $missing = [];
        foreach ($lock->versions() as $key => $version) {
            $previous = $lock->previous($key);
            if (null !== $previous && !isset($steps[$key . "\0" . $previous . "\0" . $version])) {
                $missing[] = sprintf('%s: no migration from %s to %s; running instances stay on %s.', $key, $previous, $version, $previous);
            }
        }

        return $missing;
    }

    private static function date(mixed $option): \DateTimeImmutable
    {
        if (null === $option) {
            return new \DateTimeImmutable('today');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $option);
        if (false === $date || $date->format('Y-m-d') !== $option) {
            throw new \InvalidArgumentException(sprintf('--date must be YYYY-MM-DD, got "%s".', (string) $option));
        }

        return $date;
    }
}
