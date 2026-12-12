<?php

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Http;

use Dmstr\Flowable\Tests\Kernel\TestPermissionVoter as P;

/**
 * The envelope dialect through the container, with
 * `form_schema.default_dialect` set to 2020-12:
 *
 *  - the configured default reaches both runtime input-schema endpoints, for
 *    a form without `$schema` and for the open "no form" schemas;
 *  - a form schema deployed as a resource that declares another dialect
 *    (2019-09) keeps it at the envelope root of both endpoints and of the
 *    MCP tool flowable_get_task_form, with no `$schema` under `variables`.
 */
final class FormSchemaDialectEndpointTest extends ApiTestCase
{
    private const string DIALECT = 'https://json-schema.org/draft/2020-12/schema';
    private const string DECLARED = 'https://json-schema.org/draft/2019-09/schema';

    protected static function kernelOptions(): array
    {
        return ['parameters' => ['dmstr_flowable.form_schema.default_dialect' => self::DIALECT]];
    }

    public function testFormEnvelopesUseTheConfiguredDefault(): void
    {
        $this->engine()->withResponse('/service/form/form-data', [
            'formProperties' => [['id' => 'approved', 'name' => 'Approved', 'type' => 'boolean', 'required' => true]],
        ], 'GET');

        foreach (['/tasks/t1/input_schema', '/process_definitions/order:1:5/input_schema'] as $path) {
            $schema = $this->schema($path);
            self::assertSame(self::DIALECT, $schema['$schema'], $path);
            self::assertArrayNotHasKey('$schema', $schema['properties']['variables'], $path);
        }
    }

    public function testNoFormSchemasUseTheConfiguredDefault(): void
    {
        foreach (['/tasks/t1/input_schema', '/process_definitions/order:1:5/input_schema'] as $path) {
            self::assertSame(self::DIALECT, $this->schema($path)['$schema'], $path);
        }
    }

    public function testDeclaredDialectOfADeployedFormSchemaWinsOverTheConfiguredDefault(): void
    {
        $this->engine()
            ->withResponse('/service/form/form-data', ['formKey' => 'review', 'deploymentId' => 'dep-1'], 'GET')
            ->withResponse('/resourcedata/review.schema.json', [
                '$schema' => self::DECLARED,
                'type' => 'object',
                'properties' => ['approved' => ['type' => 'boolean']],
            ], 'GET');

        foreach (['/tasks/t1/input_schema', '/process_definitions/order:1:5/input_schema'] as $path) {
            $schema = $this->schema($path);
            self::assertSame(self::DECLARED, $schema['$schema'], $path);
            self::assertSame(['type' => 'object', 'properties' => ['approved' => ['type' => 'boolean']]], $schema['properties']['variables'], $path);
        }

        $result = $this->mcpCallTool('flowable_get_task_form', ['id' => 't1'], [P::roleFor(P::MCP_READ)]);
        $schema = $result['result']['structuredContent']['schema'] ?? null;
        self::assertIsArray($schema, json_encode($result, JSON_THROW_ON_ERROR));
        self::assertSame(self::DECLARED, $schema['$schema']);
        self::assertArrayNotHasKey('$schema', $schema['properties']['variables']);
    }

    /** @return array<string, mixed> */
    private function schema(string $path): array
    {
        $response = $this->requestAs('GET', self::FLOWABLE . $path, [P::roleFor(P::READ)], headers: ['Accept' => 'application/schema+json, application/json']);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return self::json($response);
    }
}
