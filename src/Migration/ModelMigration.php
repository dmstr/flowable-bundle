<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One step of a process model: moves every running instance of a process from
 * one model version to the next. The class holds only the rules; collecting,
 * validating, writing and reporting is done by {@see MigrationRunner}.
 *
 * ```php
 * final class OrderProcess20261210 implements ModelMigration
 * {
 *     public function process(): string { return 'orderProcess'; }
 *     public function from(): string { return 'initial'; }
 *     public function to(): string { return '2026-12-10.1'; }
 *
 *     public function plan(MigrationPlan $plan): void
 *     {
 *         $plan
 *             ->activity('review', 'reviewBackoffice')
 *             ->rename('result', 'reviewResult')
 *             ->convert('reviewResult', ['nb' => 'notAssessable']);
 *     }
 * }
 * ```
 *
 * Implementations in the application are tagged automatically (autoconfigure)
 * and reach the runner through {@see TaggedMigrationSource}.
 */
#[AutoconfigureTag(self::TAG)]
interface ModelMigration
{
    public const string TAG = 'dmstr_flowable.model_migration';

    /** The process definition key, e.g. `orderProcess`. */
    public function process(): string;

    /** Source model version, see {@see ModelVersion}: `initial` or e.g. `2026-12-02.1`. */
    public function from(): string;

    /** Target model version, later than {@see self::from()}. */
    public function to(): string;

    public function plan(MigrationPlan $plan): void;
}
