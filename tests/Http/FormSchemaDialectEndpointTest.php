<?php

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Http;

use Dmstr\Flowable\Tests\Kernel\TestPermissionVoter as P;

/**
 * A configured `form_schema.default_dialect` reaches both runtime
 * input-schema endpoints through the container: the task and the start
 * envelope of a form without `$schema`, and the open "no form" schemas.
 */
final class FormSchemaDialectEndpointTest extends ApiTestCase
{
    private const string DIALECT = 'https://json-schema.org/draft/2020-12/schema';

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

    /** @return array<string, mixed> */
    private function schema(string $path): array
    {
        $response = $this->requestAs('GET', self::FLOWABLE . $path, [P::roleFor(P::READ)], headers: ['Accept' => 'application/schema+json, application/json']);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return self::json($response);
    }
}
