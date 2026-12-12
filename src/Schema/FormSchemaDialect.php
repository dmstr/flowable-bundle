<?php

declare(strict_types=1);

namespace Dmstr\Flowable\Schema;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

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
 *
 * A form schema that declares `$schema` keeps that dialect: the value moves
 * unchanged to the envelope root and is removed from the form schema, where
 * it would sit under `properties.variables` as a subschema and mean nothing.
 * A form schema without a declaration gets the default, the bundle option
 * `form_schema.default_dialect` (draft-07 unless configured).
 */
final class FormSchemaDialect
{
    public const DRAFT_07 = 'http://json-schema.org/draft-07/schema#';

    public function __construct(
        #[Autowire('%dmstr_flowable.form_schema.default_dialect%')]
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
        $declared = $fields['$schema'] ?? null;
        // Only a non-blank string declares a dialect; it is kept as written.
        if (!\is_string($declared) || '' === trim($declared)) {
            return [$this->default, $fields];
        }
        unset($fields['$schema']);

        return [$declared, $fields];
    }
}
