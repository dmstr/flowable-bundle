<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

use Dmstr\Flowable\Client\FlowableClientInterface;

/**
 * Turns the model versions of a process into the Flowable definitions of
 * the current environment. Several definitions may carry the same model
 * version (e.g. a redeploy with unchanged model).
 */
interface ModelVersionResolver
{
    /**
     * @return list<ProcessDefinitionVersion> newest Flowable version first
     */
    public function definitions(FlowableClientInterface $client, string $processKey): array;
}
