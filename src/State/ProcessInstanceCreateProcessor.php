<?php
// file generated with AI assistance: Claude Code - 2026-06-16 00:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Dmstr\Flowable\ApiResource\FlowProcessInstance;

/**
 * Starts a process instance by definition key or id (POST /process_instances).
 *
 * @implements ProcessorInterface<mixed, FlowProcessInstance>
 */
final class ProcessInstanceCreateProcessor extends AbstractFlowableProcessor implements ProcessorInterface
{
    public const string INPUT_SCHEMA = 'FlowProcessInstance/create.input.json';

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): FlowProcessInstance
    {
        $body = $this->validatedBody($context);
        $client = $this->client($body, $context);

        $payload = [];
        foreach (['processDefinitionId', 'processDefinitionKey', 'businessKey'] as $key) {
            if (isset($body[$key])) {
                $payload[$key] = $body[$key];
            }
        }
        // startUserId is kept for engines that honour it; the acting user is also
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
            'process_instance.create',
            $context,
            [
                'definition' => $payload['processDefinitionId'] ?? null,
                'definitionKey' => $payload['processDefinitionKey'] ?? null,
            ],
            static fn (): FlowProcessInstance => FlowProcessInstance::fromApi($client->startProcessInstance($payload)),
            static fn (FlowProcessInstance $instance): array => ['instance' => $instance->id],
        );
    }
}
// - revised 2026-11-26 (engine call wrapped in audited(): attempt, success and failure entries)
// - revised 2026-11-26 (input file declared once in INPUT_SCHEMA, read by validatedBody() and the MCP tool)
