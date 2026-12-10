<?php
// file generated with AI assistance: Claude Code - 2026-12-08 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Migration;

/**
 * Reads every row of a paged Flowable list (`{data, total, start, size}`).
 *
 * @internal
 */
final class Paging
{
    /**
     * @param \Closure(int): array<string, mixed> $page one page from the given start offset
     *
     * @return list<array<string, mixed>>
     */
    public static function all(\Closure $page): array
    {
        $rows = [];
        $start = 0;
        do {
            $answer = $page($start);
            $data = array_values(array_filter((array) ($answer['data'] ?? []), \is_array(...)));
            $rows = [...$rows, ...$data];
            $start += \count($data);
            $total = \is_int($answer['total'] ?? null) ? $answer['total'] : $start;
        } while ([] !== $data && $start < $total);

        return $rows;
    }
}
