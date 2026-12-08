<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Command;

use Dmstr\Flowable\Client\FlowableClientLocator;
use Dmstr\Flowable\Deployment\GeneratedResourceProvider;
use Dmstr\Flowable\Deployment\ProcessBundle;
use Dmstr\Flowable\Deployment\ProcessBundleDeployer;
use Dmstr\Flowable\Service\FlowableAuditLogger;
use Dmstr\Flowable\Service\FlowableVariableMapper;
use Dmstr\Flowable\Service\InputSchemaValidator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Deploys one process bundle directory (BPMN, form schemas, DMN, event
 * resources) into the engine, once per change; see
 * {@see ProcessBundleDeployer}. Made to run as a deployment job on every
 * release: unchanged models deploy nothing.
 *
 * Resources from the application's {@see GeneratedResourceProvider}s are added
 * to the bundle before the checksum is taken.
 */
#[AsCommand(name: 'flowable:process:deploy', description: 'Deploy a process bundle directory into the engine, only when its models changed')]
final class ProcessDeployCommand extends AbstractFlowableCommand
{
    /**
     * @param iterable<GeneratedResourceProvider> $providers
     */
    public function __construct(
        FlowableClientLocator $locator,
        InputSchemaValidator $validator,
        FlowableVariableMapper $variableMapper,
        FlowableAuditLogger $auditLogger,
        private readonly ProcessBundleDeployer $deployer,
        #[AutowireIterator(GeneratedResourceProvider::TAG)]
        private readonly iterable $providers,
    ) {
        parent::__construct($locator, $validator, $variableMapper, $auditLogger);
    }

    protected function configure(): void
    {
        $this->addApiConfigurationOption();
        $this->addOption('acting-user', 'u', InputOption::VALUE_REQUIRED, 'Acting za7 user UUID (recorded on the audit channel)');
        $this
            ->addArgument('directory', InputArgument::REQUIRED, 'Bundle directory: flat, or with bpmn/, dmn/ and event-registry/')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Deployment name (default: directory name)')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Deploy even when the models are unchanged')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'List what would be deployed without contacting the engine');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $name = $input->getOption('name');
            $bundle = $this->withGeneratedResources($io, ProcessBundle::fromDirectory(
                (string) $input->getArgument('directory'),
                null !== $name ? (string) $name : null,
            ));

            $io->writeln(sprintf('<info>%s</info> from %s', $bundle->name, $bundle->directory));
            $io->writeln(sprintf(
                '  %d BPMN/form, %d DMN, %d event-registry resource(s), %s',
                \count($bundle->bpmnFiles()),
                \count($bundle->dmnFiles()),
                \count($bundle->eventFiles()),
                $bundle->marker(),
            ));

            $this->deployer->assertVersionFileMatches($bundle);
            if (true === $input->getOption('dry-run')) {
                foreach ($bundle->files() as $file) {
                    $io->writeln('  · ' . basename($file));
                }
                foreach (array_keys($bundle->generatedResources()) as $filename) {
                    $io->writeln('  · ' . $filename . ' (generated)');
                }
                $io->success(sprintf('%s: dry run, nothing sent to the engine.', $bundle->name));

                return self::SUCCESS;
            }

            if (!$this->deployer->canTrackChanges($bundle)) {
                $io->warning('No BPMN or form resources, so no process deployment can carry the checksum: this bundle is deployed on every run.');
            }

            $actor = $this->requireActingUser($input);
            $deployed = $this->deployer->deploy(
                $this->client($input),
                $bundle,
                $actor,
                true === $input->getOption('force'),
                static fn (string $message) => $io->writeln('  → ' . $message),
            );

            $io->success($deployed
                ? sprintf('%s: deployed.', $bundle->name)
                : sprintf('%s: models unchanged, nothing deployed (--force deploys anyway).', $bundle->name));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $io->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function withGeneratedResources(SymfonyStyle $io, ProcessBundle $bundle): ProcessBundle
    {
        foreach ($this->providers as $provider) {
            foreach ($provider->resources($bundle) as $resource) {
                $bundle = $bundle->withGeneratedResource($resource->filename, $resource->content);
                $io->writeln(sprintf('  + %s (generated)', $resource->filename));
                foreach ($resource->notes as $note) {
                    $io->writeln('    ' . $note);
                }
                foreach ($resource->warnings as $warning) {
                    $io->warning(sprintf('%s: %s', $resource->filename, $warning));
                }
            }
        }

        return $bundle;
    }
}
