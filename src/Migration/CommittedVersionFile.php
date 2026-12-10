<?php
// file generated with AI assistance: Claude Code - 2026-12-08 14:10:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

/**
 * Reads the version file of a bundle directory as committed in git `HEAD`.
 *
 * `flowable:process:versions --update` needs it to tell a change that is
 * already versioned from one that is not: a model edited twice before the
 * commit must keep the version the first `--update` gave it. Counting up
 * again would put a version into the chain that no deployment ever carries,
 * and the instances on the version before it could not be migrated.
 */
final class CommittedVersionFile
{
    public function __construct(private readonly string $git = 'git')
    {
    }

    /**
     * The committed file; an empty one when the directory is in a git
     * repository whose `HEAD` has no version file yet.
     *
     * @throws \RuntimeException when git cannot tell: no git, no repository,
     *                           no commit, or git refuses the repository
     */
    public function read(string $directory): ModelVersionLock
    {
        [$status, $stdout, $stderr] = $this->run($directory, ['show', 'HEAD:./' . ModelVersionLock::FILE]);
        if (0 === $status) {
            return ModelVersionLock::fromJson($stdout);
        }
        if (0 === $this->run($directory, ['rev-parse', '--verify', '--quiet', 'HEAD^{commit}'])[0]) {
            return ModelVersionLock::empty();
        }

        throw new \RuntimeException(sprintf('git cannot read HEAD in %s%s', $directory, '' !== trim($stderr) ? ': ' . trim($stderr) : ''));
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{int, string, string} exit status, stdout, stderr
     */
    private function run(string $directory, array $arguments): array
    {
        $process = @proc_open(
            [$this->git, '-C', $directory, ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            ['LC_ALL' => 'C'] + getenv(),
        );
        if (!\is_resource($process)) {
            return [-1, '', sprintf('cannot run %s', $this->git)];
        }
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }
}
