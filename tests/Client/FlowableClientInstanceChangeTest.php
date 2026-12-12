<?php
// file generated with AI assistance: Claude Code - 2026-12-07 12:45:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Client;

use Dmstr\Flowable\Client\FlowableClient;
use Dmstr\Flowable\Exception\FlowableApiException;
use Dmstr\Flowable\Tests\Kernel\RecordingLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The calls that change a running instance: migration (validate, migrate),
 * typed variable writes, variable delete and task update. Pins the request
 * shape (method, path, body, timeouts) and that errors map like every other
 * client call.
 */
final class FlowableClientInstanceChangeTest extends TestCase
{
    private const string BASE_URL = 'http://engine.invalid/flowable-rest';
    private const string INSTANCE_URL = self::BASE_URL . '/service/runtime/process-instances/pi-1';

    private const array DOCUMENT = [
        'toProcessDefinitionId' => 'order:2:42',
        'activityMappings' => [['fromActivityId' => 'review', 'toActivityId' => 'review_backoffice']],
        'processInstanceVariables' => ['reviewResult' => 'approved'],
    ];

    /** @var list<array{method: string, url: string, body: mixed, timeout: mixed, max_duration: mixed}> */
    private array $requests = [];

    public function testValidateSendsTheDocumentUnchanged(): void
    {
        $this->client(new MockResponse('{"validationMessages": []}'))
            ->validateProcessInstanceMigration('pi-1', self::DOCUMENT);

        self::assertCount(1, $this->requests);
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame(self::INSTANCE_URL . '/validate-migration', $this->requests[0]['url']);
        self::assertSame(self::DOCUMENT, $this->requests[0]['body']);
    }

    public function testValidateWithAnEmptyMessageListMeansCanBeMigrated(): void
    {
        self::assertSame([], $this->client(new MockResponse('{"validationMessages": []}'))
            ->validateProcessInstanceMigration('pi-1', self::DOCUMENT));
    }

    public function testValidateReturnsTheEngineMessagesAsTheyAre(): void
    {
        $messages = ['Activity review does not exist in the target definition', 'Another finding'];

        self::assertSame(
            $messages,
            $this->client(new MockResponse(json_encode(['validationMessages' => $messages], \JSON_THROW_ON_ERROR)))
                ->validateProcessInstanceMigration('pi-1', self::DOCUMENT),
        );
    }

    /** @return iterable<string, array{0: string, 1: int}> body and HTTP status of the engine's answer */
    public static function unusableValidationAnswers(): iterable
    {
        yield 'empty body' => ['', 200];
        yield 'whitespace body' => [" \n", 200];
        yield '204 without body' => ['', 204];
        yield 'not JSON' => ['<html>login</html>', 200];
        yield 'JSON null' => ['null', 200];
        yield 'JSON string' => ['"ok"', 200];
        yield 'JSON number' => ['42', 200];
        yield 'JSON list' => ['["a"]', 200];
        yield 'empty object' => ['{}', 200];
        yield 'generic stub body' => ['{"id":"stub"}', 200];
        yield 'valid false without messages' => ['{"valid": false}', 200];
        yield 'validationMessages is a string' => ['{"validationMessages": "oops"}', 200];
        yield 'validationMessages is a number' => ['{"validationMessages": 0}', 200];
        yield 'validationMessages is an object' => ['{"validationMessages": {"a": "b"}}', 200];
        yield 'validationMessages is an empty object' => ['{"validationMessages": {}}', 200];
        yield 'validationMessages is an object with key 0' => ['{"validationMessages": {"0": "a"}}', 200];
        yield 'validationMessages is null' => ['{"validationMessages": null}', 200];
        yield 'entry is an object' => ['{"validationMessages": [{"message": "structured"}]}', 200];
        yield 'entry is a number' => ['{"validationMessages": ["a", 1]}', 200];
        yield 'entry is null' => ['{"validationMessages": [null]}', 200];
    }

    #[DataProvider('unusableValidationAnswers')]
    public function testValidateWithoutAMessageListIsA502WithALoggedBodyExcerpt(string $body, int $status): void
    {
        $logger = new RecordingLogger();
        try {
            $this->client(new MockResponse($body, ['http_code' => $status]), $logger)
                ->validateProcessInstanceMigration('pi-1', self::DOCUMENT);
            self::fail('No exception');
        } catch (FlowableApiException $e) {
            $id = (string) $e->getCorrelationId();
            self::assertSame(502, $e->getStatusCode());
            self::assertSame($status, $e->getUpstreamStatus());
            self::assertMatchesRegularExpression('/\A[0-9a-f]{16}\z/', $id);
            self::assertSame(sprintf(FlowableApiException::UNUSABLE_ANSWER, $id), $e->getMessage(), 'generic: nothing of the body');
            $context = $logger->records()[0]['context'];
            self::assertSame($id, $context['correlationId']);
            self::assertSame($status, $context['upstreamStatus']);
            self::assertSame($body, $context['body']);
            self::assertSame(self::INSTANCE_URL . '/validate-migration', $context['url']);
        }
    }

    public function testTheLoggedExcerptOfAnUnusableAnswerIsBoundedTo2000Characters(): void
    {
        $logger = new RecordingLogger();
        try {
            $this->client(new MockResponse(str_repeat('x', 5000)), $logger)
                ->validateProcessInstanceMigration('pi-1', self::DOCUMENT);
            self::fail('No exception');
        } catch (FlowableApiException) {
        }

        self::assertSame(2000, \strlen($logger->records()[0]['context']['body']));
    }

    public function testMigrateSendsTheDocumentUnchanged(): void
    {
        $this->client(new MockResponse(''))->migrateProcessInstance('pi-1', self::DOCUMENT);

        self::assertCount(1, $this->requests);
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame(self::INSTANCE_URL . '/migrate', $this->requests[0]['url']);
        self::assertSame(self::DOCUMENT, $this->requests[0]['body']);
    }

    public function testMigrationCallsUseLongerTimeoutsThanTheDefault(): void
    {
        $this->client(new MockResponse('{"validationMessages": []}'))->validateProcessInstanceMigration('pi-1', self::DOCUMENT);
        $this->client(new MockResponse(''))->migrateProcessInstance('pi-1', self::DOCUMENT);
        $this->client(new MockResponse(''))->deleteProcessInstance('pi-1');

        [$validate, $migrate, $default] = $this->requests;
        self::assertGreaterThan($default['timeout'], $validate['timeout']);
        self::assertGreaterThan($default['max_duration'], $validate['max_duration']);
        self::assertGreaterThan($default['timeout'], $migrate['timeout']);
        self::assertGreaterThan($validate['max_duration'], $migrate['max_duration']);
    }

    public function testSetVariablesWritesTheCollectionWithTypes(): void
    {
        $this->client(new MockResponse('[]'))->setProcessInstanceVariables('pi-1', [
            ['name' => 'dueOn', 'type' => 'date', 'value' => '2026-12-07T00:00:00.000+0000'],
            ['name' => 'lines', 'type' => 'json', 'value' => ['a', 'b']],
            ['name' => 'approved', 'value' => true],
            ['name' => 'cleared', 'value' => null],
        ]);

        self::assertCount(1, $this->requests);
        self::assertSame('PUT', $this->requests[0]['method']);
        self::assertSame(self::INSTANCE_URL . '/variables', $this->requests[0]['url']);
        self::assertSame([
            ['name' => 'dueOn', 'value' => '2026-12-07T00:00:00.000+0000', 'type' => 'date'],
            ['name' => 'lines', 'value' => ['a', 'b'], 'type' => 'json'],
            ['name' => 'approved', 'value' => true],
            ['name' => 'cleared', 'value' => null],
        ], $this->requests[0]['body'], 'the type is sent when given and left out otherwise');
    }

    public function testSetVariablesWithAnEmptyListSendsNothing(): void
    {
        $this->client(new MockResponse('[]'))->setProcessInstanceVariables('pi-1', []);

        self::assertSame([], $this->requests);
    }

    /** @return iterable<string, array{0: list<mixed>}> */
    public static function invalidVariables(): iterable
    {
        yield 'no value key' => [[['name' => 'a']]];
        yield 'no value key next to a type' => [[['name' => 'a', 'type' => 'date']]];
        yield 'no name' => [[['value' => 1]]];
        yield 'empty name' => [[['name' => '', 'value' => 1]]];
        yield 'name not a string' => [[['name' => 5, 'value' => 1]]];
        yield 'type not a string' => [[['name' => 'a', 'type' => 1, 'value' => 1]]];
        yield 'entry not an array' => [['a']];
    }

    /** @param list<mixed> $variables */
    #[DataProvider('invalidVariables')]
    public function testSetVariablesRejectsAnInvalidEntryBeforeSending(array $variables): void
    {
        try {
            $this->client(new MockResponse('[]'))->setProcessInstanceVariables('pi-1', $variables);
            self::fail('No exception');
        } catch (\InvalidArgumentException) {
        }

        self::assertSame([], $this->requests);
    }

    public function testDeleteVariableEncodesTheNameAsOneSegment(): void
    {
        $this->client(new MockResponse('', ['http_code' => 204]))->deleteProcessInstanceVariable('pi-1', 'review result');

        self::assertSame('DELETE', $this->requests[0]['method']);
        self::assertSame(self::INSTANCE_URL . '/variables/review%20result', $this->requests[0]['url']);
    }

    /** @return iterable<string, array{0: string}> */
    public static function invalidVariableNames(): iterable
    {
        yield 'empty' => [''];
        yield 'slash' => ['a/b'];
        yield 'dot' => ['.'];
        yield 'dot dot' => ['..'];
    }

    #[DataProvider('invalidVariableNames')]
    public function testDeleteVariableRejectsANameThatIsNoSegment(string $name): void
    {
        try {
            $this->client(new MockResponse(''))->deleteProcessInstanceVariable('pi-1', $name);
            self::fail('No exception');
        } catch (BadRequestHttpException) {
        }

        self::assertSame([], $this->requests);
    }

    public function testDeleteMissingVariableIsANotFound(): void
    {
        try {
            $this->client(new MockResponse('{"message": "no variable"}', ['http_code' => 404]))
                ->deleteProcessInstanceVariable('pi-1', 'gone');
            self::fail('No exception');
        } catch (FlowableApiException $e) {
            self::assertSame(404, $e->getStatusCode());
        }
    }

    public function testUpdateTaskSendsThePayload(): void
    {
        $this->client(new MockResponse('{"id": "task-1", "assignee": "jane"}'))
            ->updateTask('task-1', ['assignee' => 'jane']);

        self::assertSame('PUT', $this->requests[0]['method']);
        self::assertSame(self::BASE_URL . '/service/runtime/tasks/task-1', $this->requests[0]['url']);
        self::assertSame(['assignee' => 'jane'], $this->requests[0]['body']);
    }

    /** @return iterable<string, array{0: \Closure(FlowableClient): mixed}> */
    public static function calls(): iterable
    {
        yield 'validate' => [static fn (FlowableClient $c) => $c->validateProcessInstanceMigration('pi-1', self::DOCUMENT)];
        yield 'migrate' => [static fn (FlowableClient $c) => $c->migrateProcessInstance('pi-1', self::DOCUMENT)];
        yield 'set variables' => [static fn (FlowableClient $c) => $c->setProcessInstanceVariables('pi-1', [['name' => 'a', 'value' => 1]])];
        yield 'delete variable' => [static fn (FlowableClient $c) => $c->deleteProcessInstanceVariable('pi-1', 'a')];
        yield 'update task' => [static fn (FlowableClient $c) => $c->updateTask('task-1', ['assignee' => 'jane'])];
    }

    /** @param \Closure(FlowableClient): mixed $call */
    #[DataProvider('calls')]
    public function testRejectedRequestIsA422(\Closure $call): void
    {
        try {
            $call($this->client(new MockResponse('{"message": "Bad request"}', ['http_code' => 400])));
            self::fail('No exception');
        } catch (FlowableApiException $e) {
            self::assertSame(422, $e->getStatusCode());
            self::assertSame(400, $e->getUpstreamStatus());
            self::assertNull($e->getCorrelationId());
        }
    }

    /** @param \Closure(FlowableClient): mixed $call */
    #[DataProvider('calls')]
    public function testBackendErrorIsA502WithALoggedCorrelationId(\Closure $call): void
    {
        $logger = new RecordingLogger();
        try {
            $call($this->client(new MockResponse('{"message": "boom"}', ['http_code' => 500]), $logger));
            self::fail('No exception');
        } catch (FlowableApiException $e) {
            self::assertSame(502, $e->getStatusCode());
            self::assertNotNull($e->getCorrelationId());
            self::assertSame($e->getCorrelationId(), $logger->records()[0]['context']['correlationId'] ?? null);
        }
    }

    /** @param \Closure(FlowableClient): mixed $call */
    #[DataProvider('calls')]
    public function testTransportErrorIsA504(\Closure $call): void
    {
        try {
            $call($this->client(new MockResponse('', ['error' => 'connection refused'])));
            self::fail('No exception');
        } catch (FlowableApiException $e) {
            self::assertSame(504, $e->getStatusCode());
            self::assertNull($e->getUpstreamStatus());
        }
    }

    /** @return iterable<string, array{0: \Closure(FlowableClient): mixed}> */
    public static function callsWithAnInvalidId(): iterable
    {
        yield 'validate' => [static fn (FlowableClient $c) => $c->validateProcessInstanceMigration('../pi-1', self::DOCUMENT)];
        yield 'migrate' => [static fn (FlowableClient $c) => $c->migrateProcessInstance('pi/1', self::DOCUMENT)];
        yield 'set variables' => [static fn (FlowableClient $c) => $c->setProcessInstanceVariables('', [['name' => 'a', 'value' => 1]])];
        yield 'delete variable' => [static fn (FlowableClient $c) => $c->deleteProcessInstanceVariable('pi%2F1', 'a')];
        yield 'update task' => [static fn (FlowableClient $c) => $c->updateTask('..', ['assignee' => 'jane'])];
    }

    /** @param \Closure(FlowableClient): mixed $call */
    #[DataProvider('callsWithAnInvalidId')]
    public function testAnInvalidIdIsRejectedBeforeSending(\Closure $call): void
    {
        try {
            $call($this->client(new MockResponse('')));
            self::fail('No exception');
        } catch (BadRequestHttpException) {
        }

        self::assertSame([], $this->requests);
    }

    private function client(MockResponse $response, ?RecordingLogger $logger = null): FlowableClient
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($response): ResponseInterface {
            $body = $options['body'] ?? '';
            $this->requests[] = [
                'method' => $method,
                'url' => $url,
                'body' => \is_string($body) && $body !== '' ? json_decode($body, true) : null,
                'timeout' => $options['timeout'] ?? null,
                'max_duration' => $options['max_duration'] ?? null,
            ];

            return $response;
        });

        return new FlowableClient($http, self::BASE_URL, 'basic', 'u', 'p', null, true, $logger ?? new RecordingLogger());
    }
}
