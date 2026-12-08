<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Http;

use Dmstr\Flowable\Tests\Deployment\BundleDirectory;
use Dmstr\Flowable\Tests\Fixtures\Deployment\SettingsSnapshotProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `flowable:process:deploy` through the container: the application's
 * generated resource provider is found by autoconfiguration, the client is
 * the real FlowableClient against the engine stub.
 */
final class ProcessDeployCommandTest extends ApiTestCase
{
    private const string DEPLOYMENTS = '/flowable-rest/service/repository/deployments';

    private string $directory;

    protected static function kernelOptions(): array
    {
        return ['application_services' => [SettingsSnapshotProvider::class]];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = BundleDirectory::split();
    }

    protected function tearDown(): void
    {
        BundleDirectory::remove($this->directory);
        parent::tearDown();
    }

    public function testDryRunListsTheResourcesAndSendsNothing(): void
    {
        $tester = $this->runCommand(['--dry-run' => true]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('order.bpmn20.xml', $tester->getDisplay());
        self::assertStringContainsString(SettingsSnapshotProvider::FILE . ' (generated)', $tester->getDisplay());
        self::assertStringContainsString('the list "currencies" is empty', $tester->getDisplay());
        self::assertSame([], $this->engine()->requests);
    }

    public function testDeploysTheBarWithTheGeneratedResourceAndAudits(): void
    {
        $tester = $this->runCommand(['--acting-user' => 'operator', '--name' => 'orders']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('orders: deployed.', $tester->getDisplay());
        self::assertStringContainsString('process engine: orders.bar (3 resources)', $tester->getDisplay());
        self::assertContains(['method' => 'POST', 'path' => self::DEPLOYMENTS], $this->engine()->requests);
        $audit = $this->flowableLog()->recordsWithMessage('flowable.deployment.upload');
        self::assertCount(1, $audit);
        self::assertSame('operator', $audit[0]['context']['actor'] ?? null);
        self::assertSame('orders.bar', $audit[0]['context']['file'] ?? null);
    }

    public function testAWriteWithoutActingUserSendsNothing(): void
    {
        $tester = $this->runCommand([]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('--acting-user', $tester->getDisplay());
        self::assertSame([], array_filter($this->engine()->requests, static fn (array $r): bool => 'POST' === $r['method']));
    }

    /** @param array<string, mixed> $input */
    private function runCommand(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('flowable:process:deploy'));
        $tester->execute(['directory' => $this->directory] + $input);

        return $tester;
    }
}
