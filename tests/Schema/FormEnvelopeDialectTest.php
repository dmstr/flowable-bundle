<?php

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Schema;

use Dmstr\Flowable\Client\FlowableClientInterface;
use Dmstr\Flowable\Controller\ProcessDefinitionStartInputSchemaController;
use Dmstr\Flowable\Schema\FormSchemaDialect;
use Dmstr\Flowable\Schema\StartFormInputSchemaResolver;
use Dmstr\Flowable\Schema\TaskFormInputSchemaResolver;
use Dmstr\Flowable\Schema\TaskFormSchemaSourceInterface;
use Dmstr\Flowable\Service\TaskInputSchema;
use Dmstr\Flowable\Tests\State\StateTestCase;
use Dmstr\OpenApiJsonSchema\Interface\InputSchemaResolverInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The `$schema` at the root of the runtime form envelopes (task form, start
 * form and their open "no form" fallbacks):
 *
 *  - a dialect the form schema declares moves to the envelope root and is
 *    removed from `properties.variables`, unchanged;
 *  - a form schema that declares none gets the configured default, which is
 *    draft-07 when nothing is configured.
 */
final class FormEnvelopeDialectTest extends StateTestCase
{
    private const string DRAFT_2020_12 = 'https://json-schema.org/draft/2020-12/schema';
    private const string DRAFT_2019_09 = 'https://json-schema.org/draft/2019-09/schema';

    private const array FIELDS = [
        'type' => 'object',
        'properties' => ['approved' => ['type' => 'boolean']],
        'required' => ['approved'],
    ];

    // --- FormSchemaDialect ---------------------------------------------------------------

    public function testDeclaredDialectIsSplitOffTheFields(): void
    {
        [$dialect, $fields] = (new FormSchemaDialect())->split(['$schema' => self::DRAFT_2020_12] + self::FIELDS);

        self::assertSame(self::DRAFT_2020_12, $dialect);
        self::assertSame(self::FIELDS, $fields);
    }

    public function testDeclaredDialectWinsOverAConfiguredDefault(): void
    {
        [$dialect] = (new FormSchemaDialect(self::DRAFT_2019_09))->split(['$schema' => self::DRAFT_2020_12] + self::FIELDS);

        self::assertSame(self::DRAFT_2020_12, $dialect);
    }

    public function testPaddedDeclarationIsHoistedUnchanged(): void
    {
        [$dialect, $fields] = (new FormSchemaDialect())->split(['$schema' => ' '.self::DRAFT_2020_12.' '] + self::FIELDS);

        self::assertSame(' '.self::DRAFT_2020_12.' ', $dialect);
        self::assertSame(self::FIELDS, $fields);
    }

    public function testUndeclaredDialectIsTheDefaultDraft07(): void
    {
        [$dialect, $fields] = (new FormSchemaDialect())->split(self::FIELDS);

        self::assertSame('http://json-schema.org/draft-07/schema#', $dialect);
        self::assertSame(self::FIELDS, $fields);
    }

    public function testUndeclaredDialectIsTheConfiguredDefault(): void
    {
        [$dialect] = (new FormSchemaDialect(self::DRAFT_2020_12))->split(self::FIELDS);

        self::assertSame(self::DRAFT_2020_12, $dialect);
    }

    /**
     * A `$schema` that is not a non-blank string is no declaration: it stays
     * under `variables` untouched and the default is used.
     */
    #[DataProvider('nonDeclarations')]
    public function testNonStringOrEmptyDialectIsNoDeclaration(mixed $value): void
    {
        $fields = ['$schema' => $value] + self::FIELDS;

        [$dialect, $kept] = (new FormSchemaDialect(self::DRAFT_2019_09))->split($fields);

        self::assertSame(self::DRAFT_2019_09, $dialect);
        self::assertSame($fields, $kept);
    }

    /** @return iterable<string, array{mixed}> */
    public static function nonDeclarations(): iterable
    {
        yield 'empty string' => [''];
        yield 'blank string' => ["  \t "];
        yield 'true' => [true];
        yield 'null' => [null];
        yield 'number' => [7];
        yield 'array' => [[self::DRAFT_2020_12]];
    }

    // --- task form -------------------------------------------------------------------------

    public function testTaskFormDeclaredDialectIsHoistedToTheRoot(): void
    {
        $schema = $this->taskEnvelope(['$schema' => self::DRAFT_2020_12] + self::FIELDS);

        self::assertSame(self::DRAFT_2020_12, $schema['$schema']);
        self::assertArrayNotHasKey('$schema', $schema['properties']['variables']);
        self::assertSame(self::FIELDS, $schema['properties']['variables']);
    }

    public function testTaskFormWithoutDeclarationGetsDraft07(): void
    {
        $schema = $this->taskEnvelope(self::FIELDS);

        self::assertSame(FormSchemaDialect::DRAFT_07, $schema['$schema']);
        self::assertArrayNotHasKey('$schema', $schema['properties']['variables']);
    }

    public function testTaskFormWithoutDeclarationGetsTheConfiguredDefault(): void
    {
        $schema = $this->taskEnvelope(self::FIELDS, new FormSchemaDialect(self::DRAFT_2020_12));

        self::assertSame(self::DRAFT_2020_12, $schema['$schema']);
    }

    public function testTaskWithoutFormGetsTheConfiguredDefault(): void
    {
        $resolver = $this->createStub(InputSchemaResolverInterface::class);
        $resolver->method('resolve')->willReturn(null);

        self::assertSame(FormSchemaDialect::DRAFT_07, (new TaskInputSchema($resolver))->forTask('t1')['$schema']);
        self::assertSame(FormSchemaDialect::DRAFT_07, TaskInputSchema::withoutForm()['$schema']);
        self::assertSame(self::DRAFT_2020_12, (new TaskInputSchema($resolver, new FormSchemaDialect(self::DRAFT_2020_12)))->forTask('t1')['$schema']);
    }

    // --- start form ------------------------------------------------------------------------

    public function testStartFormDeclaredDialectIsHoistedToTheRoot(): void
    {
        $schema = $this->startEnvelope(['$schema' => self::DRAFT_2020_12] + self::FIELDS);

        self::assertSame(self::DRAFT_2020_12, $schema['$schema']);
        self::assertArrayNotHasKey('$schema', $schema['properties']['variables']);
        self::assertSame(self::FIELDS, $schema['properties']['variables']);
    }

    public function testStartFormWithoutDeclarationGetsDraft07(): void
    {
        $schema = $this->startEnvelope(self::FIELDS);

        self::assertSame(FormSchemaDialect::DRAFT_07, $schema['$schema']);
        self::assertArrayNotHasKey('$schema', $schema['properties']['variables']);
    }

    public function testStartFormWithoutDeclarationGetsTheConfiguredDefault(): void
    {
        $schema = $this->startEnvelope(self::FIELDS, new FormSchemaDialect(self::DRAFT_2020_12));

        self::assertSame(self::DRAFT_2020_12, $schema['$schema']);
    }

    public function testDefinitionWithoutStartFormGetsTheConfiguredDefault(): void
    {
        $resolver = $this->createStub(InputSchemaResolverInterface::class);
        $resolver->method('resolve')->willReturn(null);
        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn(true);

        $default = (new ProcessDefinitionStartInputSchemaController($resolver, $authorization))('order:1:5', new Request());
        $configured = (new ProcessDefinitionStartInputSchemaController($resolver, $authorization, new FormSchemaDialect(self::DRAFT_2020_12)))('order:1:5', new Request());

        self::assertSame(FormSchemaDialect::DRAFT_07, json_decode((string) $default->getContent(), true)['$schema']);
        self::assertSame(self::DRAFT_2020_12, json_decode((string) $configured->getContent(), true)['$schema']);
    }

    // --- helpers ---------------------------------------------------------------------------

    /**
     * @param array<string,mixed> $fields
     * @return array<string,mixed>
     */
    private function taskEnvelope(array $fields, ?FormSchemaDialect $dialect = null): array
    {
        $client = $this->createStub(FlowableClientInterface::class);
        $client->method('getTaskFormData')->willReturn(['formKey' => 'review']);
        $client->method('findTask')->willReturn(['name' => 'Review']);

        $resolver = null === $dialect
            ? new TaskFormInputSchemaResolver($this->locator($client), [self::source($fields)])
            : new TaskFormInputSchemaResolver($this->locator($client), [self::source($fields)], $dialect);
        $schema = $resolver->resolve('flow_task_complete', ['id' => 'task-1']);
        self::assertIsArray($schema);

        return $schema;
    }

    /**
     * @param array<string,mixed> $fields
     * @return array<string,mixed>
     */
    private function startEnvelope(array $fields, ?FormSchemaDialect $dialect = null): array
    {
        $client = $this->createStub(FlowableClientInterface::class);
        $client->method('getStartFormData')->willReturn(['formKey' => 'request']);
        $client->method('findProcessDefinition')->willReturn(['name' => 'Request', 'key' => 'request']);

        $resolver = null === $dialect
            ? new StartFormInputSchemaResolver($this->locator($client), [self::source($fields)])
            : new StartFormInputSchemaResolver($this->locator($client), [self::source($fields)], $dialect);
        $schema = $resolver->resolve('flow_process_definition_start', ['id' => 'definition-1']);
        self::assertIsArray($schema);

        return $schema;
    }

    /** @param array<string,mixed> $fields */
    private static function source(array $fields): TaskFormSchemaSourceInterface
    {
        return new class ($fields) implements TaskFormSchemaSourceInterface {
            /** @param array<string,mixed> $fields */
            public function __construct(private readonly array $fields)
            {
            }

            public function build(array $formData, FlowableClientInterface $client): ?array
            {
                return $this->fields;
            }
        };
    }
}
