<?php
declare(strict_types=1);

/**
 * Detects overlapping time blocks. Pure logic (no DB) so it can be unit-tested;
 * forUser() loads the user's events and runs the detection.
 */
final class ConflictDetector
{
    /** True when [aStart,aEnd) and [bStart,bEnd) overlap. Touching edges do not count. */
    public static function overlaps(string $aStart, string $aEnd, string $bStart, string $bEnd): bool
    {
        return strtotime($aStart) < strtotime($bEnd) && strtotime($bStart) < strtotime($aEnd);
    }

    /**
     * Items in $existing that overlap the candidate block.
     * @param array<int,array{id?:int,title:string,start_at:string,end_at:string,all_day?:int}> $existing
     */
    public static function conflictsWith(string $start, string $end, array $existing, ?int $ignoreId = null): array
    {
        $out = [];
        foreach ($existing as $e) {
            if (!empty($e['all_day'])) {
                continue;   // all-day markers (holidays, deadlines) do not block time
            }
            if ($ignoreId !== null && (int) ($e['id'] ?? 0) === $ignoreId) {
                continue;
            }
            if (self::overlaps($start, $end, $e['start_at'], $e['end_at'])) {
                $out[] = $e;
            }
        }
        return $out;
    }

    /**
     * All overlapping pairs inside a list (sweep line, O(n log n + k)).
     * @return array<int,array{a:array,b:array,overlap_minutes:int}>
     */
    public static function findAll(array $items): array
    {
        $items = array_values(array_filter($items, static fn($e) => empty($e['all_day'])));
        usort($items, static fn($x, $y) => strtotime($x['start_at']) <=> strtotime($y['start_at']));
        $pairs = [];
        $active = [];
        foreach ($items as $cur) {
            $curStart = strtotime($cur['start_at']);
            $active = array_values(array_filter($active, static fn($a) => strtotime($a['end_at']) > $curStart));
            foreach ($active as $a) {
                $overlap = min(strtotime($a['end_at']), strtotime($cur['end_at'])) - $curStart;
                $pairs[] = ['a' => $a, 'b' => $cur, 'overlap_minutes' => (int) round($overlap / 60)];
            }
            $active[] = $cur;
        }
        return $pairs;
    }

    /** Conflicts in the user's calendar between two datetimes. */
    public static function forUser(int $userId, string $from, string $to): array
    {
        return self::findAll(Event::between($userId, $from, $to));
    }

    /** Events that would clash with a new/edited event. */
    public static function forCandidate(int $userId, string $start, string $end, ?int $ignoreId = null): array
    {
        return self::conflictsWith($start, $end, Event::between($userId, $start, $end), $ignoreId);
    }
}
