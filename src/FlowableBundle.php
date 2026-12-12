<?php
// file generated with AI assistance: Claude Code - 2026-06-16 00:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable;

use Dmstr\Flowable\DependencyInjection\LiteralMcpSwitchesPass;
use Dmstr\Flowable\DependencyInjection\McpToolInputValidationPass;
use Dmstr\Flowable\Schema\FormSchemaDialect;
use Dmstr\Flowable\Worker\ExternalWorkerHandlerInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Reusable Flowable BPMN engine pass-through bundle.
 *
 * Self-wiring: ships its own DI service definitions (loadExtension) and its
 * own compiler passes (build), and needs no entry in the consuming
 * application's services.yaml.
 *
 * The bundle exposes Doctrine-less API Platform pass-through resources under
 * /api/flowable/*, an HTTP FlowableClient resolved per request from an
 * ApiConfiguration of type "flowable", and matching flowable:* CLI commands.
 *
 * API Platform discovers the ApiResource classes automatically because they
 * live under <bundle>/src/ApiResource and every registered bundle's
 * src/ApiResource directory is scanned (see ApiPlatformExtension), so the
 * application's api_platform.mapping.paths is left untouched.
 *
 * Configuration (config/packages/dmstr_flowable.yaml, all optional):
 *
 *     dmstr_flowable:
 *         mcp:
 *             read: false   # publish read-only McpTool operations
 *             write: false  # publish all other (writing) McpTool operations
 *             deploy: false # also publish the deploy tools (needs write)
 *         form_schema:
 *             # $schema of a form envelope whose form schema declares none
 *             default_dialect: 'http://json-schema.org/draft-07/schema#'
 *
 * All switches default to off, so installing symfony/mcp-bundle in the
 * application exposes no Flowable tool until it is enabled explicitly (see
 * Metadata\McpToolSwitchResourceMetadataCollectionFactory). Each switch must
 * be a literal boolean when the container is built; an env placeholder or a
 * string fails the build (see DependencyInjection\LiteralMcpSwitchesPass).
 *
 * The arguments of every MCP tool call of the bundle's resources are
 * validated in one place in front of the tool's provider, also when an
 * application replaces that provider (State\McpToolInputValidationProvider,
 * hooked into API Platform's provider chain by
 * DependencyInjection\McpToolInputValidationPass; the build fails when API
 * Platform's MCP support is on and the chain offers no place to hook in).
 */
final class FlowableBundle extends AbstractBundle
{
    /** Config root; the derived default would be "flowable". */
    protected string $extensionAlias = 'dmstr_flowable';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('mcp')
                    ->info('Publication of the bundle\'s API Platform McpTool operations as MCP tools.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('read')
                            ->info('Publish read-only tools (annotations readOnlyHint: true).')
                            ->defaultFalse()
                        ->end()
                        ->booleanNode('write')
                            ->info('Publish all other tools; a tool without readOnlyHint: true counts as writing.')
                            ->defaultFalse()
                        ->end()
                        ->booleanNode('deploy')
                            ->info('Also publish the deploy tools (flowable_deploy_bundle, flowable_dmn_deploy); needs write. Deployed BPMN can run scripts on the engine.')
                            ->defaultFalse()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('process_bundle')
                    ->info('flowable:process:deploy and its ProcessBundleDeployer.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('marker_resource')
                            ->info('File name of the checksum marker inside the .bar. Changing it makes the next deploy of every bundle count as changed.')
                            ->defaultValue('deployment-checksum.txt')
                            ->validate()
                                ->ifTrue(static fn (mixed $v): bool => !\is_string($v) || '' === $v || basename($v) !== $v)
                                ->thenInvalid('marker_resource must be a plain file name, got %s.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('form_schema')
                    ->info('The runtime form input schemas (GET /tasks/{id}/input_schema, GET /process_definitions/{id}/input_schema, flowable_get_task_form).')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('default_dialect')
                            ->info('$schema at the envelope root when the form schema declares none. A form schema that declares $schema keeps it.')
                            ->defaultValue(FormSchemaDialect::DRAFT_07)
                            ->validate()
                                ->ifTrue(static fn (mixed $v): bool => !\is_string($v) || '' === trim($v))
                                ->thenInvalid('default_dialect must be a non-blank string, got %s.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array{mcp: array{read: bool, write: bool, deploy: bool}, process_bundle: array{marker_resource: string}, form_schema: array{default_dialect: string}} $config
     */
    public function loadExtension(
        array $config,
        ContainerConfigurator $container,
        ContainerBuilder $builder,
    ): void {
        // Absolute bundle directory, so config/services.yaml can locate the
        // bundle's own ApiResource dir regardless of install location
        // (vendor/ vs. a composer path-repo) — never assume %kernel.project_dir%.
        $builder->setParameter('dmstr_flowable.dir', \dirname(__DIR__));
        $builder->setParameter('dmstr_flowable.mcp.read', $config['mcp']['read']);
        $builder->setParameter('dmstr_flowable.mcp.write', $config['mcp']['write']);
        $builder->setParameter('dmstr_flowable.mcp.deploy', $config['mcp']['deploy']);
        $builder->setParameter('dmstr_flowable.process_bundle.marker_resource', $config['process_bundle']['marker_resource']);
        $builder->setParameter('dmstr_flowable.form_schema.default_dialect', $config['form_schema']['default_dialect']);
        $container->import(\dirname(__DIR__).'/config/services.yaml');

        // External worker handlers are discovered by interface, so a consuming
        // application writes a class implementing ExternalWorkerHandlerInterface
        // and is done — no #[AutoconfigureTag], no services.yaml entry. The
        // registry consumes the tag (see config/services.yaml).
        $builder->registerForAutoconfiguration(ExternalWorkerHandlerInterface::class)
            ->addTag('flowable.external_worker_handler');
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // Checks the final switch values, after the application's
        // configuration and parameters are merged (loadExtension() sees only
        // the bundle's own configuration).
        $container->addCompilerPass(
            new LiteralMcpSwitchesPass(),
            LiteralMcpSwitchesPass::TYPE,
            LiteralMcpSwitchesPass::PRIORITY,
        );

        // Decorates the read step of the MCP provider chain; a pass because
        // whether API Platform's MCP handler and which chain exist is known
        // only after all extensions are loaded.
        $container->addCompilerPass(
            new McpToolInputValidationPass(),
            McpToolInputValidationPass::TYPE,
            McpToolInputValidationPass::PRIORITY,
        );
    }

    public function prependExtension(
        ContainerConfigurator $container,
        ContainerBuilder $builder,
    ): void {
        // Dedicated "flowable" Monolog channel for pass-through write auditing
        // (replaces the Gedmo audit log, which would require Doctrine).
        if ($builder->hasExtension('monolog')) {
            $builder->prependExtensionConfig('monolog', ['channels' => ['flowable']]);
        }
    }
}
// - revised 2026-10-09 (mcp.deploy switch)
// - revised 2026-11-26 (compiler pass rejecting non-boolean MCP switches)
// - revised 2026-11-26 (compiler pass for the central MCP tool input validation)
