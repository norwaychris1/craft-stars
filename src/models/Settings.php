<?php

namespace urgesta\stars\models;

use craft\base\Model;

class Settings extends Model
{
    /** stars (1 to 5) or thumbs (up or down) */
    public string $mode = 'stars';
    /** Print schema.org AggregateRating. Off until the owner turns it on. */
    public bool $enableSchema = false;
    /** Fewest real votes before the schema is printed */
    public int $minVotesForSchema = 3;
    /** Votes one voter may cast a minute */
    public int $votesPerVoterPerMinute = 10;
    /** New votes one entry takes a minute, from everyone */
    public int $votesPerEntryPerMinute = 60;

    protected function defineRules(): array
    {
        return [
            [['mode'], 'in', 'range' => ['stars', 'thumbs']],
            [['enableSchema'], 'boolean'],
            [['minVotesForSchema', 'votesPerVoterPerMinute', 'votesPerEntryPerMinute'], 'integer', 'min' => 1, 'max' => 100000],
        ];
    }
}
