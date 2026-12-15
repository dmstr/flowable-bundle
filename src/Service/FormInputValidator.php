<?php
// file generated with AI assistance: Claude Code - 2026-12-15 08:10:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Service;

use Dmstr\OpenApiJsonSchema\Exception\NoInputSchemaException;
use Dmstr\OpenApiJsonSchema\Service\InputSchemaValidator as OperationInputValidator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Validates the body of a task completion or a process start against the
 * form schema of that task or process definition: the schema the
 * `input_schema` endpoints deliver, resolved by the same resolver chain
 * ({@see \Dmstr\Flowable\Schema\TaskFormInputSchemaResolver},
 * {@see \Dmstr\Flowable\Schema\StartFormInputSchemaResolver}). So what a form
 * declares (required fields, types, enums, bounds) holds for a direct API
 * call as well, not only in the client that renders the form.
 *
 * {@see self::validate()} is what the bundle's processors call: off unless
 * `dmstr_flowable.forms.validate_input` is true. {@see self::assertValid()}
 * is the same check without the switch, for an application that validates at
 * a place of its own, e.g. the original request body before it adds
 * server-side variables the form does not name, or before a decorator of the
 * processor writes. Such an application leaves the switch off.
 *
 * A task or definition without a form is not validated here; the static
 * input file of the operation stays the only contract. Both methods expect a
 * body that is already valid against that file (the processors check it
 * first).
 *
 * The form schema describes `variables` as a map. A body that sends the
 * explicit list `[{name, value, type}]` is validated as the map
 * `{name: value}`, so neither shape bypasses the form; the `type` of a list
 * entry does not convert the value for the check (`"5"` with type `integer`
 * is a string to the schema), and a name that occurs twice is rejected.
 *
 * A schema violation is the dependency's `InputValidationException` (status
 * 422). A form schema the validator cannot process (e.g. an unresolvable
 * `$ref`) fails the request instead of letting the input pass.
 */
final class FormInputValidator
{
    public function __construct(
        private readonly OperationInputValidator $validator,
        #[Autowire(param: 'dmstr_flowable.forms.validate_input')]
        private readonly bool $enabled,
    ) {
    }

    /**
     * @param string      $operationName    the operation the form resolver claims
     * @param string      $id               task id or process definition id
     * @param string      $rawBody          the JSON body, already valid against the static input file
     * @param string|null $apiConfiguration the explicit selector of the call, null for the implicit one
     */
    public function validate(string $operationName, string $id, string $rawBody, ?string $apiConfiguration = null): void
    {
        if ($this->enabled) {
            $this->assertValid($operationName, $id, $rawBody, $apiConfiguration);
        }
    }

    /**
     * Like {@see self::validate()}, whatever the switch says.
     *
     * @param string      $operationName    the operation the form resolver claims
     * @param string      $id               task id or process definition id
     * @param string      $rawBody          the JSON body, already valid against the static input file
     * @param string|null $apiConfiguration the explicit selector of the call, null for the implicit one
     */
    public function assertValid(string $operationName, string $id, string $rawBody, ?string $apiConfiguration = null): void
    {
        if ('' === $id) {
            return;
        }

        $context = ['id' => $id];
        if (null !== $apiConfiguration) {
            $context['apiConfiguration'] = $apiConfiguration;
        }

        try {
            $this->validator->validateRaw($operationName, self::withVariableMap($rawBody), $context);
        } catch (NoInputSchemaException) {
            // No form: with an id in the context the form resolver claims the
            // operation and answers null, which the validator reports this way.
        }
    }

    /**
     * The body with `variables` as a map, whichever shape it came in.
     */
    private static function withVariableMap(string $rawBody): string
    {
        $payload = json_decode('' === trim($rawBody) ? '{}' : $rawBody);
        if ([] === $payload) {
            // An empty body sent as [] (API Platform Admin) counts as {}, as
            // it does for the static input file.
            return '{}';
        }
        if (!$payload instanceof \stdClass || !\is_array($payload->variables ?? null)) {
            return $rawBody;
        }

        $map = new \stdClass();
        foreach ($payload->variables as $variable) {
            $name = (string) ($variable->name ?? '');
            if (property_exists($map, $name)) {
                throw new UnprocessableEntityHttpException(sprintf(
                    'Input validation failed: the variable "%s" is given more than once.',
                    $name,
                ));
            }
            $map->{$name} = $variable->value ?? null;
        }
        $payload->variables = $map;

        return json_encode(
            $payload,
            \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION,
        );
    }
}
