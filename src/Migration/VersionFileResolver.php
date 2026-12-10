<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

use Dmstr\Flowable\Client\FlowableClientInterface;

/**
 * Reads the model version of each definition from the version file that its
 * deployment carries:
 *
 * ```json
 * { "orderProcess": { "version": "2026-12-10.1" } }
 * ```
 *
 * The file is the bundle's {@see ModelVersionLock}; only the version is read
 * here. A deployment without the file, or a file without an entry for the
 * process, means {@see ModelVersion::INITIAL}. A file that is not valid fails
 * with an exception: guessing a version there could migrate instances onto
 * the wrong model.
 */
final class VersionFileResolver implements ModelVersionResolver
{
    public const string FILE = ModelVersionLock::FILE;

    private const int PAGE_SIZE = 100;

    /** @var array<string, array<string, ModelVersion>> per engine endpoint and deployment id; deployments never change */
    private array $files = [];

    public function definitions(FlowableClientInterface $client, string $processKey): array
    {
        $definitions = [];
        foreach (Paging::all(static fn (int $start): array => $client->listProcessDefinitions(['key' => $processKey, 'start' => $start, 'size' => self::PAGE_SIZE])) as $row) {
            if (!\is_string($row['id'] ?? null) || !\is_int($row['version'] ?? null)) {
                continue;
            }
            $versions = \is_string($row['deploymentId'] ?? null) ? $this->file($client, $row['deploymentId']) : [];
            $definitions[] = new ProcessDefinitionVersion($row['id'], $row['version'], $versions[$processKey] ?? ModelVersion::initial());
        }
        usort($definitions, static fn (ProcessDefinitionVersion $a, ProcessDefinitionVersion $b): int => $b->engineVersion <=> $a->engineVersion);

        return $definitions;
    }

    /** @return array<string, ModelVersion> */
    private function file(FlowableClientInterface $client, string $deploymentId): array
    {
        // Two API configurations may point at different engines with the same deployment ids.
        return $this->files[$client->getEndpoint() . "\0" . $deploymentId] ??= self::parse($client->getDeploymentResource($deploymentId, self::FILE), $deploymentId);
    }

    /** @return array<string, ModelVersion> */
    private static function parse(?string $json, string $deploymentId): array
    {
        if (null === $json) {
            return [];
        }
        try {
            return ModelVersionLock::fromJson($json)->versions();
        } catch (\UnexpectedValueException $e) {
            throw new \UnexpectedValueException(sprintf('Deployment %s: %s', $deploymentId, $e->getMessage()), 0, $e);
        }
    }
}
