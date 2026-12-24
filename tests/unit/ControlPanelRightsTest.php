<?php

namespace urgesta\stars\tests\unit;

use PHPUnit\Framework\TestCase;

/**
 * The ratings page and the reset action need a running Craft, so these check the source:
 * they must follow Craft's own entry rights (view to list, save to reset).
 */
class ControlPanelRightsTest extends TestCase
{
    private function src(): string
    {
        return (string)file_get_contents(__DIR__ . '/../../src/controllers/RatingsController.php');
    }

    public function testListSkipsEntriesTheUserMayNotView(): void
    {
        $this->assertMatchesRegularExpression('/if \(\$r\[\'entry\'\] && !Craft::\$app->getElements\(\)->canView\(\$r\[\'entry\'\]\)\) \{\s*continue;/', $this->src());
    }

    public function testResetNeedsTheRightToSaveTheEntryBeforeAnyVoteIsRemoved(): void
    {
        $src = $this->src();
        $can = strpos($src, 'canSave($entry)');
        $reset = strpos($src, 'Votes::reset(');
        $this->assertNotFalse($can);
        $this->assertNotFalse($reset);
        $this->assertLessThan($reset, $can);
        $this->assertStringContainsString('ForbiddenHttpException', $src);
    }

    public function testResetAlsoChecksAnEntryInTheTrash(): void
    {
        // Without trashed(null) a trashed entry is not found, the check is skipped and its votes can be cleared.
        $this->assertMatchesRegularExpression('/\$entry = Entry::find\(\)->id\(\$elementId\)->siteId\(\$siteId\)->status\(null\)->trashed\(null\)->one\(\);/', $this->src());
    }
}
