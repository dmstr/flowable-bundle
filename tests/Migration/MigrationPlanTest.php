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
        self::assertSame(['count' => 2, 'tags' => ['a', 'b'], 'same' => 'x', 'reviewResult' => 'notAssessable', 'dueDate' => '2026-12-01T00:00:00.000+0000'], $change['variables']);
        self::assertSame(['count' => 'integer', 'tags' => 'json', 'same' => 'string', 'reviewResult' => 'string', 'dueDate' => 'date'], $change['types']);
        self::assertSame([], $change['problems']);
    }

    public function testALongIsWrittenWithItsType(): void
    {
        $change = (new MigrationPlan())->rename('amount', 'total')->variableChange(['amount' => 5], ['amount' => 'long']);

        self::assertSame([], $change['set'], 'through the document a small long would come back as integer');
        self::assertSame([['name' => 'total', 'type' => 'long', 'value' => 5]], $change['setTyped']);
    }

    public function testARenameDoesNotOverwriteAnExistingNewName(): void
    {
        $plan = (new MigrationPlan())->rename('result', 'reviewResult')->convert('reviewResult', ['nb' => 'notAssessable']);

        foreach ([false, true] as $repair) {
            $change = $plan->variableChange(['result' => 'nb', 'reviewResult' => 'approved'], ['result' => 'string', 'reviewResult' => 'string'], $repair);

            self::assertSame([], $change['set']);
            self::assertSame(['result'], $change['delete']);
            self::assertSame(['reviewResult' => 'approved'], $change['variables']);
        }
    }

    public function testSerializableAndBinaryVariablesAreNotMoved(): void
    {
        $change = (new MigrationPlan())
            ->rename('payload', 'data')
            ->rename('blob', 'document')
            ->convert('other', static fn (): string => 'x')
            ->variableChange(['payload' => null, 'blob' => null, 'other' => null], ['payload' => 'serializable', 'blob' => 'binary', 'other' => 'serializable']);

        self::assertSame([], $change['set']);
        self::assertSame([], $change['delete'], 'deleting the old name would lose the data');
        self::assertCount(3, $change['problems']);
        self::assertStringContainsString('payload cannot be renamed to data: its type serializable', $change['problems'][0]);
    }

    public function testRepairReportsAConversionOfATypedValueItCannotRepeat(): void
    {
        $plan = (new MigrationPlan())->convert('due', static fn (string $v): string => $v . 'x')->convert('status', ['open' => 'OPEN']);

        $change = $plan->variableChange(['due' => '2026-12-01', 'status' => 'open'], ['due' => 'date', 'status' => 'string'], repair: true);

        self::assertSame([], $change['set']);
        self::assertSame([], $change['setTyped']);
        self::assertSame(['due (type date): its conversion cannot be repeated and may be missing; check its value by hand.'], $change['problems'], 'a string conversion ran atomically in migrate');
    }

    public function testRepairDoesNotReportAConversionThatWouldChangeNothing(): void
    {
        $plan = (new MigrationPlan())->convert('due', static fn (string $v): string => substr($v, 0, 10) . 'T12:00:00.000+0000');

        $change = $plan->variableChange(['due' => '2026-12-01T12:00:00.000+0000'], ['due' => 'date'], repair: true);

        self::assertSame([], $change['problems']);
    }

    public function testValueMapLeavesUnknownValues(): void
    {
        $change = (new MigrationPlan())->convert('status', ['nb' => 'notAssessable'])->variableChange(['status' => 'ok'], ['status' => 'string']);

        self::assertSame([[], [], []], [$change['set'], $change['setTyped'], $change['delete']]);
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
        $nothing = $plan->variableChange(['reviewResult' => 'notAssessable', 'status' => 'OPEN'], repair: true);
        self::assertSame([[], [], [], []], [$nothing['set'], $nothing['setTyped'], $nothing['delete'], $nothing['problems']], 'nothing left to repair');
    }
}
