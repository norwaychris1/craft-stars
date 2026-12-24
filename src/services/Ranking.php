<?php

namespace urgesta\stars\services;

use craft\elements\db\ElementQuery;
use craft\elements\Entry;
use yii\db\Expression;

/**
 * Sorting entries by rating, in the entry index and in element queries:
 *   craft.entries.orderBy('urgesta_stars_avg DESC')   (best rated first)
 *   craft.entries.orderBy('urgesta_stars_count DESC') (most votes first)
 * Entries with no votes count as zero.
 */
class Ranking
{
    public const AVG = 'urgesta_stars_avg';
    public const COUNT = 'urgesta_stars_count';

    /** SQL for a value taken from the summary table row of the entry being sorted. */
    public static function sql(string $key): ?string
    {
        // The COALESCE sits outside the SELECT, so an entry with no summary row counts as 0 (not NULL, which sorts first on PostgreSQL).
        $row = 'COALESCE((SELECT %s FROM {{%%urgesta_stars_summary}} [[ugs]] WHERE [[ugs.elementId]] = [[elements.id]] AND [[ugs.siteId]] = [[elements_sites.siteId]]), 0)';
        return match ($key) {
            self::AVG => sprintf($row, 'CAST([[ugs.voteSum]] AS DECIMAL(12,4)) / NULLIF([[ugs.voteCount]], 0)'),
            self::COUNT => sprintf($row, '[[ugs.voteCount]]'),
            default => null,
        };
    }

    /**
     * Swaps the two sort names in an orderBy array for real SQL expressions.
     * @param array $orderBy the query's orderBy, column => direction
     * @return array|null the new orderBy, or null when it names neither of ours
     */
    public static function rewrite(array $orderBy): ?array
    {
        $changed = false;
        $out = [];
        foreach ($orderBy as $col => $dir) {
            $sql = is_string($col) ? self::sql($col) : null;
            if ($sql === null) {
                is_string($col) ? $out[$col] = $dir : $out[] = $dir;
                continue;
            }
            $changed = true;
            // Ties go to the later entry id so the order is steady.
            $out[] = new Expression($sql . ($dir === SORT_ASC ? ' ASC' : ' DESC'));
        }
        return $changed ? $out : null;
    }

    public static function onBeforePrepare(\yii\base\Event $e): void
    {
        /** @var ElementQuery $q */
        $q = $e->sender;
        if (!$q instanceof \craft\elements\db\EntryQuery || empty($q->orderBy) || !is_array($q->orderBy)) {
            return;
        }
        $new = self::rewrite($q->orderBy);
        if ($new !== null) {
            $q->orderBy = $new;
        }
    }
}
