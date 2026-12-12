<?php
// file generated with AI assistance: Claude Code - 2026-07-14 13:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Controller;

use Dmstr\Flowable\Schema\FormSchemaDialect;
use Dmstr\Flowable\Security\FlowablePermissions;
use Dmstr\OpenApiJsonSchema\Interface\InputSchemaResolverInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Runtime, per-definition input schema for starting a process instance
 * (GET /flowable/process_definitions/{id}/input_schema) — the start-form
 * counterpart of {@see TaskInputSchemaController}.
 *
 * Resolves through the openapi-json-schema resolver chain with the process
 * definition id in the context, so the
 * {@see \Dmstr\Flowable\Schema\StartFormInputSchemaResolver} computes the
 * definition-specific start form. Served as `application/schema+json` for the
 * vue-admin to render before the `start` call. When the definition has no
 * start form, or is unknown to the form endpoint, the chain resolves no
 * schema and the open object schema below is returned (the static
 * `start.input.json` is not served here), as for a task without form.
 *
 * The controller checks `flowable:read` itself: API Platform does not
 * evaluate the operation's `security` expression for a custom controller with
 * `read: false` (the expression only filters the hydra:operation list).
 */
final class ProcessDefinitionStartInputSchemaController
{
    public function __construct(
        private readonly InputSchemaResolverInterface $resolver,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly FormSchemaDialect $dialect = new FormSchemaDialect(),
    ) {
    }

    public function __invoke(string $id, Request $request): JsonResponse
    {
        if (!$this->authorizationChecker->isGranted(FlowablePermissions::READ)) {
            throw new AccessDeniedException();
        }

        $context = ['id' => $id];
        $apiConfiguration = $request->query->get('apiConfiguration');
        if (\is_string($apiConfiguration) && '' !== $apiConfiguration) {
            $context['apiConfiguration'] = $apiConfiguration;
        }

        $schema = $this->resolver->resolve('flow_process_definition_start', $context) ?? [
            '$schema' => $this->dialect->default(),
            'title' => 'flow_process_definition_start input',
            'description' => 'This definition has no start form; start without variables.',
            'type' => 'object',
            'properties' => new \stdClass(),
        ];

        return new JsonResponse($schema, JsonResponse::HTTP_OK, ['Content-Type' => 'application/schema+json']);
    }
}
// - revised 2026-10-28 (checks flowable:read itself, security of read:false operations is not evaluated)
// - revised 2026-11-26 (docblock: a definition without start form gets the open schema)
