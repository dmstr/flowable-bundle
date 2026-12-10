<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Fixtures\Deployment;

use Dmstr\Flowable\Deployment\GeneratedResource;
use Dmstr\Flowable\Deployment\GeneratedResourceProvider;
use Dmstr\Flowable\Deployment\ProcessBundle;

/** An application's provider: a snapshot of settings, only for bundles with BPMN. */
final class SettingsSnapshotProvider implements GeneratedResourceProvider
{
    public const string FILE = 'settings-snapshot.json';

    public function resources(ProcessBundle $bundle): array
    {
        if ([] === $bundle->bpmnFiles()) {
            return [];
        }

        return [new GeneratedResource(self::FILE, "{\"currencies\": []}\n", ['currencies: 0 entries'], ['the list "currencies" is empty'])];
    }
}
