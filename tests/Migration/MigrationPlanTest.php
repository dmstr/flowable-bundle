<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Migration;

use Dmstr\Flowable\Migration\MigrationPlan;
use PHPUnit\Framework\TestCase;

final class MigrationPlanTest extends TestCase
{
    public function testActivityMappingsCarryTheirOptions(): void
    {
        $plan = (new MigrationPlan())
            ->activity('review', 'reviewBackoffice')
            ->activity('check', 'checkNew', ['newFormKey' => 'checkForm', 'newAssignee' => 'jane']);

        self::assertSame([
            ['fromActivityId' => 'review', 'toActivityId' => 'reviewBackoffice'],
            ['fromActivityId' => 'check', 'toActivityId' => 'checkNew', 'newFormKey' => 'checkForm', 'newAssignee' => 'jane'],
        ], $plan->activityMappings());
    }

    public function testUnknownActivityOptionIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('preUpgradeScript');
        (new MigrationPlan())->activity('a', 'b', ['preUpgradeScript' => 'x']);
    }

    public function testRenameToTheSameNameIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new MigrationPlan())->rename('a', 'a');
    }

    public function testVariableChangeSplitsByType(): void
    {
        $plan = (new MigrationPlan())
            ->rename('result', 'reviewResult')
            ->convert('reviewResult', ['nb' => 'notAssessable'])
            ->rename('due', 'dueDate')
            ->convert('count', static fn (mixed $v): int => (int) $v + 1)
            ->convert('tags', static fn (mixed $v): array => ['a', 'b'])
            ->convert('missing', ['x' => 'y']);

        $change = $plan->variableChange(
            ['result' => 'nb', 'due' => '2026-12-01T00:00:00.000+0000', 'count' => 1, 'tags' => 'a,b', 'same' => 'x'],
            ['result' => 'string', 'due' => 'date', 'count' => 'integer', 'tags' => 'string', 'same' => 'string'],
        );

        self::assertSame(['count' => 2, 'reviewResult' => 'notAssessable'], $change['set']);
        self::assertSame([
            ['name' => 'tags', 'type' => 'json', 'value' => ['a', 'b']],
            ['name' => 'dueDate', 'type' => 'date', 'value' => '2026-12-01T00:00:00.000+0000'],
        ], $change['setTyped']);
        self::assertSame(['result', 'due'], $change['delete']);
    }

    public function testValueMapLeavesUnknownValues(): void
    {
        $change = (new MigrationPlan())->convert('status', ['nb' => 'notAssessable'])->variableChange(['status' => 'ok'], ['status' => 'string']);

        self::assertSame(['set' => [], 'setTyped' => [], 'delete' => []], $change);
    }

    public function testRepairConvertsOnlyRenamedValues(): void
    {
        $plan = (new MigrationPlan())
            ->rename('result', 'reviewResult')
            ->convert('reviewResult', ['nb' => 'notAssessable'])
            ->convert('status', ['open' => 'OPEN']);

        $change = $plan->variableChange(['result' => 'nb', 'status' => 'open'], ['result' => 'string', 'status' => 'string'], repair: true);

        self::assertSame(['reviewResult' => 'notAssessable'], $change['set']);
        self::assertSame(['result'], $change['delete']);
        self::assertSame(['set' => [], 'setTyped' => [], 'delete' => []], $plan->variableChange(['reviewResult' => 'notAssessable', 'status' => 'OPEN'], repair: true), 'nothing left to repair');
    }
}
