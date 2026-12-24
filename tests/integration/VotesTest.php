<?php

namespace urgesta\stars\tests\integration;

use Craft;
use craft\elements\Entry;
use craft\db\Query;
use craft\models\EntryType;
use craft\models\FieldLayout;
use craft\models\Section;
use craft\models\Section_SiteSettings;
use PHPUnit\Framework\TestCase;
use urgesta\stars\services\Signer;
use urgesta\stars\services\Votes;
use urgesta\stars\variables\StarsVariable;

/**
 * Needs a Craft install with the plugin installed: set STARS_CRAFT_BASE to the project folder.
 * Skipped otherwise. Makes its own section and removes it.
 */
class VotesTest extends TestCase
{
    private static ?Section $section = null;
    private static ?EntryType $type = null;
    private static ?Entry $entry = null;

    public static function setUpBeforeClass(): void
    {
        if (!getenv('STARS_CRAFT_BASE') || !(Craft::$app ?? null)) {
            return;
        }
        $type = new EntryType(['name' => 'Stars Test Type', 'handle' => 'starsTestType']);
        $layout = new FieldLayout(['type' => Entry::class]);
        $type->setFieldLayout($layout);
        Craft::$app->getEntries()->saveEntryType($type);
        $site = Craft::$app->getSites()->getPrimarySite();
        $section = new Section([
            'name' => 'Stars Test', 'handle' => 'starsTest', 'type' => Section::TYPE_CHANNEL, 'entryTypes' => [$type],
            'siteSettings' => [$site->id => new Section_SiteSettings(['siteId' => $site->id, 'enabledByDefault' => true, 'hasUrls' => false])],
        ]);
        Craft::$app->getEntries()->saveSection($section);
        self::$section = $section;
        self::$type = $type;
    }

    protected function setUp(): void
    {
        if (!self::$section) {
            $this->markTestSkipped('Set STARS_CRAFT_BASE to run the tests that need a Craft install.');
        }
        $e = new Entry(['sectionId' => self::$section->id, 'typeId' => self::$type->id, 'title' => 'Rated post']);
        Craft::$app->getElements()->saveElement($e);
        self::$entry = $e;
    }

    protected function tearDown(): void
    {
        foreach (Entry::find()->section('starsTest')->status(null)->all() as $left) {
            Craft::$app->getElements()->deleteElement($left, true);
        }
        if (self::$entry) {
            Craft::$app->getElements()->deleteElement(self::$entry, true);
            self::$entry = null;
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$section) {
            Craft::$app->getEntries()->deleteSection(self::$section);
            Craft::$app->getEntries()->deleteEntryType(self::$type);
        }
    }

    private function voter(): string
    {
        return Signer::voterKey(null, Signer::newCookieId(), 'k');
    }

    public function testSummaryStartsEmptyThenFollowsTheVotes(): void
    {
        $id = self::$entry->id;
        $site = self::$entry->siteId;
        $this->assertSame(['count' => 0, 'sum' => 0], Votes::summary($id, $site));
        $this->assertSame(['count' => 1, 'sum' => 5], Votes::cast($id, $site, $this->voter(), 5));
        $this->assertSame(['count' => 2, 'sum' => 8], Votes::cast($id, $site, $this->voter(), 3));
        $this->assertSame(['count' => 2, 'sum' => 8], Votes::summary($id, $site));
        $v = new StarsVariable();
        $this->assertSame(2, $v->count(self::$entry));
        $this->assertSame(4.0, $v->average(self::$entry));
    }

    public function testOneVoterCountsOnceAndAVoteCanBeChanged(): void
    {
        $id = self::$entry->id;
        $site = self::$entry->siteId;
        $me = $this->voter();
        Votes::cast($id, $site, $me, 5);
        $r = Votes::cast($id, $site, $me, 2);
        $this->assertSame(['count' => 1, 'sum' => 2], $r, 'second vote replaces the first');
        $this->assertSame(1, (int)(new Query())->from(Votes::VOTES)->where(['elementId' => $id])->count());
    }

    public function testSignedInUserKeyCountsOnceAcrossBrowsers(): void
    {
        $id = self::$entry->id;
        $site = self::$entry->siteId;
        Votes::cast($id, $site, Signer::voterKey(3, Signer::newCookieId(), 'k'), 4);
        $r = Votes::cast($id, $site, Signer::voterKey(3, Signer::newCookieId(), 'k'), 1);
        $this->assertSame(['count' => 1, 'sum' => 1], $r);
    }

    public function testNothingPersonalIsStored(): void
    {
        $cookie = Signer::newCookieId();
        Votes::cast(self::$entry->id, self::$entry->siteId, Signer::voterKey(null, $cookie, 'k'), 4);
        $cols = array_keys(Craft::$app->getDb()->getSchema()->getTableSchema(Votes::VOTES, true)->columns);
        sort($cols);
        $this->assertSame(['dateCreated', 'dateUpdated', 'elementId', 'id', 'siteId', 'uid', 'value', 'voterKey'], $cols);
        $row = (new Query())->from(Votes::VOTES)->where(['elementId' => self::$entry->id])->one();
        $this->assertStringNotContainsString($cookie, json_encode($row));
    }

    public function testDeletingTheEntryRemovesItsVotesAndSummary(): void
    {
        $id = self::$entry->id;
        Votes::cast($id, self::$entry->siteId, $this->voter(), 5);
        Craft::$app->getElements()->deleteElement(self::$entry, true);
        self::$entry = null;
        $this->assertSame(0, (int)(new Query())->from(Votes::VOTES)->where(['elementId' => $id])->count());
        $this->assertSame(0, (int)(new Query())->from(Votes::SUMMARY)->where(['elementId' => $id])->count());
    }

    public function testSchemaTagIsEmptyByDefault(): void
    {
        Votes::cast(self::$entry->id, self::$entry->siteId, $this->voter(), 5);
        $this->assertSame('', (string)(new StarsVariable())->schema(self::$entry));
    }

    public function testWidgetRendersWithASignedTokenForThisEntry(): void
    {
        $html = (string)(new StarsVariable())->widget(self::$entry);
        $token = Signer::token(self::$entry->id, self::$entry->siteId, Craft::$app->getConfig()->getGeneral()->securityKey);
        $this->assertStringContainsString($token, $html);
        $this->assertStringContainsString('No votes yet', $html);
        $this->assertStringContainsString('urgesta-stars/vote/cast', str_replace('\/', '/', $html));
    }

    public function testResetRemovesOneEntrysVotesOnly(): void
    {
        $other = new Entry(['sectionId' => self::$section->id, 'typeId' => self::$type->id, 'title' => 'Other post']);
        Craft::$app->getElements()->saveElement($other);
        $site = self::$entry->siteId;
        Votes::cast(self::$entry->id, $site, $this->voter(), 5);
        Votes::cast(self::$entry->id, $site, $this->voter(), 4);
        Votes::cast($other->id, $site, $this->voter(), 2);
        $this->assertSame(2, Votes::reset(self::$entry->id, $site));
        $this->assertSame(['count' => 0, 'sum' => 0], Votes::summary(self::$entry->id, $site));
        $this->assertSame(['count' => 1, 'sum' => 2], Votes::summary($other->id, $site));
        Craft::$app->getElements()->deleteElement($other, true);
    }

    public function testEntriesSortByAverageAndByVotes(): void
    {
        $site = self::$entry->siteId;
        $mk = function (string $title) {
            $e = new Entry(['sectionId' => self::$section->id, 'typeId' => self::$type->id, 'title' => $title]);
            Craft::$app->getElements()->saveElement($e);
            return $e;
        };
        $great = $mk('Great'); $many = $mk('Many'); $none = self::$entry;
        Votes::cast($great->id, $site, $this->voter(), 5);
        foreach ([3, 3, 3] as $v) {
            Votes::cast($many->id, $site, $this->voter(), $v);
        }
        $titles = fn($order) => Entry::find()->section('starsTest')->orderBy($order)->collect()->pluck('id')->all();
        $this->assertSame([$great->id, $many->id, $none->id], $titles('urgesta_stars_avg DESC'));
        $this->assertSame([$none->id, $many->id, $great->id], $titles('urgesta_stars_avg ASC'));
        $this->assertSame([$many->id, $great->id, $none->id], $titles('urgesta_stars_count DESC'));
        $this->assertCount(3, Entry::find()->section('starsTest')->orderBy('title ASC')->all(), 'normal sorting still works');
        Craft::$app->getElements()->deleteElement($great, true);
        Craft::$app->getElements()->deleteElement($many, true);
    }

    public function testGraphQlShowsAverageAndCount(): void
    {
        $site = self::$entry->siteId;
        Votes::cast(self::$entry->id, $site, $this->voter(), 4);
        Votes::cast(self::$entry->id, $site, $this->voter(), 5);
        $gql = Craft::$app->getGql();
        $schema = new \craft\models\GqlSchema(['id' => 99999, 'name' => 'stars test', 'scope' => ['sections.' . self::$section->uid . ':read']]);
        $r = $gql->executeQuery($schema, '{ entries(section: "starsTest", id: ' . self::$entry->id . ') { starsAverage starsCount } }', null, null, true);
        $this->assertArrayNotHasKey('errors', $r, json_encode($r['errors'] ?? []));
        $this->assertSame([['starsAverage' => 4.5, 'starsCount' => 2]], $r['data']['entries']);
    }

    public function testCpExtrasAreRegistered(): void
    {
        $this->assertContains('urgesta-stars', array_keys(Entry::tableAttributes()) ?: []);
        $labels = array_map(fn($o) => is_array($o) ? ($o['label'] ?? '') : $o, Entry::sortOptions());
        $this->assertContains('Rating', $labels);
        $this->assertContains('Votes', $labels);
    }
}
