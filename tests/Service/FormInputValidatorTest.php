<?php
// file generated with AI assistance: Claude Code - 2026-12-15 14:10:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Service;

use Dmstr\Flowable\Service\FormInputValidator;
use Dmstr\OpenApiJsonSchema\Exception\InputValidationException;
use Dmstr\OpenApiJsonSchema\Interface\InputSchemaResolverInterface;
use Dmstr\OpenApiJsonSchema\Service\InputSchemaValidator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * validate() follows the switch `dmstr_flowable.forms.validate_input`,
 * assertValid() is the same check without it. The form is the one of task
 * "t1"; task "plain" has none.
 */
final class FormInputValidatorTest extends TestCase
{
    private const string OPERATION = 'flow_task_complete';

    public function testValidateDoesNothingWhenTheSwitchIsOff(): void
    {
        $this->validator(false)->validate(self::OPERATION, 't1', '{"variables": {"approved": "yes"}}');
        $this->addToAssertionCount(1);
    }

    public function testValidateRejectsAViolationWhenTheSwitchIsOn(): void
    {
        $this->expectException(InputValidationException::class);
        $this->validator(true)->validate(self::OPERATION, 't1', '{"variables": {"approved": "yes"}}');
    }

    public function testAssertValidRejectsAViolationWithTheSwitchOff(): void
    {
        $this->expectException(InputValidationException::class);
        $this->validator(false)->assertValid(self::OPERATION, 't1', '{"variables": {"approved": "yes"}}');
    }

    public function testAssertValidRejectsAVariableTheFormDoesNotName(): void
    {
        $this->expectException(InputValidationException::class);
        $this->validator(false)->assertValid(self::OPERATION, 't1', '{"variables": {"approved": true, "assignee": "x"}}');
    }

    public function testAssertValidAcceptsMapAndListThatFitTheForm(): void
    {
        $validator = $this->validator(false);
        $validator->assertValid(self::OPERATION, 't1', '{"variables": {"approved": true}}');
        $validator->assertValid(self::OPERATION, 't1', '{"variables": [{"name": "approved", "value": false, "type": "boolean"}]}');
        $this->addToAssertionCount(2);
    }

    public function testAssertValidRejectsANameGivenTwice(): void
    {
        $this->expectException(UnprocessableEntityHttpException::class);
        $this->validator(false)->assertValid(
            self::OPERATION,
            't1',
            '{"variables": [{"name": "approved", "value": "yes"}, {"name": "approved", "value": true}]}',
        );
    }

    public function testATaskWithoutAFormAndAnEmptyIdAreNotValidated(): void
    {
        $validator = $this->validator(false);
        $validator->assertValid(self::OPERATION, 'plain', '{"variables": {"anything": "goes"}}');
        $validator->assertValid(self::OPERATION, '', '{"variables": {"anything": "goes"}}');
        $this->addToAssertionCount(2);
    }

    private function validator(bool $enabled): FormInputValidator
    {
        $resolver = new class implements InputSchemaResolverInterface {
            public function supports(string $operationName, array $context = []): bool
            {
                return isset($context['id']);
            }

            public function resolve(string $operationName, array $context = []): ?array
            {
                if (($context['id'] ?? null) !== 't1') {
                    return null;
                }

                return [
                    'type' => 'object',
                    'properties' => [
                        'variables' => [
                            'type' => 'object',
                            'properties' => ['approved' => ['type' => 'boolean']],
                            'required' => ['approved'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'required' => ['variables'],
                    'additionalProperties' => false,
                ];
            }
        };

        return new FormInputValidator(new InputSchemaValidator($resolver), $enabled);
    }
}
