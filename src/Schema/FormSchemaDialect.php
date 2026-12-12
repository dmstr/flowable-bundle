<?php

declare(strict_types=1);

namespace Dmstr\Flowable\Schema;

/**
 * The JSON-Schema dialect (`$schema`) at the root of the runtime form
 * envelopes: the task-form and start-form input schemas and their open
 * "no form" fallbacks.
 *
 * Shared by {@see TaskFormInputSchemaResolver},
 * {@see StartFormInputSchemaResolver},
 * {@see \Dmstr\Flowable\Service\TaskInputSchema} and
 * {@see \Dmstr\Flowable\Controller\ProcessDefinitionStartInputSchemaController},
 * so all envelopes decide the dialect the same way.
 */
final class FormSchemaDialect
{
    public const DRAFT_07 = 'http://json-schema.org/draft-07/schema#';

    public function __construct(
        private readonly string $default = self::DRAFT_07,
    ) {
    }

    /** The dialect of an envelope whose form declares none. */
    public function default(): string
    {
        return $this->default;
    }

    /**
     * The dialect for the envelope around $fields, and $fields as they go
     * under `properties.variables`.
     *
     * @param array<string,mixed> $fields a form field schema
     * @return array{0: string, 1: array<string,mixed>}
     */
    public function split(array $fields): array
    {
        return [$this->default, $fields];
    }
}
