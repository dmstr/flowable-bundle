<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Deployment;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Adds resources built at deploy time to a process bundle, e.g. a snapshot of
 * application data that form schemas reference. Implementations are found by
 * autoconfiguration; `flowable:process:deploy` asks each of them.
 *
 * The content counts towards the bundle's checksum marker, so it must be
 * deterministic: the same data must give the same bytes, otherwise every run
 * deploys a new definition version.
 */
#[AutoconfigureTag(self::TAG)]
interface GeneratedResourceProvider
{
    public const string TAG = 'dmstr_flowable.generated_resource_provider';

    /**
     * @return list<GeneratedResource> nothing when the bundle does not need this provider
     */
    public function resources(ProcessBundle $bundle): array;
}
