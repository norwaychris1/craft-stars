<?php

namespace urgesta\stars\services;

use Craft;
use craft\db\Query;

/** Saves votes and keeps the per-entry summary right. */
class Votes
{
    public const VOTES = '{{%urgesta_stars_votes}}';
    public const SUMMARY = '{{%urgesta_stars_summary}}';

    /**
     * One vote per voter per entry. Voting again replaces the earlier vote, so a voter counts once.
     * @return array{count:int,sum:int}
     */
    public static function cast(int $elementId, int $siteId, string $voterKey, int $value): array
    {
        $db = Craft::$app->getDb();
        $now = gmdate('Y-m-d H:i:s');
        $tx = $db->beginTransaction();
        try {
            $where = ['elementId' => $elementId, 'siteId' => $siteId, 'voterKey' => $voterKey];
            $existing = (new Query())->from(self::VOTES)->where($where)->exists($db);
            if ($existing) {
                $db->createCommand()->update(self::VOTES, ['value' => $value, 'dateUpdated' => $now], $where)->execute();
            } else {
                $db->createCommand()->insert(self::VOTES, $where + [
                    'value' => $value, 'dateCreated' => $now, 'dateUpdated' => $now,
                    'uid' => \craft\helpers\StringHelper::UUID(),
                ])->execute();
            }
            $row = (new Query())->select(['c' => 'COUNT(*)', 's' => 'COALESCE(SUM([[value]]), 0)'])
                ->from(self::VOTES)->where(['elementId' => $elementId, 'siteId' => $siteId])->one($db);
            $count = (int)$row['c'];
            $sum = (int)$row['s'];
            $key = ['elementId' => $elementId, 'siteId' => $siteId];
            if ((new Query())->from(self::SUMMARY)->where($key)->exists($db)) {
                $db->createCommand()->update(self::SUMMARY, ['voteCount' => $count, 'voteSum' => $sum, 'dateUpdated' => $now], $key)->execute();
            } else {
                $db->createCommand()->insert(self::SUMMARY, $key + ['voteCount' => $count, 'voteSum' => $sum, 'dateUpdated' => $now])->execute();
            }
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
        return ['count' => $count, 'sum' => $sum];
    }

    /** @return array{count:int,sum:int} */
    public static function summary(int $elementId, int $siteId): array
    {
        $row = (new Query())->select(['voteCount', 'voteSum'])->from(self::SUMMARY)
            ->where(['elementId' => $elementId, 'siteId' => $siteId])->one();
        return ['count' => (int)($row['voteCount'] ?? 0), 'sum' => (int)($row['voteSum'] ?? 0)];
    }

    /** Removes every vote on one entry (one site) and its summary. @return int votes removed */
    public static function reset(int $elementId, int $siteId): int
    {
        $db = Craft::$app->getDb();
        $tx = $db->beginTransaction();
        try {
            $n = $db->createCommand()->delete(self::VOTES, ['elementId' => $elementId, 'siteId' => $siteId])->execute();
            $db->createCommand()->delete(self::SUMMARY, ['elementId' => $elementId, 'siteId' => $siteId])->execute();
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
        return $n;
    }

    /** Entries with votes, most voted first. @return array<int,array{elementId:int,siteId:int,count:int,sum:int}> */
    public static function topRows(int $limit = 200): array
    {
        $rows = (new Query())->select(['elementId', 'siteId', 'voteCount', 'voteSum'])->from(self::SUMMARY)
            ->where(['>', 'voteCount', 0])->orderBy(['voteCount' => SORT_DESC, 'elementId' => SORT_ASC])->limit($limit)->all();
        return array_map(static fn($r) => [
            'elementId' => (int)$r['elementId'], 'siteId' => (int)$r['siteId'],
            'count' => (int)$r['voteCount'], 'sum' => (int)$r['voteSum'],
        ], $rows);
    }
}
