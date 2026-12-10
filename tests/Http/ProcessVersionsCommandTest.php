<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Http;

use Dmstr\Flowable\Migration\ModelVersionLock;
use Dmstr\Flowable\Tests\Deployment\BundleDirectory;
use Dmstr\Flowable\Tests\Fixtures\Migration\OrderProcessMigration;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `flowable:process:versions` through the container, with the application's
 * migration {@see OrderProcessMigration} (orderProcess, initial →
 * 2026-12-10.1). The command never contacts the engine.
 */
final class ProcessVersionsCommandTest extends ApiTestCase
{
    private string $directory;

    protected static function kernelOptions(): array
    {
        return ['application_services' => [OrderProcessMigration::class]];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = BundleDirectory::write(['bpmn/order.bpmn20.xml' => BundleDirectory::bpmn([OrderProcessMigration::PROCESS => 'Review'])]);
    }

    protected function tearDown(): void
    {
        BundleDirectory::remove($this->directory);
        parent::tearDown();
    }

    public function testWithoutFileEveryProcessIsAFinding(): void
    {
        $tester = $this->runCommand([]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('orderProcess: missing in model-versions.json.', $tester->getDisplay());
        self::assertFileDoesNotExist($this->file());
    }

    public function testBaselineThenChangeAsksForTheMigrationTheApplicationHas(): void
    {
        $tester = $this->runCommand(['--update' => true, '--baseline' => true]);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame('initial', (string) $this->lock()->version(OrderProcessMigration::PROCESS));

        $this->changeModel();
        $tester = $this->runCommand([]);
        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('the model changed', $tester->getDisplay());

        $tester = $this->runCommand(['--update' => true, '--date' => '2026-12-10']);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('orderProcess: initial → 2026-12-10.1', $tester->getDisplay());
        self::assertSame(OrderProcessMigration::TO, (string) $this->lock()->version(OrderProcessMigration::PROCESS));
    }

    public function testAChangeWithoutMigrationIsAFindingUnlessAllowed(): void
    {
        $this->runCommand(['--update' => true, '--baseline' => true]);
        $this->changeModel();

        $tester = $this->runCommand(['--update' => true, '--date' => '2026-12-11']);
        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('orderProcess: no migration from initial to 2026-12-11.1;', $tester->getDisplay());

        $tester = $this->runCommand(['--allow-missing-migrations' => true]);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('no migration from initial to 2026-12-11.1', $tester->getDisplay());
    }

    public function testUpdateWithoutChangeLeavesTheFileAlone(): void
    {
        $this->runCommand(['--update' => true, '--no-baseline' => true, '--date' => '2026-12-10']);
        $before = (string) file_get_contents($this->file());

        $tester = $this->runCommand(['--update' => true, '--date' => '2026-12-12']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('is up to date', $tester->getDisplay());
        self::assertSame($before, file_get_contents($this->file()));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function updateOptions(): iterable
    {
        yield '--baseline' => [['--baseline' => true]];
        yield '--no-baseline' => [['--no-baseline' => true]];
        yield '--amend' => [['--amend' => true]];
        yield '--date' => [['--date' => '2026-12-10']];
    }

    /** @param array<string, mixed> $input */
    #[DataProvider('updateOptions')]
    public function testOptionsOfUpdateNeedUpdate(array $input): void
    {
        $tester = $this->runCommand($input);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('only apply with --update', $tester->getDisplay());
    }

    public function testTheFirstUpdateNeedsABaselineChoice(): void
    {
        $tester = $this->runCommand(['--update' => true]);
        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('model-versions.json does not exist yet', $tester->getDisplay());
        self::assertFileDoesNotExist($this->file());

        $tester = $this->runCommand(['--update' => true, '--no-baseline' => true, '--date' => '2026-12-10']);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame('2026-12-10.1', (string) $this->lock()->version(OrderProcessMigration::PROCESS));
        self::assertNull($this->lock()->previous(OrderProcessMigration::PROCESS));

        $this->changeModel();
        $tester = $this->runCommand(['--update' => true, '--date' => '2026-12-11', '--allow-missing-migrations' => true]);
        self::assertSame(0, $tester->getStatusCode(), 'once the file exists, no choice is needed: ' . $tester->getDisplay());
    }

    public function testAProcessNewToAnExistingFileNeedsABaselineChoice(): void
    {
        $this->runCommand(['--update' => true, '--baseline' => true]);
        $before = (string) file_get_contents($this->file());
        file_put_contents($this->directory . '/bpmn/order.bpmn20.xml', BundleDirectory::bpmn([
            OrderProcessMigration::PROCESS => 'Review',
            'invoiceProcess' => 'Pay',
        ]));

        $tester = $this->runCommand(['--update' => true]);
        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('invoiceProcess is new to model-versions.json', $tester->getDisplay());
        self::assertSame($before, file_get_contents($this->file()));

        $tester = $this->runCommand(['--update' => true, '--baseline' => true]);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame('initial', (string) $this->lock()->version('invoiceProcess'));
    }

    public function testOutsideGitASecondUpdateCountsUpUnlessAmended(): void
    {
        $this->runCommand(['--update' => true, '--baseline' => true]);
        $this->changeModel();
        $this->runCommand(['--update' => true, '--date' => '2026-12-10']);
        $this->changeModel('Review by the board');

        $tester = $this->runCommand(['--update' => true, '--date' => '2026-12-10', '--amend' => true]);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame(OrderProcessMigration::TO, (string) $this->lock()->version(OrderProcessMigration::PROCESS));
        self::assertSame('initial', (string) $this->lock()->previous(OrderProcessMigration::PROCESS));

        $this->changeModel('Review by the auditor');
        $tester = $this->runCommand(['--update' => true, '--date' => '2026-12-10']);
        self::assertStringContainsString('Cannot compare with the committed model-versions.json', $tester->getDisplay());
        self::assertStringContainsString('use --amend instead', $tester->getDisplay());
        self::assertSame('2026-12-10.2', (string) $this->lock()->version(OrderProcessMigration::PROCESS));
    }

    public function testInvalidDateIsRejected(): void
    {
        $tester = $this->runCommand(['--update' => true, '--no-baseline' => true, '--date' => '2026-02-30']);

        self::assertSame(1, $tester->getStatusCode());
        self::assertFileDoesNotExist($this->file());
    }

    private function changeModel(string $task = 'Review by back office'): void
    {
        file_put_contents($this->directory . '/bpmn/order.bpmn20.xml', BundleDirectory::bpmn([OrderProcessMigration::PROCESS => $task]));
    }

    private function file(): string
    {
        return $this->directory . '/' . ModelVersionLock::FILE;
    }

    private function lock(): ModelVersionLock
    {
        return ModelVersionLock::fromDirectory($this->directory) ?? self::fail('no version file');
    }

    /** @param array<string, mixed> $input */
    private function runCommand(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('flowable:process:versions'));
        $tester->execute(['directory' => $this->directory] + $input);

        return $tester;
    }
}
