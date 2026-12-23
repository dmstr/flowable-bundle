<?php
// file generated with AI assistance: Claude Code - 2026-12-23 12:15:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Client;

use Dmstr\Flowable\Client\FlowableClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The engine answers a deployment upload only when it has parsed and stored
 * everything, so the upload must not run into the short idle timeout of the
 * other calls: the caller would get a 504 for a deployment the engine may
 * still commit.
 */
final class FlowableClientDeploymentTimeoutTest extends TestCase
{
    /** @var list<array{timeout: mixed, max_duration: mixed}> */
    private array $requests = [];

    /**
     * @return iterable<string, array{\Closure(FlowableClient): mixed}>
     */
    public static function uploads(): iterable
    {
        yield 'process' => [static fn (FlowableClient $c) => $c->createDeployment('order.bar', 'x')];
        yield 'DMN' => [static fn (FlowableClient $c) => $c->createDmnDeployment('discount.dmn', '<x/>')];
        yield 'event registry' => [static fn (FlowableClient $c) => $c->createEventDeployment('orderCreated.event', '{}')];
    }

    /** @param \Closure(FlowableClient): mixed $upload */
    #[DataProvider('uploads')]
    public function testAnUploadUsesLongerTimeoutsThanTheDefault(\Closure $upload): void
    {
        $client = $this->client();
        $client->listDeployments();
        $upload($client);

        self::assertCount(2, $this->requests);
        [$default, $deployment] = $this->requests;
        self::assertSame(['timeout' => 3.0, 'max_duration' => 15.0], $default, 'the other calls keep the short defaults');
        self::assertSame(['timeout' => 30.0, 'max_duration' => 60.0], $deployment);
    }

    private function client(): FlowableClient
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): ResponseInterface {
            $this->requests[] = [
                'timeout' => $options['timeout'] ?? null,
                'max_duration' => $options['max_duration'] ?? null,
            ];

            return new MockResponse('{"id":"dep-1"}');
        });

        return new FlowableClient($http, 'http://engine.invalid/flowable-rest', 'basic', 'u', 'p', null);
    }
}
