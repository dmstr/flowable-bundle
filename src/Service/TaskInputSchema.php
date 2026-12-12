<?php
// file generated with AI assistance: Claude Code - 2026-10-08 23:26:51 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Service;

use Dmstr\Flowable\Schema\FormSchemaDialect;
use Dmstr\OpenApiJsonSchema\Interface\InputSchemaResolverInterface;

/**
 * The per-task input schema for completing a user task, resolved through the
 * openapi-json-schema resolver chain with the task id in the context (so the
 * {@see \Dmstr\Flowable\Schema\TaskFormInputSchemaResolver} computes the
 * task-specific form schema).
 *
 * Shared by the HTTP endpoint (TaskInputSchemaController,
 * GET /flowable/tasks/{id}/input_schema) and the MCP tool
 * flowable_get_task_form (FlowTaskFormProvider).
 */
final class TaskInputSchema
{
    public const OPERATION = 'flow_task_complete';

    public function __construct(
        private readonly InputSchemaResolverInterface $resolver,
        private readonly FormSchemaDialect $dialect = new FormSchemaDialect(),
    ) {
    }

    /**
     * The resolved schema, or null when the task has no form (or is unknown
     * to the form endpoint).
     *
     * @return array<string,mixed>|null
     */
    public function resolve(string $taskId, ?string $apiConfiguration = null): ?array
    {
        $context = ['id' => $taskId];
        if (null !== $apiConfiguration && '' !== $apiConfiguration) {
            $context['apiConfiguration'] = $apiConfiguration;
        }

        return $this->resolver->resolve(self::OPERATION, $context);
    }

    /**
     * The resolved schema, or an open object schema when the task has no
     * form, so completion without variables stays possible.
     *
     * @return array<string,mixed>
     */
    public function forTask(string $taskId, ?string $apiConfiguration = null): array
    {
        return $this->resolve($taskId, $apiConfiguration) ?? $this->withoutFormSchema();
    }

    /**
     * The open "no form" schema in the configured default dialect.
     *
     * @return array<string,mixed>
     */
    public function withoutFormSchema(): array
    {
        return self::withoutForm($this->dialect->default());
    }

    /**
     * The open "no form" schema in the given dialect (draft-07 when none is
     * given).
     *
     * @return array<string,mixed>
     */
    public static function withoutForm(string $dialect = FormSchemaDialect::DRAFT_07): array
    {
        return [
            '$schema' => $dialect,
            'title' => self::OPERATION.' input',
            'description' => 'This task has no form; complete without variables.',
            'type' => 'object',
            'properties' => new \stdClass(),
        ];
    }
}
