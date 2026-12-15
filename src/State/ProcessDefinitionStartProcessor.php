<?php
// file generated with AI assistance: Claude Code - 2026-06-16 00:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Dmstr\Flowable\Schema\StartFormInputSchemaResolver;
use Dmstr\Flowable\ApiResource\FlowProcessInstance;

/**
 * Starts a process instance from a definition (POST /process_definitions/{id}/start).
 * The acting user's JWT sub is sent as startUserId (design D7).
 *
 * @implements ProcessorInterface<mixed, FlowProcessInstance>
 */
final class ProcessDefinitionStartProcessor extends AbstractFlowableProcessor implements ProcessorInterface
{
    public const string INPUT_SCHEMA = 'FlowProcessDefinition/start.input.json';

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): FlowProcessInstance
    {
        $body = $this->validatedBody($context);
        $definitionId = (string) ($uriVariables['id'] ?? '');
        $this->validateFormInput(StartFormInputSchemaResolver::OPERATION, $definitionId, $body, $context);
        $client = $this->client($body, $context);

        $payload = ['processDefinitionId' => $definitionId];
        if (isset($body['businessKey'])) {
            $payload['businessKey'] = $body['businessKey'];
        }
        // startUserId is kept for engines that honour it; the za7 actor is also
        // recorded as the startedBy variable since Flowable 7.2 ignores it.
        $variables = $this->variablesWithActor($body, 'startedBy');
        if ($variables !== []) {
            $payload['variables'] = $variables;
        }
        $actor = $this->actingUser->currentUserId();
        if ($actor !== null) {
            $payload['startUserId'] = $actor;
        }

        return $this->audited(
            'process_definition.start',
            $context,
            ['definition' => $payload['processDefinitionId']],
            static fn (): FlowProcessInstance => FlowProcessInstance::fromApi($client->startProcessInstance($payload)),
            static fn (FlowProcessInstance $instance): array => ['instance' => $instance->id],
        );
    }
}
// - revised 2026-11-26 (engine call wrapped in audited(): attempt, success and failure entries)
// - revised 2026-11-26 (input file declared once in INPUT_SCHEMA, read by validatedBody())
