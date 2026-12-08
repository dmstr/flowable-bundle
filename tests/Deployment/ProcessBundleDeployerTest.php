<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Deployment;

use Dmstr\Flowable\Client\FlowableClientInterface;
use Dmstr\Flowable\Deployment\ProcessBundle;
use Dmstr\Flowable\Deployment\ProcessBundleDeployer;
use Dmstr\Flowable\Migration\ModelVersionLock;
use Dmstr\Flowable\Service\FlowableAuditLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;

/**
 * What the deployer promises a deployment job that runs on every release:
 * unchanged models deploy nothing, each resource reaches its own engine
 * repository, the `.bar` is flat and goes last, and every upload is audited.
 */
#[CoversClass(ProcessBundleDeployer::class)]
#[CoversClass(ProcessBundle::class)]
final class ProcessBundleDeployerTest extends TestCase
{
    private const string MARKER = 'deployment-checksum.txt';

    /** @var list<string> */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            BundleDirectory::remove($directory);
        }
    }

    public function testSplitLayoutIsGroupedByRepository(): void
    {
        $bundle = ProcessBundle::fromDirectory($this->split());

        self::assertSame(['order.bpmn20.xml', 'order-start.schema.json'], self::names($bundle->bpmnFiles()));
        self::assertSame(['discount.dmn'], self::names($bundle->dmnFiles()));
        self::assertSame(['order.event', 'order.channel'], self::names($bundle->eventFiles()));
        self::assertSame(basename($bundle->directory), $bundle->name);
    }

    public function testFlatLayoutFindsTheSameKindsOfFile(): void
    {
        $bundle = ProcessBundle::fromDirectory($this->flat());

        self::assertSame(['order.bpmn20.xml', 'order.schema.json'], self::names($bundle->bpmnFiles()));
        self::assertSame(['discount.dmn'], self::names($bundle->dmnFiles()));
        self::assertSame(['order.event'], self::names($bundle->eventFiles()));
    }

    public function testNameCanBeGiven(): void
    {
        self::assertSame('orders', ProcessBundle::fromDirectory($this->split(), ' orders ')->name);
    }

    public function testDirectoryWithoutModelsIsAnError(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/No deployable models/');

        ProcessBundle::fromDirectory($this->directories[] = BundleDirectory::write(['readme.txt' => 'x']));
    }

    public function testMissingDirectoryIsAnError(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Not a directory/');

        ProcessBundle::fromDirectory(sys_get_temp_dir() . '/does-not-exist-' . bin2hex(random_bytes(4)));
    }

    public function testArchiveIsFlatAndHoldsProcessResourcesAndTheMarker(): void
    {
        $bundle = ProcessBundle::fromDirectory($this->split())->withGeneratedResource('generated.json', '{"a": 1}');

        $entries = self::entries($bundle->archive(self::MARKER));

        self::assertSame([self::MARKER, 'generated.json', 'order-start.schema.json', 'order.bpmn20.xml'], array_keys($entries));
        self::assertSame($bundle->marker(), $entries[self::MARKER]);
        self::assertSame('{"a": 1}', $entries['generated.json']);
    }

    public function testTheMarkerNameMustNotCollideWithAResource(): void
    {
        $this->expectException(\LogicException::class);

        ProcessBundle::fromDirectory($this->split())->archive('order.bpmn20.xml');
    }

    public function testEveryResourceGoesToItsOwnRepositoryWithTheBarLast(): void
    {
        $bundle = ProcessBundle::fromDirectory($this->split(), 'orders');
        $calls = [];
        $client = $this->createStub(FlowableClientInterface::class);
        $client->method('listDeployments')->willReturn(['data' => []]);
        foreach (['createDmnDeployment' => 'dmn', 'createEventDeployment' => 'event', 'createDeployment' => 'bar'] as $method => $kind) {
            $client->method($method)->willReturnCallback(static function (string $filename, string $content, array $fields) use (&$calls, $kind): array {
                $calls[] = [$kind, $filename, $fields];

                return ['id' => $kind . '-1'];
            });
        }

        self::assertTrue($this->deployer()->deploy($client, $bundle, 'user-1'));

        self::assertSame(
            [['dmn', 'discount.dmn'], ['event', 'order.event'], ['event', 'order.channel'], ['bar', 'orders.bar']],
            array_map(static fn (array $call): array => [$call[0], $call[1]], $calls),
            'DMN and events first, the .bar last: it carries the marker',
        );
        self::assertSame(['deployment-name' => 'orders'], $calls[0][2]);
        self::assertSame(['deploymentName' => 'orders'], $calls[1][2], 'the event registry reads camelCase from the query string');
        self::assertSame(['deployment-name' => 'orders'], $calls[3][2]);
    }

    public function testTheArchiveFileNameIsSanitizedTheDeploymentNameIsNot(): void
    {
        $bundle = ProcessBundle::fromDirectory($this->split(), 'order process/v2');
        $calls = [];
        $client = $this->createStub(FlowableClientInterface::class);
        $client->method('listDeployments')->willReturn(['data' => []]);
        $client->method('createDeployment')->willReturnCallback(static function (string $filename, string $content, array $fields) use (&$calls): array {
            $calls[] = [$filename, $fields];

            return ['id' => 'bar-1'];
        });

        $this->deployer()->deploy($client, $bundle, 'user-1');

        self::assertSame([['order-process-v2.bar', ['deployment-name' => 'order process/v2']]], $calls);
    }

    public function testEveryUploadIsAudited(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<array{string, array<string, mixed>}> */
            public array $records = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->records[] = [(string) $message, $context];
            }
        };
        $client = $this->createStub(FlowableClientInterface::class);
        $client->method('listDeployments')->willReturn(['data' => []]);
        $client->method('createDmnDeployment')->willReturn(['id' => 'd-1']);
        $client->method('createEventDeployment')->willReturn(['id' => 'e-1']);
        $client->method('createDeployment')->willReturn(['id' => 'p-1']);

        (new ProcessBundleDeployer(new FlowableAuditLogger($logger), self::MARKER))
            ->deploy($client, ProcessBundle::fromDirectory($this->split(), 'orders'), 'user-1');

        $successes = array_values(array_filter($logger->records, static fn (array $r): bool => 'success' === ($r[1]['state'] ?? null)));
        self::assertSame(
            ['flowable.dmn.deployment.upload', 'flowable.event_deployment.upload', 'flowable.event_deployment.upload', 'flowable.deployment.upload'],
            array_map(static fn (array $r): string => $r[0], $successes),
        );
        self::assertSame('orders.bar', $successes[3][1]['file'] ?? null);
        self::assertSame('p-1', $successes[3][1]['deployment'] ?? null);
        foreach ($logger->records as [, $context]) {
            self::assertSame('user-1', $context['actor'] ?? null);
            self::assertSame('orders', $context['bundle'] ?? null);
        }
    }

    public function testTheIdempotencyLookupAsksForTheNewestDeploymentOfThatName(): void
    {
        $client = $this->createMock(FlowableClientInterface::class);
        $client->expects(self::once())->method('listDeployments')
            ->with(['name' => 'orders', 'sort' => 'deployTime', 'order' => 'desc', 'size' => 1])
            ->willReturn(['data' => []]);
        $client->method('createDeployment')->willReturn([]);

        $this->deployer()->deploy($client, ProcessBundle::fromDirectory($this->flat(), 'orders'), null);
    }

    public function testUnchangedModelsAreNotDeployedAgain(): void
    {
        $bundle = ProcessBundle::fromDirectory($this->split());
        $client = $this->createMock(FlowableClientInterface::class);
        $client->method('listDeployments')->willReturn(['data' => [['id' => 'dep-1']]]);
        $client->expects(self::once())->method('getDeploymentResource')->with('dep-1', self::MARKER)->willReturn($bundle->marker());
        $client->expects(self::never())->method('createDeployment');
        $client->expects(self::never())->method('createDmnDeployment');
        $client->expects(self::never())->method('createEventDeployment');

        self::assertFalse($this->deployer()->deploy($client, $bundle, null));
    }

    public function testADeploymentWithADifferentOrNoMarkerCountsAsChanged(): void
    {
        foreach ([ProcessBundle::MARKER_PREFIX . str_repeat('0', 64), null] as $stored) {
            $client = $this->createMock(FlowableClientInterface::class);
            $client->method('listDeployments')->willReturn(['data' => [['id' => 'dep-1']]]);
            $client->method('getDeploymentResource')->willReturn($stored);
            $client->expects(self::once())->method('createDeployment')->willReturn([]);

            self::assertTrue($this->deployer()->deploy($client, ProcessBundle::fromDirectory($this->flat()), null));
        }
    }

    public function testForceDeploysWithoutAskingTheEngine(): void
    {
        $client = $this->createMock(FlowableClientInterface::class);
        $client->expects(self::never())->method('listDeployments');
        $client->expects(self::once())->method('createDeployment')->willReturn([]);

        self::assertTrue($this->deployer()->deploy($client, ProcessBundle::fromDirectory($this->flat()), null, true));
    }

    /** @return iterable<string, array{string}> */
    public static function modelFiles(): iterable
    {
        yield 'BPMN' => ['bpmn/order.bpmn20.xml'];
        yield 'form schema' => ['bpmn/order-start.schema.json'];
        yield 'DMN' => ['dmn/discount.dmn'];
        yield 'event' => ['event-registry/order.event'];
        yield 'channel' => ['event-registry/order.channel'];
    }

    #[DataProvider('modelFiles')]
    public function testTheMarkerCoversEveryModelFile(string $relativePath): void
    {
        $directory = $this->split();
        $before = ProcessBundle::fromDirectory($directory)->marker();
        file_put_contents($directory . '/' . $relativePath, "\n", \FILE_APPEND);

        self::assertNotSame($before, ProcessBundle::fromDirectory($directory)->marker());
    }

    public function testTheMarkerIsStableAndCoversGeneratedResources(): void
    {
        $directory = $this->split();
        $plain = ProcessBundle::fromDirectory($directory);
        $first = $plain->withGeneratedResource('generated.json', 'v1');

        self::assertSame($plain->marker(), ProcessBundle::fromDirectory($directory)->marker());
        self::assertNotSame($plain->marker(), $first->marker());
        self::assertSame($first->marker(), ProcessBundle::fromDirectory($directory)->withGeneratedResource('generated.json', 'v1')->marker());
        self::assertNotSame($first->marker(), $plain->withGeneratedResource('generated.json', 'v2')->marker());
    }

    /** @return iterable<string, array{string}> */
    public static function takenNames(): iterable
    {
        yield 'model file' => ['order.bpmn20.xml'];
        yield 'DMN file' => ['discount.dmn'];
        yield 'version file' => [ModelVersionLock::FILE];
        yield 'not flat' => ['sub/generated.json'];
        yield 'empty' => [''];
        yield 'new BPMN' => ['generated.bpmn20.xml'];
        yield 'new BPMN, upper case' => ['GENERATED.BPMN'];
        yield 'new DMN' => ['generated.dmn.xml'];
        yield 'new CMMN' => ['generated.cmmn'];
    }

    #[DataProvider('takenNames')]
    public function testAGeneratedResourceCannotTakeAnExistingName(string $filename): void
    {
        $this->expectException(\LogicException::class);

        ProcessBundle::fromDirectory($this->split())->withGeneratedResource($filename, 'x');
    }

    public function testABundleWithoutBpmnCannotCarryAGeneratedResourceNorTrackChanges(): void
    {
        $bundle = ProcessBundle::fromDirectory($this->directories[] = BundleDirectory::write(['dmn/discount.dmn' => '<definitions/>']));

        self::assertFalse($this->deployer()->canTrackChanges($bundle));
        $this->expectException(\LogicException::class);
        $bundle->withGeneratedResource('generated.json', 'x');
    }

    public function testABundleWithoutBpmnIsDeployedOnEveryRun(): void
    {
        $client = $this->createMock(FlowableClientInterface::class);
        $client->expects(self::never())->method('listDeployments');
        $client->expects(self::once())->method('createDmnDeployment')->willReturn([]);
        $client->expects(self::never())->method('createDeployment');

        $bundle = ProcessBundle::fromDirectory($this->directories[] = BundleDirectory::write(['dmn/discount.dmn' => '<definitions/>']));
        self::assertTrue($this->deployer()->deploy($client, $bundle, null));
    }

    public function testAMatchingVersionFileTravelsInTheArchiveAndCountsTowardsTheMarker(): void
    {
        $directory = $this->split();
        $before = ProcessBundle::fromDirectory($directory)->marker();
        $lock = $this->writeLock($directory);
        $bundle = ProcessBundle::fromDirectory($directory);

        self::assertNotSame($before, $bundle->marker());
        self::assertSame($lock, self::entries($bundle->archive(self::MARKER))[ModelVersionLock::FILE] ?? null);

        $client = $this->createMock(FlowableClientInterface::class);
        $client->method('listDeployments')->willReturn(['data' => []]);
        $client->expects(self::once())->method('createDeployment')->willReturn([]);
        self::assertTrue($this->deployer()->deploy($client, $bundle, null));
    }

    public function testAVersionFileThatDoesNotMatchTheModelsStopsTheDeploymentBeforeAnyUpload(): void
    {
        $directory = $this->split();
        $this->writeLock($directory);
        file_put_contents($directory . '/bpmn/order.bpmn20.xml', BundleDirectory::bpmn(['orderProcess' => 'Approve']));

        $client = $this->createMock(FlowableClientInterface::class);
        $client->expects(self::never())->method('listDeployments');
        $client->expects(self::never())->method('createDmnDeployment');
        $client->expects(self::never())->method('createEventDeployment');
        $client->expects(self::never())->method('createDeployment');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('orderProcess: the model changed, but model-versions.json still says 2026-12-10.1.');
        $this->deployer()->deploy($client, ProcessBundle::fromDirectory($directory), null, true);
    }

    public function testTheVersionFileNameIsNoMarkerName(): void
    {
        $this->expectException(\LogicException::class);

        ProcessBundle::fromDirectory($this->split())->archive(ModelVersionLock::FILE);
    }

    private function writeLock(string $directory): string
    {
        $bundle = ProcessBundle::fromDirectory($directory);
        $json = ModelVersionLock::empty()
            ->updated(ModelVersionLock::fingerprintsOfFiles($bundle->bpmnFiles()), new \DateTimeImmutable('2026-12-10'))
            ->toJson();
        file_put_contents($directory . '/' . ModelVersionLock::FILE, $json);

        return $json;
    }

    private function deployer(): ProcessBundleDeployer
    {
        return new ProcessBundleDeployer(new FlowableAuditLogger(new NullLogger()), self::MARKER);
    }

    private function split(): string
    {
        return $this->directories[] = BundleDirectory::split();
    }

    private function flat(): string
    {
        return $this->directories[] = BundleDirectory::flat();
    }

    /** @return array<string, string> entry name => content, sorted by name */
    private static function entries(string $archive): array
    {
        $path = tempnam(sys_get_temp_dir(), 'bar-test-');
        self::assertNotFalse($path);
        try {
            file_put_contents($path, $archive);
            $zip = new \ZipArchive();
            self::assertTrue($zip->open($path));
            $entries = [];
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $name = (string) $zip->getNameIndex($i);
                $entries[$name] = (string) $zip->getFromIndex($i);
            }
            $zip->close();
        } finally {
            @unlink($path);
        }
        ksort($entries);

        return $entries;
    }

    /**
     * @param list<string> $files
     *
     * @return list<string>
     */
    private static function names(array $files): array
    {
        return array_map('basename', $files);
    }
}
