<?php
// file generated with AI assistance: Claude Code - 2026-12-15 08:25:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Http;

use Dmstr\Flowable\Tests\Kernel\TestPermissionVoter as P;
use Symfony\Component\HttpFoundation\Response;

/**
 * `dmstr_flowable.forms.validate_input`: the body of a task completion and
 * of a process start is validated against the form schema the `input_schema`
 * endpoints deliver, so the form's rules hold for a direct API call.
 *
 *  - on: a violation of the form (missing required field, wrong type,
 *    unknown enum value) is a 422 and no write reaches the engine; valid
 *    input passes; the explicit variable list is validated like the map;
 *    a task or definition without a form is completed or started as before;
 *  - off (the default): only the static input file is checked, the same
 *    bodies pass.
 *
 * The form data is the shape of the engine's `/form/form-data` answer
 * (`formProperties`), as in {@see InputSchemaEndpointTest}.
 */
final class FormInputValidationTest extends ApiTestCase
{
    private const string FORM_DATA = '/service/form/form-data';

    private const array FORM_PROPERTIES = [
        'formProperties' => [
            ['id' => 'approved', 'name' => 'Approved', 'type' => 'boolean', 'required' => true],
            ['id' => 'comment', 'name' => 'Comment', 'type' => 'string', 'required' => false],
        ],
    ];

    private const string COMPLETE = self::FLOWABLE . '/tasks/t1/complete';
    private const string START = self::FLOWABLE . '/process_definitions/order:1:5/start';

    // --- switched on -------------------------------------------------------------------

    /**
     * @param array<string, mixed> $body
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('violations')]
    public function testCompleteRejectsABodyThatViolatesTheForm(array $body): void
    {
        $this->withValidation();
        $this->engine()->withResponse(self::FORM_DATA, self::FORM_PROPERTIES, 'GET');

        $response = $this->post(self::COMPLETE, P::TASK_COMPLETE, $body);

        self::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame([], $this->engineWrites(), 'no write may reach the engine');
    }

    /**
     * @param array<string, mixed> $body
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('violations')]
    public function testStartRejectsABodyThatViolatesTheForm(array $body): void
    {
        $this->withValidation();
        $this->engine()->withResponse(self::FORM_DATA, self::FORM_PROPERTIES, 'GET');

        $response = $this->post(self::START, P::PROCESS_START, $body);

        self::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame([], $this->engineWrites(), 'no write may reach the engine');
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function violations(): iterable
    {
        yield 'required field missing' => [['variables' => ['comment' => 'ok']]];
        yield 'no variables at all' => [[]];
        yield 'string for a boolean' => [['variables' => ['approved' => 'true']]];
        yield 'number for a string' => [['variables' => ['approved' => true, 'comment' => 5]]];
        yield 'list form, required field missing' => [['variables' => [['name' => 'comment', 'value' => 'ok']]]];
        yield 'list form, wrong type' => [['variables' => [['name' => 'approved', 'value' => 'yes', 'type' => 'string']]]];
        yield 'list form, name given twice' => [['variables' => [
            ['name' => 'approved', 'value' => 'yes'],
            ['name' => 'approved', 'value' => true],
        ]]];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('validBodies')]
    public function testCompleteAcceptsABodyThatFitsTheForm(array $body): void
    {
        $this->withValidation();
        $this->engine()->withResponse(self::FORM_DATA, self::FORM_PROPERTIES, 'GET');

        $response = $this->post(self::COMPLETE, P::TASK_COMPLETE, $body);

        self::assertSame(204, $response->getStatusCode(), (string) $response->getContent());
        self::assertCount(1, $this->engineWrites());
    }

    /**
     * @param array<string, mixed> $body
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('validBodies')]
    public function testStartAcceptsABodyThatFitsTheForm(array $body): void
    {
        $this->withValidation();
        $this->engine()->withResponse(self::FORM_DATA, self::FORM_PROPERTIES, 'GET');

        $response = $this->post(self::START, P::PROCESS_START, $body);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        self::assertCount(1, $this->engineWrites());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function validBodies(): iterable
    {
        yield 'map' => [['variables' => ['approved' => true, 'comment' => 'ok']]];
        yield 'map, optional field left out' => [['variables' => ['approved' => false]]];
        yield 'list' => [['variables' => [
            ['name' => 'approved', 'value' => true, 'type' => 'boolean'],
            ['name' => 'comment', 'value' => 'ok'],
        ]]];
    }

    public function testWithoutAFormTheStaticInputFileStaysTheOnlyContract(): void
    {
        $this->withValidation();
        // The default engine answer carries neither formKey nor formProperties

        $complete = $this->post(self::COMPLETE, P::TASK_COMPLETE, ['variables' => ['anything' => 'goes']]);
        $start = $this->post(self::START, P::PROCESS_START, ['variables' => ['anything' => 'goes']]);

        self::assertSame(204, $complete->getStatusCode(), (string) $complete->getContent());
        self::assertSame(201, $start->getStatusCode(), (string) $start->getContent());
    }

    // --- switched off (default) --------------------------------------------------------

    public function testOffByDefaultTheFormIsNotEnforced(): void
    {
        $this->engine()->withResponse(self::FORM_DATA, self::FORM_PROPERTIES, 'GET');

        $complete = $this->post(self::COMPLETE, P::TASK_COMPLETE, ['variables' => ['approved' => 'true']]);
        $start = $this->post(self::START, P::PROCESS_START, ['variables' => ['comment' => 5]]);

        self::assertSame(204, $complete->getStatusCode(), (string) $complete->getContent());
        self::assertSame(201, $start->getStatusCode(), (string) $start->getContent());
        foreach ($this->engine()->requests as $request) {
            self::assertStringEndsNotWith(self::FORM_DATA, $request['path'], 'the form is not even read');
        }
    }

    // --- helpers -----------------------------------------------------------------------

    private function withValidation(): void
    {
        $this->useKernelVariant(['forms' => ['validate_input' => true]]);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(string $uri, string $permission, array $body): Response
    {
        return $this->requestAs('POST', $uri, [P::roleFor($permission)], $body);
    }

    /**
     * @return list<array<string, mixed>> the non-GET requests the engine received
     */
    private function engineWrites(): array
    {
        return array_values(array_filter(
            $this->engine()->requests,
            static fn (array $request): bool => 'GET' !== strtoupper((string) $request['method']),
        ));
    }
}
