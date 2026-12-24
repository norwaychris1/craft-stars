# Entry Stars, for Craft

Entry Stars adds ratings to Craft CMS entries: five stars, or thumbs up and down. Each browser votes once per entry, you show the average in your templates, and you can turn on schema.org rating markup built from the real votes.

It stores no IP address, no user agent and no account detail. It makes no call to an outside server and has no analytics.

## Requirements

- Craft CMS 5.0 or later
- PHP 8.2 or later

## Install

From the Plugin Store, search for "Entry Stars", or from a terminal in your Craft project:

```
composer require urgesta/craft-stars
php craft plugin/install urgesta-stars
```

Installing adds two tables, `urgesta_stars_votes` and `urgesta_stars_summary`.

## Use

In an entry template:

```twig
{{ craft.stars.widget(entry) }}
```

That prints the buttons, the current average and the vote count, with a small inline script that sends the vote and updates the text. Style it with the classes `urgesta-stars`, `urgesta-stars__buttons` and `urgesta-stars__summary`.

Other tags:

```twig
{{ craft.stars.average(entry) }}   {# 4.3 for stars, 67 (percent liked) for thumbs, null with no votes #}
{{ craft.stars.count(entry) }}     {# number of voters #}
{{ craft.stars.schema(entry) }}    {# schema.org markup, or nothing #}
```

Put `craft.stars.schema(entry)` in your page head.

## Control panel

- **Ratings** in the main menu lists every entry with votes: average, count, and a Reset button that removes all votes on that entry (needs the "Reset ratings" permission).
- The list shows only entries the signed-in user may view in Craft's own control panel, and Reset also needs the right to save that entry (a 403 otherwise), on top of the plugin permissions.
- In the entry index, open View and tick **Rating** to show the average and count as a column. Rating and Votes are also in the sort menu.

## Sorting and GraphQL

```twig
{% set best = craft.entries.section('articles').orderBy('urgesta_stars_avg DESC').limit(5).all() %}
{% set popular = craft.entries.section('articles').orderBy('urgesta_stars_count DESC').all() %}
```

Entries with no votes count as zero. In GraphQL every entry has `starsAverage` (a float, null with no votes) and `starsCount`:

```graphql
{ entries(section: "articles") { title starsAverage starsCount } }
```

## Settings

Settings, Plugins, Entry Stars, or a `config/urgesta-stars.php` file:

```php
return [
    'mode' => 'stars',                   // stars or thumbs
    'enableSchema' => false,             // schema.org AggregateRating, off by default
    'minVotesForSchema' => 3,
    'votesPerVoterPerMinute' => 10,
    'votesPerEntryPerMinute' => 60,
];
```

Pick a mode before you collect votes. Changing it later keeps the old votes, but stars and thumbs numbers do not mix.

## Who counts as one voter

- A visitor gets a random id in a first-party cookie (`urgesta_stars_id`, one year, HTTP only). Only a hash of it is saved. A visitor who clears cookies or uses another browser can vote again.
- A signed-in user counts once, in any browser.
- Voting again changes the earlier vote. It does not add a second one.

This stops casual repeat voting. It does not stop a determined person, because without an IP address there is nothing else to hold them to. A script that sends no cookie counts as a new voter each time, so the per-entry limit (`votesPerEntryPerMinute`, 60 by default) is what caps it. Lower that number on a busy site, and treat the average as a guide, not proof.

## Schema markup

`craft.stars.schema(entry)` prints an AggregateRating script tag only when all of these are true: you turned it on, the mode is stars, and the entry has at least the minimum number of real votes. Search engines have their own rules about which pages may show rating markup, so check them before turning this on.

## Behind a static page cache

The widget carries a signed token for its own entry, so cached pages keep working. The vote endpoint does not use Craft's CSRF token, since a cached page holds an old one. The signed token, the POST-only rule, the SameSite cookie and the rate limits stand in for it. The endpoint sends `Cache-Control: no-store`.

## Good to know

- The summary on a cached page is as old as the cache. The widget updates itself after a vote.
- Votes are tied to the entry and site. Deleting an entry deletes its votes.
- Uninstalling removes both tables and every vote.

## Support

Open an issue in the plugin's public GitHub repository.
