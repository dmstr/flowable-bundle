<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Migration;

use Dmstr\Flowable\Client\FlowableClientInterface;
use Dmstr\Flowable\Migration\VersionFileResolver;
use PHPUnit\Framework\MockObject\Stub;

/**
 * A stateful stand-in for the engine calls the migration runner makes:
 * definitions with their version file, running instances with typed
 * variables, validate/migrate and variable writes. `migrate` moves the
 * instance to the target definition and writes `processInstanceVariables`
 * with the type JSON carries, as Flowable does.
 *
 * {@see self::wire()} wires it into a stub of the client interface.
 */
final class FakeMigrationEngine
{
    /** @var list<array{id: string, key: string, version: int, deploymentId: string}> */
    private array $definitions = [];

    /** @var array<string, string> deployment id => version file */
    private array $files = [];

    /** @var array<string, array{definitionId: string, businessKey: string, variables: array<string, array{value: mixed, type: ?string}>}> */
    public array $instances = [];

    /** @var array<string, list<string>> instance id => validation messages */
    public array $validationMessages = [];

    /** @var array<string, string> instance id => method that throws for it */
    public array $failures = [];

    /** @var array<string, true> instance ids whose `migrate` commits and then throws, like a timeout */
    public array $timeouts = [];

    /** Answers a query by id with every instance, as an engine that ignores the filter would. */
    public bool $ignoresIdFilter = false;

    /** @var list<array{0: string, 1: string, 2: mixed}> method, instance id, payload */
    public array $calls = [];

    /** Deploys a definition; with a model version its deployment carries the version file. */
    public function deploy(string $key, string $id, int $engineVersion, ?string $modelVersion = null): self
    {
        $deploymentId = 'dep-' . $id;
        $this->definitions[] = ['id' => $id, 'key' => $key, 'version' => $engineVersion, 'deploymentId' => $deploymentId];
        if (null !== $modelVersion) {
            $this->files[$deploymentId] = (string) json_encode([$key => ['version' => $modelVersion]]);
        }

        return $this;
    }

    public function withFile(string $definitionId, string $content): self
    {
        $this->files['dep-' . $definitionId] = $content;

        return $this;
    }

    /** @param array<string, array{0: mixed, 1: ?string}|scalar|null> $variables name => [value, type] or a string value */
    public function start(string $id, string $definitionId, array $variables = [], ?string $businessKey = null): self
    {
        $typed = [];
        foreach ($variables as $name => $variable) {
            $typed[$name] = \is_array($variable) ? ['value' => $variable[0], 'type' => $variable[1]] : ['value' => $variable, 'type' => self::type($variable)];
        }
        $this->instances[$id] = ['definitionId' => $definitionId, 'businessKey' => $businessKey ?? 'bk-' . $id, 'variables' => $typed];

        return $this;
    }

    public function definitionOf(string $instanceId): string
    {
        return $this->instances[$instanceId]['definitionId'];
    }

    /** @return array<string, array{value: mixed, type: ?string}> */
    public function variablesOf(string $instanceId): array
    {
        return $this->instances[$instanceId]['variables'];
    }

    /** @return list<string> the methods called, e.g. ['validate:a', 'migrate:a'] */
    public function callNames(): array
    {
        return array_map(static fn (array $c): string => $c[0] . ':' . $c[1], $this->calls);
    }

    public function wire(FlowableClientInterface&Stub $client): FlowableClientInterface
    {
        $client->method('listProcessDefinitions')->willReturnCallback($this->listProcessDefinitions(...));
        $client->method('getDeploymentResource')->willReturnCallback($this->getDeploymentResource(...));
        $client->method('listProcessInstances')->willReturnCallback($this->listProcessInstances(...));
        $client->method('validateProcessInstanceMigration')->willReturnCallback($this->validate(...));
        $client->method('migrateProcessInstance')->willReturnCallback($this->migrate(...));
        $client->method('setProcessInstanceVariables')->willReturnCallback($this->setVariables(...));
        $client->method('deleteProcessInstanceVariable')->willReturnCallback($this->deleteVariable(...));

        return $client;
    }

    /** @param array<string, mixed> $query */
    private function listProcessDefinitions(array $query): array
    {
        $rows = array_values(array_filter($this->definitions, static fn (array $d): bool => $d['key'] === ($query['key'] ?? null)));

        return ['data' => $rows, 'total' => \count($rows), 'start' => 0, 'size' => \count($rows)];
    }

    private function getDeploymentResource(string $deploymentId, string $resourceId): ?string
    {
        return VersionFileResolver::FILE === $resourceId ? ($this->files[$deploymentId] ?? null) : null;
    }

    /** @param array<string, mixed> $query */
    private function listProcessInstances(array $query): array
    {
        $rows = [];
        foreach ($this->instances as $id => $instance) {
            if ($instance['definitionId'] !== ($query['processDefinitionId'] ?? $instance['definitionId']) || (!$this->ignoresIdFilter && isset($query['id']) && $query['id'] !== $id)) {
                continue;
            }
            $variables = [];
            foreach ($instance['variables'] as $name => $variable) {
                $variables[] = ['name' => $name, 'value' => $variable['value'], 'type' => $variable['type'], 'scope' => 'local'];
            }
            $rows[] = ['id' => $id, 'businessKey' => $instance['businessKey'], 'processDefinitionId' => $instance['definitionId'], 'variables' => $variables];
        }
        $start = (int) ($query['start'] ?? 0);

        return ['data' => \array_slice($rows, $start, (int) ($query['size'] ?? 100)), 'total' => \count($rows), 'start' => $start, 'size' => \count($rows)];
    }

    /** @param array<string, mixed> $document */
    private function validate(string $id, array $document): array
    {
        $this->calls[] = ['validate', $id, $document];
        $this->throwIfFailing('validate', $id);

        return $this->validationMessages[$id] ?? [];
    }

    /** @param array<string, mixed> $document */
    private function migrate(string $id, array $document): void
    {
        $this->calls[] = ['migrate', $id, $document];
        $this->throwIfFailing('migrate', $id);
        $this->instances[$id]['definitionId'] = $document['toProcessDefinitionId'];
        foreach ($document['processInstanceVariables'] ?? [] as $name => $value) {
            $this->instances[$id]['variables'][$name] = ['value' => $value, 'type' => self::type($value)];
        }
        if (isset($this->timeouts[$id])) {
            throw new \RuntimeException(sprintf('timeout while migrating %s', $id));
        }
    }

    /** @param list<array{name: string, type?: string, value: mixed}> $variables */
    private function setVariables(string $id, array $variables): void
    {
        $this->calls[] = ['set', $id, $variables];
        $this->throwIfFailing('set', $id);
        foreach ($variables as $variable) {
            $this->instances[$id]['variables'][$variable['name']] = ['value' => $variable['value'], 'type' => $variable['type'] ?? self::type($variable['value'])];
        }
    }

    private function deleteVariable(string $id, string $name): void
    {
        $this->calls[] = ['delete', $id, $name];
        $this->throwIfFailing('delete', $id);
        unset($this->instances[$id]['variables'][$name]);
    }

    private function throwIfFailing(string $method, string $id): void
    {
        if (($this->failures[$id] ?? null) === $method) {
            throw new \RuntimeException(sprintf('engine refused %s of %s', $method, $id));
        }
    }

    private static function type(mixed $value): ?string
    {
        return match (true) {
            \is_string($value) => 'string',
            \is_int($value) => 'integer',
            \is_float($value) => 'double',
            \is_bool($value) => 'boolean',
            \is_array($value) => 'serializable',
            default => null,
        };
    }
}
