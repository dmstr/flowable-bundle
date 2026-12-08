<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Migration;

use Dmstr\Flowable\Client\FlowableClientInterface;
use Dmstr\Flowable\Migration\ProcessDefinitionVersion;
use Dmstr\Flowable\Migration\VersionFileResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VersionFileResolverTest extends TestCase
{
    public function testReadsTheVersionOfEachDefinitionNewestFirst(): void
    {
        $engine = (new FakeMigrationEngine())
            ->deploy('orderProcess', 'def-1', 1)
            ->deploy('orderProcess', 'def-3', 3, '2026-12-20.1')
            ->deploy('orderProcess', 'def-2', 2, '2026-12-10.1')
            ->deploy('otherProcess', 'other-1', 1, '2026-12-10.1')
            ->withFile('def-2', '{"orderProcess": {"version": "2026-12-10.1", "sha256": "' . str_repeat('0', 64) . '"}}');

        $definitions = (new VersionFileResolver())->definitions($engine->wire(self::createStub(FlowableClientInterface::class)), 'orderProcess');

        self::assertSame(
            [['def-3', 3, '2026-12-20.1'], ['def-2', 2, '2026-12-10.1'], ['def-1', 1, 'initial']],
            array_map(static fn (ProcessDefinitionVersion $d): array => [$d->id, $d->engineVersion, (string) $d->modelVersion], $definitions),
        );
    }

    public function testFileWithoutTheProcessMeansInitial(): void
    {
        $engine = (new FakeMigrationEngine())->deploy('orderProcess', 'def-1', 1)->withFile('def-1', '{"otherProcess": {"version": "2026-12-10.1"}}');

        $definitions = (new VersionFileResolver())->definitions($engine->wire(self::createStub(FlowableClientInterface::class)), 'orderProcess');

        self::assertTrue($definitions[0]->modelVersion->isInitial());
    }

    public function testReadsEachDeploymentOnce(): void
    {
        $client = $this->createMock(FlowableClientInterface::class);
        $client->method('listProcessDefinitions')->willReturn(['data' => [['id' => 'def-1', 'version' => 1, 'deploymentId' => 'dep']], 'total' => 1]);
        $client->expects(self::once())->method('getDeploymentResource')->with('dep', 'model-versions.json')->willReturn(null);
        $resolver = new VersionFileResolver();

        $resolver->definitions($client, 'orderProcess');
        $resolver->definitions($client, 'orderProcess');
    }

    public function testTheCacheSeparatesEngines(): void
    {
        $first = (new FakeMigrationEngine())->deploy('orderProcess', 'def-1', 1, '2026-12-10.1');
        $second = (new FakeMigrationEngine())->deploy('orderProcess', 'def-1', 1, '2026-12-20.1');
        $resolver = new VersionFileResolver();
        $clientA = self::createStub(FlowableClientInterface::class);
        $clientA->method('getEndpoint')->willReturn('https://engine-a/flowable-rest');
        $clientB = self::createStub(FlowableClientInterface::class);
        $clientB->method('getEndpoint')->willReturn('https://engine-b/flowable-rest');

        $a = $resolver->definitions($first->wire($clientA), 'orderProcess');
        $b = $resolver->definitions($second->wire($clientB), 'orderProcess');

        self::assertSame('2026-12-10.1', (string) $a[0]->modelVersion);
        self::assertSame('2026-12-20.1', (string) $b[0]->modelVersion, 'same deployment id, other engine');
    }

    /** @return iterable<string, array{string}> */
    public static function invalidFiles(): iterable
    {
        yield 'no JSON' => ['{'];
        yield 'not an object' => ['"2026-12-10.1"'];
        yield 'integer version' => ['{"orderProcess": {"version": 3}}'];
        yield 'invalid version' => ['{"orderProcess": {"version": "2026-12-10"}}'];
    }

    #[DataProvider('invalidFiles')]
    public function testInvalidFileFails(string $content): void
    {
        $engine = (new FakeMigrationEngine())->deploy('orderProcess', 'def-1', 1)->withFile('def-1', $content);

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Deployment dep-def-1: model-versions.json');
        (new VersionFileResolver())->definitions($engine->wire(self::createStub(FlowableClientInterface::class)), 'orderProcess');
    }
}
