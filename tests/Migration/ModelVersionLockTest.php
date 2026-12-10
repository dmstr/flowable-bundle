<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Migration;

use Dmstr\Flowable\Migration\ModelVersionLock;
use Dmstr\Flowable\Tests\Deployment\BundleDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModelVersionLockTest extends TestCase
{
    private const string TODAY = '2026-12-10';

    public function testFingerprintIgnoresTheDiagramAndSeparatesProcesses(): void
    {
        $two = ModelVersionLock::fingerprints(BundleDirectory::bpmn(['a' => 'Review', 'b' => 'Review']));

        self::assertSame(['a', 'b'], array_keys($two));
        self::assertNotSame($two['a'], $two['b'], 'the process id is part of the element');
        self::assertSame(
            ModelVersionLock::fingerprints(BundleDirectory::bpmn(['a' => 'Review'], '100')),
            ModelVersionLock::fingerprints(BundleDirectory::bpmn(['a' => 'Review'], '500')),
            'moving a shape in the diagram is no model change',
        );
        self::assertNotSame(
            ModelVersionLock::fingerprints(BundleDirectory::bpmn(['a' => 'Review'])),
            ModelVersionLock::fingerprints(BundleDirectory::bpmn(['a' => 'Approve'])),
        );
    }

    public function testFingerprintIsCanonical(): void
    {
        $xml = BundleDirectory::bpmn(['a' => 'Review']);
        $reformatted = str_replace(['<userTask id="task" name="Review"/>'], ['<userTask name="Review"   id="task"></userTask>'], $xml);

        self::assertNotSame($xml, $reformatted);
        self::assertSame(ModelVersionLock::fingerprints($xml), ModelVersionLock::fingerprints($reformatted));
    }

    /** @return iterable<string, array{string, string}> */
    public static function changesThatDoNothing(): iterable
    {
        yield 'unused namespace' => ['targetNamespace="test">', 'xmlns:design="http://example.org/design" targetNamespace="test">'];
        yield 're-indented' => ["\n    <userTask", "\n\t\t\t<userTask"];
        yield 'comment' => ['<startEvent id="start"/>', '<!-- begin --><startEvent id="start"/>'];
        yield 'collaboration' => ['<process id="a"', '<collaboration id="c"><participant id="p" processRef="a"/></collaboration><process id="a"'];
        yield 'shared definitions reordered' => [
            '<message id="m" name="paid"/><signal id="s" name="cancel"/>',
            '<signal id="s" name="cancel"/><message id="m" name="paid"/>',
        ];
    }

    #[DataProvider('changesThatDoNothing')]
    public function testFingerprintIgnoresChangesTheEngineDoesNotSee(string $search, string $replace): void
    {
        $xml = str_replace('<process id="a"', '<message id="m" name="paid"/><signal id="s" name="cancel"/><process id="a"', BundleDirectory::bpmn(['a' => 'Review']));
        $changed = str_replace($search, $replace, $xml);

        self::assertNotSame($xml, $changed);
        self::assertSame(ModelVersionLock::fingerprints($xml), ModelVersionLock::fingerprints($changed));
    }

    /** @return iterable<string, array{string}> */
    public static function sharedDefinitions(): iterable
    {
        yield 'message' => ['<message id="m" name="%s"/>'];
        yield 'signal' => ['<signal id="s" name="%s"/>'];
        yield 'error' => ['<error id="e" errorCode="%s"/>'];
        yield 'escalation' => ['<escalation id="x" escalationCode="%s"/>'];
        yield 'item definition' => ['<itemDefinition id="i" structureRef="%s"/>'];
    }

    #[DataProvider('sharedDefinitions')]
    public function testFingerprintCoversTheDefinitionsAProcessReferences(string $definition): void
    {
        $with = static fn (string $value): string => str_replace(
            '<process id="a"',
            sprintf($definition, $value) . '<process id="a"',
            BundleDirectory::bpmn(['a' => 'Review', 'b' => 'Review']),
        );
        $before = ModelVersionLock::fingerprints($with('old'));
        $after = ModelVersionLock::fingerprints($with('new'));

        self::assertNotSame($before['a'], $after['a']);
        self::assertNotSame($before['b'], $after['b'], 'a definition at <definitions> level may be used by every process of the file');
    }

    public function testTheSameProcessInTwoFilesIsAnError(): void
    {
        $directory = BundleDirectory::write(['one.bpmn20.xml' => BundleDirectory::bpmn(['a' => 'x']), 'two.bpmn20.xml' => BundleDirectory::bpmn(['a' => 'y'])]);
        try {
            $this->expectException(\UnexpectedValueException::class);
            ModelVersionLock::fingerprintsOfFiles([$directory . '/one.bpmn20.xml', $directory . '/two.bpmn20.xml']);
        } finally {
            BundleDirectory::remove($directory);
        }
    }

    public function testUpdateVersionsNewChangedAndUnchangedProcesses(): void
    {
        $lock = ModelVersionLock::empty()->updated(['a' => 'sha-a', 'b' => 'sha-b'], $this->today());
        self::assertSame(['a' => '2026-12-10.1', 'b' => '2026-12-10.1'], self::strings($lock->versions()));
        self::assertNull($lock->previous('a'));

        $later = $lock->updated(['a' => 'sha-a2', 'b' => 'sha-b'], new \DateTimeImmutable('2026-12-20'));
        self::assertSame(['a' => '2026-12-20.1', 'b' => '2026-12-10.1'], self::strings($later->versions()));
        self::assertSame('2026-12-10.1', (string) $later->previous('a'));
        self::assertNull($later->previous('b'));

        $sameDay = $later->updated(['a' => 'sha-a3', 'b' => 'sha-b'], new \DateTimeImmutable('2026-12-20'));
        self::assertSame('2026-12-20.2', (string) $sameDay->version('a'));
        self::assertSame('2026-12-20.1', (string) $sameDay->previous('a'));
    }

    public function testASecondUpdateBeforeTheCommitKeepsTheVersion(): void
    {
        $committed = ModelVersionLock::empty()->updated(['a' => 'sha-a', 'b' => 'sha-b'], $this->today(), true);
        $day = new \DateTimeImmutable('2026-12-20');

        $first = $committed->updated(['a' => 'sha-a2', 'b' => 'sha-b'], $day, committed: $committed);
        self::assertSame('2026-12-20.1', (string) $first->version('a'));
        self::assertSame('initial', (string) $first->previous('a'));

        $second = $first->updated(['a' => 'sha-a3', 'b' => 'sha-b2'], $day, committed: $committed);
        self::assertSame('2026-12-20.1', (string) $second->version('a'), 'a was already counted up for this change');
        self::assertSame('initial', (string) $second->previous('a'));
        self::assertSame([], $second->findings(['a' => 'sha-a3', 'b' => 'sha-b2']));
        self::assertSame('2026-12-20.1', (string) $second->version('b'), 'initial is never kept: b changes for the first time');
        self::assertSame('initial', (string) $second->previous('b'));

        $afterCommit = $second->updated(['a' => 'sha-a4', 'b' => 'sha-b2'], $day, committed: $second);
        self::assertSame('2026-12-20.2', (string) $afterCommit->version('a'), 'once committed, the next change counts up');
        self::assertSame('2026-12-20.1', (string) $afterCommit->previous('a'));
    }

    public function testAProcessAddedSinceTheCommitKeepsItsVersion(): void
    {
        $first = ModelVersionLock::empty()->updated(['a' => 'sha-a'], $this->today(), committed: ModelVersionLock::empty());
        $second = $first->updated(['a' => 'sha-a2'], new \DateTimeImmutable('2026-12-20'), committed: ModelVersionLock::empty());

        self::assertSame('2026-12-10.1', (string) $second->version('a'));
        self::assertNull($second->previous('a'));
    }

    public function testAnUncommittedBaselineStillCountsUp(): void
    {
        $baseline = ModelVersionLock::empty()->updated(['a' => 'sha-a'], $this->today(), true, ModelVersionLock::empty());
        $changed = $baseline->updated(['a' => 'sha-a2'], $this->today(), committed: ModelVersionLock::empty());

        self::assertSame('2026-12-10.1', (string) $changed->version('a'), 'initial is the deployed model, never the change at hand');
        self::assertSame('initial', (string) $changed->previous('a'));
    }

    public function testUpdateDropsRemovedProcesses(): void
    {
        $lock = ModelVersionLock::empty()->updated(['a' => 'sha-a', 'b' => 'sha-b'], $this->today());

        self::assertSame(['a'], array_keys($lock->updated(['a' => 'sha-a'], $this->today())->versions()));
    }

    public function testBaselineAdoptsNewProcessesAsInitial(): void
    {
        $lock = ModelVersionLock::empty()->updated(['a' => 'sha-a'], $this->today(), true);
        self::assertSame('initial', (string) $lock->version('a'));
        self::assertSame([], $lock->findings(['a' => 'sha-a']));

        $changed = $lock->updated(['a' => 'sha-a2'], $this->today());
        self::assertSame('2026-12-10.1', (string) $changed->version('a'));
        self::assertSame('initial', (string) $changed->previous('a'), 'the first change asks for a migration from initial');
    }

    public function testAnEntryWithoutFingerprintGetsOneAndKeepsItsVersion(): void
    {
        $lock = ModelVersionLock::fromJson('{"a": {"version": "2026-11-01.2"}}');
        self::assertSame(['a: no fingerprint in model-versions.json.'], $lock->findings(['a' => 'sha-a']));

        $updated = $lock->updated(['a' => 'sha-a'], $this->today());
        self::assertSame('2026-11-01.2', (string) $updated->version('a'));
        self::assertSame([], $updated->findings(['a' => 'sha-a']));
    }

    public function testFindings(): void
    {
        $lock = ModelVersionLock::empty()->updated(['a' => 'sha-a', 'gone' => 'sha-g'], $this->today());

        self::assertSame([
            'a: the model changed, but model-versions.json still says 2026-12-10.1.',
            'new: missing in model-versions.json.',
            'gone: listed in model-versions.json, but no BPMN defines it.',
        ], $lock->findings(['a' => 'sha-changed', 'new' => 'sha-n']));
    }

    public function testJsonRoundTripIsStable(): void
    {
        [$a, $b, $b2] = [str_repeat('a', 64), str_repeat('b', 64), str_repeat('c', 64)];
        $lock = ModelVersionLock::empty()
            ->updated(['b' => $b, 'a' => $a], $this->today())
            ->updated(['b' => $b2, 'a' => $a], new \DateTimeImmutable('2026-12-11'));
        $json = $lock->toJson();

        self::assertSame($json, ModelVersionLock::fromJson($json)->toJson());
        self::assertSame([
            'a' => ['version' => '2026-12-10.1', 'sha256' => $a],
            'b' => ['version' => '2026-12-11.1', 'previous' => '2026-12-10.1', 'sha256' => $b2],
        ], json_decode($json, true));
        self::assertSame("{}\n", ModelVersionLock::empty()->toJson());
    }

    /** @return iterable<string, array{string}> */
    public static function invalidFiles(): iterable
    {
        yield 'no JSON' => ['{'];
        yield 'list' => ['["a"]'];
        yield 'version missing' => ['{"a": {"sha256": "x"}}'];
        yield 'version not a string' => ['{"a": {"version": 3}}'];
        yield 'invalid version' => ['{"a": {"version": "2026-13-01.1"}}'];
        yield 'invalid previous' => ['{"a": {"version": "2026-12-01.1", "previous": "yesterday"}}'];
        yield 'sha256 not a string' => ['{"a": {"version": "2026-12-01.1", "sha256": 1}}'];
        yield 'sha256 empty' => ['{"a": {"version": "2026-12-01.1", "sha256": ""}}'];
        yield 'sha256 not hex' => ['{"a": {"version": "2026-12-01.1", "sha256": "' . str_repeat('g', 64) . '"}}'];
        yield 'sha256 too short' => ['{"a": {"version": "2026-12-01.1", "sha256": "' . str_repeat('a', 63) . '"}}'];
    }

    #[DataProvider('invalidFiles')]
    public function testInvalidFileFails(string $json): void
    {
        $this->expectException(\UnexpectedValueException::class);

        ModelVersionLock::fromJson($json);
    }

    private function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::TODAY);
    }

    /**
     * @param array<string, \Stringable> $versions
     *
     * @return array<string, string>
     */
    private static function strings(array $versions): array
    {
        return array_map('strval', $versions);
    }
}
