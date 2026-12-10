<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Migration;

use Dmstr\Flowable\Migration\ModelVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModelVersionTest extends TestCase
{
    public function testParsesAndPrintsBothForms(): void
    {
        self::assertSame('2026-12-02.1', (string) ModelVersion::fromString('2026-12-02.1'));
        self::assertSame('2026-12-02.12', (string) ModelVersion::fromString('2026-12-02.12'));
        self::assertSame('initial', (string) ModelVersion::fromString('initial'));
        self::assertTrue(ModelVersion::fromString('initial')->isInitial());
        self::assertFalse(ModelVersion::fromString('2026-12-02.1')->isInitial());
    }

    /** @return iterable<string, array{string}> */
    public static function invalid(): iterable
    {
        yield 'without number' => ['2026-12-02'];
        yield 'number zero' => ['2026-12-02.0'];
        yield 'leading zero' => ['2026-12-02.01'];
        yield 'no real date' => ['2026-02-30.1'];
        yield 'integer' => ['3'];
        yield 'other case' => ['Initial'];
        yield 'empty' => [''];
        yield 'surrounding space' => [' 2026-12-02.1'];
    }

    #[DataProvider('invalid')]
    public function testRejectsAnythingElse(string $version): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ModelVersion::fromString($version);
    }

    public function testComparesByDateThenNumberAsInteger(): void
    {
        $ordered = ['initial', '2026-11-30.5', '2026-12-02.2', '2026-12-02.10', '2027-01-01.1'];
        $shuffled = array_reverse($ordered);
        $versions = array_map(ModelVersion::fromString(...), $shuffled);
        usort($versions, static fn (ModelVersion $a, ModelVersion $b): int => $a->compare($b));

        self::assertSame($ordered, array_map('strval', $versions));
        self::assertTrue(ModelVersion::fromString('2026-12-02.1')->equals(ModelVersion::fromString('2026-12-02.1')));
        self::assertTrue(ModelVersion::initial()->equals(ModelVersion::fromString('initial')));
    }

    public function testNextCountsOnTheSameDayAndStartsAtOneOnANewDay(): void
    {
        $today = new \DateTimeImmutable('2026-12-10');

        self::assertSame('2026-12-10.1', (string) ModelVersion::initial()->next($today));
        self::assertSame('2026-12-10.1', (string) ModelVersion::fromString('2026-11-15.3')->next($today));
        self::assertSame('2026-12-10.3', (string) ModelVersion::fromString('2026-12-10.2')->next($today));
        self::assertSame('2026-12-11.2', (string) ModelVersion::fromString('2026-12-11.1')->next($today), 'a clock behind still counts up');
    }
}
