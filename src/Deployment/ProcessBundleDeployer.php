<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Deployment;

use Dmstr\Flowable\Client\FlowableClientInterface;
use Dmstr\Flowable\Migration\ModelVersionLock;
use Dmstr\Flowable\Service\FlowableAuditLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Deploys a {@see ProcessBundle} into the engine's three repositories, once
 * per change.
 *
 * Idempotency is the requirement: a deployment job typically runs on every
 * release, and unchanged models must not create a new definition version,
 * otherwise running instances spread over versions nobody chose. The marker
 * ({@see ProcessBundle::marker()}) travels as a resource inside the `.bar`
 * and is compared with the one of the newest deployment of the same name.
 * The deployment `category` cannot carry it: the engine's upload endpoint
 * ignores that field.
 *
 * Order: DMN and event resources first, the `.bar` last. The `.bar` carries
 * the marker, so a failure in an earlier stage leaves no marker behind and
 * the next run retries everything. The price is a repeated DMN or event
 * upload on retry, which only creates an unused version.
 *
 * A bundle with a version file ({@see ModelVersionLock}) is only deployed
 * when the file matches its models: a changed model under an old version
 * would label the new definition with the version of the old one, and the
 * migration runner would treat both as the same model.
 *
 * Every upload is written to the audit channel (via "cli").
 */
final class ProcessBundleDeployer
{
    public function __construct(
        private readonly FlowableAuditLogger $auditLogger,
        #[Autowire('%dmstr_flowable.process_bundle.marker_resource%')]
        private readonly string $markerResource,
    ) {
    }

    public function markerResource(): string
    {
        return $this->markerResource;
    }

    /**
     * @param ?callable(string): void $onProgress receives one line per uploaded resource
     *
     * @return bool true when something was deployed, false when the bundle was
     *              unchanged and nothing was sent
     *
     * @throws \RuntimeException when the version file does not match the models
     */
    public function deploy(
        FlowableClientInterface $client,
        ProcessBundle $bundle,
        ?string $actor,
        bool $force = false,
        ?callable $onProgress = null,
    ): bool {
        $report = $onProgress ?? static function (string $message): void {};
        $this->assertVersionFileMatches($bundle);

        if (!$force && $this->isUnchanged($client, $bundle)) {
            return false;
        }

        // Built before the first upload, so a collision fails before anything is sent.
        $archive = $this->canTrackChanges($bundle) ? $bundle->archive($this->markerResource) : null;

        foreach ($bundle->dmnFiles() as $file) {
            $filename = basename($file);
            $content = ProcessBundle::read($file);
            $this->upload('dmn.deployment.upload', $actor, $bundle, $filename, $content,
                static fn (): array => $client->createDmnDeployment($filename, $content, ['deployment-name' => $bundle->name]));
            $report(sprintf('DMN engine: %s', $filename));
        }

        foreach ($bundle->eventFiles() as $file) {
            // This endpoint reads its metadata from the query string, camelCase.
            $filename = basename($file);
            $content = ProcessBundle::read($file);
            $this->upload('event_deployment.upload', $actor, $bundle, $filename, $content,
                static fn (): array => $client->createEventDeployment($filename, $content, ['deploymentName' => $bundle->name]));
            $report(sprintf('event registry: %s', $filename));
        }

        if (null !== $archive) {
            $filename = BarArchive::fileName($bundle->name);
            $this->upload('deployment.upload', $actor, $bundle, $filename, $archive,
                static fn (): array => $client->createDeployment($filename, $archive, ['deployment-name' => $bundle->name]));
            $report(sprintf('process engine: %s (%d resources)', $filename, \count($bundle->bpmnFiles()) + \count($bundle->generatedResources())));
        }

        return true;
    }

    /**
     * @throws \RuntimeException listing every finding when the bundle's version
     *                           file does not match its models
     */
    public function assertVersionFileMatches(ProcessBundle $bundle): void
    {
        $lock = ModelVersionLock::fromDirectory($bundle->directory);
        if (null === $lock) {
            return;
        }
        $findings = $lock->findings(ModelVersionLock::fingerprintsOfFiles($bundle->bpmnFiles()));
        if ([] !== $findings) {
            throw new \RuntimeException(sprintf(
                "%s does not match the models of %s, nothing deployed:\n  %s\nRun flowable:process:versions --update and commit the file.",
                ModelVersionLock::FILE,
                $bundle->name,
                implode("\n  ", $findings),
            ));
        }
    }

    /**
     * Without BPMN there is no process deployment to carry the marker, so such
     * a bundle is deployed on every run.
     */
    public function canTrackChanges(ProcessBundle $bundle): bool
    {
        return [] !== $bundle->bpmnFiles();
    }

    /**
     * A deployment without the marker resource (e.g. one made before this
     * deployer was used) counts as changed: the first run deploys once and is
     * idempotent from then on.
     */
    private function isUnchanged(FlowableClientInterface $client, ProcessBundle $bundle): bool
    {
        if (!$this->canTrackChanges($bundle)) {
            return false;
        }

        // The sort key is `deployTime`; `deploymentTime`, the spelling of the
        // response, is rejected with 400 (flowable-rest 8.0.0).
        $envelope = $client->listDeployments(['name' => $bundle->name, 'sort' => 'deployTime', 'order' => 'desc', 'size' => 1]);
        $newest = \is_array($envelope['data'] ?? null) ? ($envelope['data'][0] ?? null) : null;
        $id = \is_array($newest) ? ($newest['id'] ?? null) : null;
        if (!\is_string($id) || '' === $id) {
            return false;
        }

        return $client->getDeploymentResource($id, $this->markerResource) === $bundle->marker();
    }

    /** @param \Closure(): array<string, mixed> $call */
    private function upload(string $action, ?string $actor, ProcessBundle $bundle, string $filename, string $content, \Closure $call): void
    {
        $this->auditLogger->audited(
            $action,
            FlowableAuditLogger::VIA_CLI,
            $actor,
            null,
            ['bundle' => $bundle->name, 'file' => $filename, 'sha256' => hash('sha256', $content)],
            $call,
            static fn (array $deployment): array => ['deployment' => $deployment['id'] ?? null],
        );
    }
}
