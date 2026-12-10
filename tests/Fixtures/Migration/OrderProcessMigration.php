<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Fixtures\Migration;

use Dmstr\Flowable\Migration\MigrationPlan;
use Dmstr\Flowable\Migration\ModelMigration;

/**
 * An application's migration, registered as a plain service (no tag): it
 * reaches the runner only through autoconfiguration.
 */
final class OrderProcessMigration implements ModelMigration
{
    public const string PROCESS = 'orderProcess';
    public const string TO = '2026-12-10.1';

    public function process(): string
    {
        return self::PROCESS;
    }

    public function from(): string
    {
        return 'initial';
    }

    public function to(): string
    {
        return self::TO;
    }

    public function plan(MigrationPlan $plan): void
    {
        $plan->activity('review', 'reviewBackoffice');
    }
}
