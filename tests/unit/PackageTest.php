<?php

namespace urgesta\stars\tests\unit;

use PHPUnit\Framework\TestCase;

/** Checks the files the Craft Plugin Store reads. */
class PackageTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public function testComposerJsonFitsThePluginStore(): void
    {
        $c = json_decode(file_get_contents($this->root() . '/composer.json'), true);
        $this->assertSame('craft-plugin', $c['type']);
        $this->assertSame('proprietary', $c['license'], 'The Craft License is "proprietary" in composer.json');
        $this->assertArrayNotHasKey('version', $c, 'The version comes from the git tag');
        $this->assertArrayHasKey('craftcms/cms', $c['require']);
        $this->assertSame('urgesta-stars', $c['extra']['handle']);
        $this->assertSame('Entry Stars', $c['extra']['name'], 'The plain name Stars is taken on the store');
        $this->assertArrayHasKey('changelogUrl', $c['extra']);
        $this->assertStringContainsString('urgesta/', $c['name']);
    }

    public function testLicenseIsTheCraftLicense(): void
    {
        $l = file_get_contents($this->root() . '/LICENSE.md');
        $this->assertStringStartsWith('# The Craft License', $l);
        $this->assertStringContainsString('Copyright © Urgesta AS', $l);
        $this->assertStringNotContainsString('YOUR_NAME_HERE', $l);
    }

    public function testChangelogHeadingsUseCraftsFormat(): void
    {
        preg_match_all('/^## (.+)$/m', file_get_contents($this->root() . '/CHANGELOG.md'), $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $h) {
            $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+(\.\d+)? - (\d{4}-\d{2}-\d{2}|Unreleased)$/', $h);
        }
    }

    public function testBuyerTextHasNoEmDashOrEmailAddress(): void
    {
        foreach (['README.md', 'CHANGELOG.md'] as $f) {
            $t = file_get_contents($this->root() . '/' . $f);
            $this->assertStringNotContainsString("\u{2014}", $t, $f);
            $this->assertDoesNotMatchRegularExpression('/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/i', $t, $f);
        }
    }

    public function testBuyerTextNamesNoSiteOrRival(): void
    {
        foreach (['README.md', 'STORE.md', 'CHANGELOG.md'] as $f) {
            $t = strtolower(file_get_contents($this->root() . '/' . $f));
            foreach (['selfpublishing', 'powerlists', 'urgesta.com', 'star ratings', 'sprout'] as $bad) {
                $this->assertStringNotContainsString($bad, $t, "$f mentions $bad");
            }
        }
    }

    public function testIconIsASquareSvg(): void
    {
        $svg = simplexml_load_file($this->root() . '/src/icon.svg');
        $this->assertNotFalse($svg);
        $box = array_map('floatval', preg_split('/\s+/', trim((string)$svg['viewBox'])));
        $this->assertSame($box[2], $box[3]);
    }
}
