<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Http;

use Dmstr\Flowable\Tests\Fixtures\Migration\OrderProcessMigration;
use Dmstr\Flowable\Tests\Kernel\TestFlowableEngine;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `flowable:process:migrate` through the container: the application's
 * migration is found by autoconfiguration, the client is the real
 * FlowableClient against the engine stub.
 */
final class ProcessMigrateCommandTest extends ApiTestCase
{
    private const string INSTANCES = '/flowable-rest/service/runtime/process-instances';

    protected static function kernelOptions(): array
    {
        return ['application_services' => [OrderProcessMigration::class]];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->engine()
            ->withList('/service/repository/process-definitions', [
                ['id' => 'def-old', 'key' => OrderProcessMigration::PROCESS, 'version' => 1, 'deploymentId' => 'dep-old'],
                ['id' => 'def-new', 'key' => OrderProcessMigration::PROCESS, 'version' => 2, 'deploymentId' => 'dep-new'],
            ])
            ->withResponse('dep-new/resourcedata/model-versions.json', [OrderProcessMigration::PROCESS => ['version' => OrderProcessMigration::TO]])
            ->failWith(404, TestFlowableEngine::errorBody('not found'), 'dep-old/resourcedata')
            ->withResponse(self::INSTANCES . '/pi-1/validate-migration', ['validationMessages' => []], 'POST')
            ->withList(self::INSTANCES, [
                ['id' => 'pi-1', 'businessKey' => 'order-1', 'processDefinitionId' => 'def-old', 'variables' => []],
            ]);
    }

    public function testDryRunValidatesAndWritesNothing(): void
    {
        $tester = $this->runCommand(['--dry-run' => true]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('1 valid', $tester->getDisplay());
        self::assertContains(['method' => 'POST', 'path' => self::INSTANCES . '/pi-1/validate-migration'], $this->engine()->requests);
        self::assertNotContains(['method' => 'POST', 'path' => self::INSTANCES . '/pi-1/migrate'], $this->engine()->requests);
    }

    public function testRunMigratesAndAudits(): void
    {
        $tester = $this->runCommand(['--acting-user' => 'operator']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('1 migrated', $tester->getDisplay());
        $index = array_search(['method' => 'POST', 'path' => self::INSTANCES . '/pi-1/migrate'], $this->engine()->requests, true);
        self::assertIsInt($index);
        self::assertSame(
            ['toProcessDefinitionId' => 'def-new', 'activityMappings' => [['fromActivityId' => 'review', 'toActivityId' => 'reviewBackoffice']]],
            json_decode((string) $this->engine()->bodies[$index], true),
        );
        $audit = $this->flowableLog()->recordsWithMessage('flowable.process.migrate');
        self::assertCount(1, $audit);
        self::assertSame('operator', $audit[0]['context']['actor'] ?? null);
    }

    public function testRejectedMigrateFailsTheCommand(): void
    {
        $this->engine()->failWith(500, TestFlowableEngine::errorBody('Unknown property used in expression'), '/pi-1/migrate');

        $tester = $this->runCommand(['--acting-user' => 'operator']);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('failed', $tester->getDisplay());
        self::assertStringContainsString('a new run picks them up', $tester->getDisplay());
    }

    public function testARealRunRequiresAnActingUser(): void
    {
        $tester = $this->runCommand([]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('--acting-user', $tester->getDisplay());
        self::assertSame([], $this->engine()->requests, 'nothing sent, not even a read');
    }

    /** @param array<string, mixed> $input */
    private function runCommand(array $input): CommandTester
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('flowable:process:migrate'));
        $tester->execute($input);

        return $tester;
    }
}
