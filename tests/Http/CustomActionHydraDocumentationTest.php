<?php
// file generated with AI assistance: Claude Code - 2026-11-26 20:57:21 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Http;

use Dmstr\Flowable\Tests\Kernel\TestKernel;
use Dmstr\Flowable\Tests\Kernel\TestPermissionVoter;

/**
 * Pins which operations of this bundle the Hydra documentation
 * (`GET /api/docs.jsonld`) presents as custom actions: the operations marked
 * with `extraProperties: ['custom_action' => true]`, which the utils bundle's
 * `CustomOperationHydraFactory` decorates with `@type` `schema:Action`, a
 * `hydra:title` equal to the operation name and the URL in `@id` (no
 * placeholder) or `hydra:uriTemplate` (with a placeholder).
 *
 * API Platform lists an operation in one of two places: GET item operations
 * (e.g. `/jobs/{id}/stacktrace`) in the `supportedOperation` of their class,
 * every POST (including `{id}` paths such as `/tasks/{id}/complete`) only in
 * the `supportedOperation` of the resource's entrypoint property. The walker
 * collects both, and the comparison is a list, not a set: in the current
 * document every operation appears in exactly one of the two places, so a
 * duplicate would be a change worth noticing.
 *
 * Only actions below the flowable prefix are compared; other bundles in the
 * kernel (api-configuration marks its own `/api/admin/...` actions) are not
 * pinned here.
 *
 * The document is read with the `hydra:` prefix on the Hydra keys (kernel
 * option `hydra_prefix`) and as a caller holding every flowable permission
 * (`ROLE_FLOWABLE_ADMIN`, see {@see TestPermissionVoter}): from
 * api-platform-utils-bundle 0.11 on, its discovery filter shows an operation
 * only to a caller who holds the permission of its security expression, and
 * it needs the prefix (without it the filtered document has no classes).
 * So the statement pinned here, all marked operations and nothing else, is
 * made for a caller who may see every operation of the bundle.
 *
 * The other side of that filter is pinned as well: a caller holding only
 * `flowable:read` (`ROLE_USER`) still gets the bundle's read operations but
 * not a single custom action (none of the marked operations is guarded by
 * `flowable:read` alone), and a caller without any role gets no operation
 * below the flowable prefix at all.
 */
final class CustomActionHydraDocumentationTest extends ApiTestCase
{
    private const string DOCS = TestKernel::API_PREFIX . '/docs.jsonld';

    /** Grants every permission of {@see TestPermissionVoter::ALL} */
    private const array ROLES = ['ROLE_FLOWABLE_ADMIN'];

    /** Grants {@see TestPermissionVoter::READ} only */
    private const array READ_ONLY_ROLES = ['ROLE_USER'];

    protected static function kernelOptions(): array
    {
        return ['hydra_prefix' => true];
    }

    /**
     * hydra:title (operation name), method, URL carrier, path below the
     * flowable prefix.
     *
     * @var list<array{string, string, string, string}>
     */
    private const array EXPECTED = [
        ['flow_decision_execute', 'POST', '@id', '/decisions/execute'],
        ['flow_deployment_upload', 'POST', '@id', '/deployments/upload'],
        ['flow_dmn_deployment_upload', 'POST', '@id', '/dmn_deployments/upload'],
        ['flow_event_deployment_upload', 'POST', '@id', '/event_deployments/upload'],
        ['flow_execution_trigger', 'POST', 'hydra:uriTemplate', '/executions/{id}/trigger'],
        ['flow_external_worker_job_acquire', 'POST', '@id', '/external_worker_jobs/acquire'],
        ['flow_external_worker_job_complete', 'POST', 'hydra:uriTemplate', '/external_worker_jobs/{id}/complete'],
        ['flow_external_worker_job_fail', 'POST', 'hydra:uriTemplate', '/external_worker_jobs/{id}/fail'],
        ['flow_external_worker_job_bpmnError', 'POST', 'hydra:uriTemplate', '/external_worker_jobs/{id}/bpmnError'],
        ['flow_external_worker_job_unacquire', 'POST', 'hydra:uriTemplate', '/external_worker_jobs/{id}/unacquire'],
        ['flow_process_definition_start', 'POST', 'hydra:uriTemplate', '/process_definitions/{id}/start'],
        ['flow_task_complete', 'POST', 'hydra:uriTemplate', '/tasks/{id}/complete'],
        ['flow_job_stacktrace', 'GET', 'hydra:uriTemplate', '/jobs/{id}/stacktrace'],
        ['flow_event_instance_create', 'POST', '@id', '/event_instances'],
    ];

    public function testTheFlowableCustomActionsAreExactlyTheMarkedOperations(): void
    {
        $expected = array_map(
            static fn (array $e): string => self::describe($e[0], $e[1], $e[2], self::FLOWABLE . $e[3]),
            self::EXPECTED,
        );

        $actual = [];
        foreach (self::flowableActions($this->operations(self::ROLES)) as $action) {
            $carrier = isset($action['hydra:uriTemplate']) ? 'hydra:uriTemplate' : '@id';
            $actual[] = self::describe(
                (string) ($action['hydra:title'] ?? '(no hydra:title)'),
                (string) ($action['hydra:method'] ?? '(no hydra:method)'),
                $carrier,
                (string) ($action[$carrier] ?? '(no URL)'),
            );
        }

        self::assertEqualsCanonicalizing(
            $expected,
            $actual,
            \sprintf('%d Flowable custom actions found, %d expected', \count($actual), \count($expected)),
        );
    }

    public function testEveryFlowableCustomActionHasTheHydraShape(): void
    {
        $actions = self::flowableActions($this->operations(self::ROLES));
        self::assertCount(\count(self::EXPECTED), $actions, 'Flowable custom actions in the Hydra documentation');

        $names = array_column(self::EXPECTED, 0);
        foreach ($actions as $action) {
            $label = json_encode($action, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

            self::assertContains('schema:Action', (array) $action['@type'], $label);
            self::assertContains($action['hydra:title'] ?? null, $names, 'hydra:title is the operation name: ' . $label);

            $url = $action['hydra:uriTemplate'] ?? $action['@id'] ?? '';
            if (str_contains($url, '{')) {
                self::assertArrayHasKey('hydra:uriTemplate', $action, $label);
                self::assertArrayNotHasKey('@id', $action, $label);
            } else {
                self::assertArrayHasKey('@id', $action, $label);
                self::assertArrayNotHasKey('hydra:uriTemplate', $action, $label);
            }
        }
    }

    public function testAReadOnlyCallerSeesTheFlowableReadOperationsButNoCustomAction(): void
    {
        $operations = $this->operations(self::READ_ONLY_ROLES);

        // Guards against passing for the wrong reason: an empty document
        // (missing prefix, failing filter) has no custom actions either.
        $reads = array_map(self::url(...), array_filter(
            self::flowableOperations($operations),
            static fn (array $operation): bool => ($operation['hydra:method'] ?? null) === 'GET',
        ));
        self::assertContains(
            self::FLOWABLE . '/tasks',
            $reads,
            'GET operations below the flowable prefix for a read-only caller: ' . json_encode($reads, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );

        $actions = self::flowableActions($operations);
        self::assertSame(
            [],
            $actions,
            'Flowable custom actions shown to a caller with flowable:read only: ' . json_encode($actions, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );
    }

    public function testACallerWithoutRolesSeesNoFlowableOperation(): void
    {
        $operations = $this->operations([]);

        // The document itself is still read: the entrypoint's own operation is there.
        self::assertContains('index', array_column($operations, 'hydra:title'), 'operations for a caller without roles');

        $flowable = self::flowableOperations($operations);
        self::assertSame(
            [],
            $flowable,
            'Operations below the flowable prefix shown to a caller without roles: ' . json_encode($flowable, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );
    }

    /**
     * The operations whose URL is below the flowable prefix.
     *
     * @param list<array<string, mixed>> $operations
     * @return list<array<string, mixed>>
     */
    private static function flowableOperations(array $operations): array
    {
        return array_values(array_filter(
            $operations,
            static fn (array $operation): bool => str_starts_with(self::url($operation), self::FLOWABLE . '/'),
        ));
    }

    /**
     * The custom actions whose URL is below the flowable prefix, or whose
     * name says they belong to this bundle (so an action without URL carrier
     * is not silently dropped).
     *
     * @param list<array<string, mixed>> $operations
     * @return list<array<string, mixed>>
     */
    private static function flowableActions(array $operations): array
    {
        $actions = [];
        foreach ($operations as $operation) {
            if (!\in_array('schema:Action', (array) ($operation['@type'] ?? []), true)) {
                continue;
            }
            if (str_starts_with(self::url($operation), self::FLOWABLE . '/') || str_starts_with((string) ($operation['hydra:title'] ?? ''), 'flow_')) {
                $actions[] = $operation;
            }
        }

        return $actions;
    }

    /**
     * Every operation node of the Hydra documentation: the `hydra:supportedOperation`
     * of each class and of each property of a class (the entrypoint lists a
     * resource's collection and POST operations on its property), as the
     * caller with the given roles sees it.
     *
     * @param list<string> $roles
     * @return list<array<string, mixed>>
     */
    private function operations(array $roles): array
    {
        $response = $this->requestAs('GET', self::DOCS, $roles);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        $operations = [];
        foreach (self::json($response)['hydra:supportedClass'] ?? [] as $class) {
            array_push($operations, ...self::nodes($class['hydra:supportedOperation'] ?? []));
            foreach ($class['hydra:supportedProperty'] ?? [] as $property) {
                if (\is_array($property['hydra:property'] ?? null)) {
                    array_push($operations, ...self::nodes($property['hydra:property']['hydra:supportedOperation'] ?? []));
                }
            }
        }

        return $operations;
    }

    /**
     * JSON-LD writes a single value without the list around it (the
     * entrypoint's own `index` operation is one object).
     *
     * @param array<mixed> $value
     * @return list<array<string, mixed>>
     */
    private static function nodes(array $value): array
    {
        return array_is_list($value) ? $value : [$value];
    }

    /**
     * The URL of an operation node: `hydra:uriTemplate` with a placeholder,
     * `@id` without one, empty if it has neither.
     *
     * @param array<string, mixed> $operation
     */
    private static function url(array $operation): string
    {
        return (string) ($operation['hydra:uriTemplate'] ?? $operation['@id'] ?? '');
    }

    private static function describe(string $title, string $method, string $carrier, string $url): string
    {
        return \sprintf('%s: %s %s=%s', $title, $method, $carrier, $url);
    }
}
// - revised 2026-12-02 (read the document with the hydra: prefix and as a caller with all flowable permissions)
// - revised 2026-12-02 (pin that a read-only caller and a caller without roles see no flowable custom action)
