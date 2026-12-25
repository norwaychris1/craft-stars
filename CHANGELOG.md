# Release Notes for Entry Stars, for Craft

## 1.0.1 - 2026-12-25

### Changed
- Store keywords: star rating, ratings, thumbs up and entry rating added. No change to how the plugin works.

## 1.0.0 - 2026-12-25

### Added
- Initial release.
- The Ratings page lists only entries the user may view, and Reset needs the right to save the entry (also when the entry is in the trash), as Craft's own control panel does.
- Ratings for any entry: five stars, or thumbs up and down, chosen in the plugin settings.
- One vote per voter per entry. A visitor is a random first-party cookie id, hashed before saving. A signed-in user counts once, whatever browser they use. Voting again changes the earlier vote.
- No IP address, user agent or account detail is stored. The votes table holds the entry, the site, a hash, the value and two dates.
- The count and total per entry are kept in a summary table, so a page does not add up votes on each load.
- Twig: `craft.stars.widget(entry)`, `craft.stars.average(entry)`, `craft.stars.count(entry)` and `craft.stars.schema(entry)`.
- schema.org AggregateRating markup is off until you turn it on, is built from real votes only, needs a minimum number of votes, and is never printed for thumbs.
- A vote endpoint that works behind a static page cache: each widget carries a signed token for its own entry. Rate limits per voter and per entry, kept in Craft's cache, with no IP address.
- Votes and the summary are removed when the entry is deleted.
- Control panel: a Ratings screen listing entries with votes (average and count), with a Reset button per entry. Resetting needs the "Reset ratings" permission.
- Entry index: a Rating column, and Rating and Votes sort options.
- Sorting in templates: `orderBy('urgesta_stars_avg DESC')` and `orderBy('urgesta_stars_count DESC')`. Entries with no votes count as zero.
- GraphQL: `starsAverage` and `starsCount` on every entry type.
