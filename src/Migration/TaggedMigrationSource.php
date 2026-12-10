<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * The {@see ModelMigration} services of the application, collected by their
 * tag.
 */
final readonly class TaggedMigrationSource implements MigrationSource
{
    /**
     * @param iterable<ModelMigration> $migrations
     */
    public function __construct(
        #[AutowireIterator(ModelMigration::TAG)]
        private iterable $migrations,
    ) {
    }

    public function migrations(): iterable
    {
        return $this->migrations;
    }
}
