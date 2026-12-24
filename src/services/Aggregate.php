<?php

namespace urgesta\stars\services;

/** Vote rules and the numbers shown to visitors. No database, so it can be tested alone. */
class Aggregate
{
    public const MODE_STARS = 'stars';
    public const MODE_THUMBS = 'thumbs';

    /** Is this a vote the mode allows? Stars: 1 to 5. Thumbs: 0 (down) or 1 (up). */
    public static function validValue(mixed $value, string $mode): bool
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^\d$/', $value))) {
            return false;
        }
        $v = (int)$value;
        return $mode === self::MODE_THUMBS ? ($v === 0 || $v === 1) : ($v >= 1 && $v <= 5);
    }

    /** Average for stars (1 decimal), share of thumbs up as a whole percent for thumbs. Null with no votes. */
    public static function average(int $count, int $sum, string $mode): float|int|null
    {
        if ($count <= 0) {
            return null;
        }
        if ($mode === self::MODE_THUMBS) {
            return (int)round($sum / $count * 100);
        }
        return round($sum / $count, 1);
    }

    /**
     * schema.org AggregateRating as a JSON-LD string, or null when it must not be shown:
     * the owner has not turned it on, the mode is thumbs, or there are fewer real votes than the minimum.
     */
    public static function schemaJson(string $name, int $count, int $sum, string $mode, bool $enabled, int $minVotes = 1): ?string
    {
        if (!$enabled || $mode !== self::MODE_STARS || $count < max(1, $minVotes)) {
            return null;
        }
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'CreativeWork',
            'name' => $name,
            'aggregateRating' => [
                '@type' => 'AggregateRating',
                'ratingValue' => (string)self::average($count, $sum, $mode),
                'ratingCount' => $count,
                'bestRating' => 5,
                'worstRating' => 1,
            ],
        ];
        // JSON_HEX_TAG keeps a title like "</script>" from ending the script block.
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }
}
