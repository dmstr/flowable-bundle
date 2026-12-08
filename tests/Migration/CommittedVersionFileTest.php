<?php
// file generated with AI assistance: Claude Code - 2026-12-08 14:10:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Migration;

use Dmstr\Flowable\Migration\CommittedVersionFile;
use Dmstr\Flowable\Tests\Deployment\BundleDirectory;
use PHPUnit\Framework\TestCase;

/**
 * Most cases run against a stand-in `git` script, so the suite needs no git;
 * one runs against a real repository when git is installed.
 */
final class CommittedVersionFileTest extends TestCase
{
    private const string JSON = '{"a": {"version": "2026-12-10.1"}}';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = BundleDirectory::write(['README' => '']);
    }

    protected function tearDown(): void
    {
        BundleDirectory::remove($this->directory);
    }

    public function testReadsTheFileAtHead(): void
    {
        $git = $this->fakeGit(show: "echo '" . self::JSON . "'", revParse: 'exit 1');

        $lock = (new CommittedVersionFile($git))->read($this->directory);

        self::assertSame('2026-12-10.1', (string) $lock->version('a'));
        self::assertStringContainsString('-C ' . $this->directory . ' show HEAD:./model-versions.json', (string) file_get_contents($this->directory . '/calls'));
    }

    public function testAFileNotCommittedYetIsEmpty(): void
    {
        $git = $this->fakeGit(show: "echo 'fatal: path does not exist in HEAD' >&2; exit 128", revParse: 'exit 0');

        self::assertSame([], (new CommittedVersionFile($git))->read($this->directory)->versions());
    }

    public function testARepositoryGitRefusesIsAnError(): void
    {
        $git = $this->fakeGit(show: "echo 'fatal: detected dubious ownership' >&2; exit 128", revParse: 'exit 128');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('detected dubious ownership');

        (new CommittedVersionFile($git))->read($this->directory);
    }

    public function testMissingGitIsAnError(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('git cannot read HEAD');

        (new CommittedVersionFile($this->directory . '/no-such-git'))->read($this->directory);
    }

    public function testRealRepository(): void
    {
        exec('git --version 2>/dev/null', $out, $status);
        if (0 !== $status) {
            self::markTestSkipped('git is not installed');
        }
        $git = fn (string $args): int => self::exec('git -C ' . escapeshellarg($this->directory) . ' -c user.name=test -c user.email=test@example.org ' . $args);

        self::assertSame(0, $git('init -q'));
        self::assertSame(0, $git('add README'));
        self::assertSame(0, $git('commit -q -m init'));
        file_put_contents($this->directory . '/model-versions.json', self::JSON);
        self::assertSame([], (new CommittedVersionFile())->read($this->directory)->versions(), 'not committed yet');

        self::assertSame(0, $git('add model-versions.json'));
        self::assertSame(0, $git('commit -q -m versions'));
        file_put_contents($this->directory . '/model-versions.json', '{}');
        self::assertSame('2026-12-10.1', (string) (new CommittedVersionFile())->read($this->directory)->version('a'), 'HEAD, not the working tree');
    }

    private static function exec(string $command): int
    {
        exec($command . ' >/dev/null 2>&1', $out, $status);

        return $status;
    }

    private function fakeGit(string $show, string $revParse): string
    {
        $path = $this->directory . '/git';
        file_put_contents($path, <<<SH
            #!/bin/sh
            echo "\$@" >> "{$this->directory}/calls"
            case "\$3" in
                show) {$show} ;;
                rev-parse) {$revParse} ;;
                *) exit 2 ;;
            esac
            SH);
        chmod($path, 0o755);

        return $path;
    }
}
