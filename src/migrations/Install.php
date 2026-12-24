<?php

namespace urgesta\stars\migrations;

use craft\db\Migration;
use craft\db\Table;

class Install extends Migration
{
    public function safeUp(): bool
    {
        // One row per voter per entry. voterKey is a hash: no cookie id, user id, IP address or user agent is kept.
        $this->createTable('{{%urgesta_stars_votes}}', [
            'id' => $this->primaryKey(),
            'elementId' => $this->integer()->notNull(),
            'siteId' => $this->integer()->notNull(),
            'voterKey' => $this->string(64)->notNull(),
            'value' => $this->smallInteger()->notNull(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);
        $this->createIndex(null, '{{%urgesta_stars_votes}}', ['elementId', 'siteId', 'voterKey'], true);
        $this->addForeignKey(null, '{{%urgesta_stars_votes}}', 'elementId', Table::ELEMENTS, 'id', 'CASCADE', null);

        // The count and sum per entry, so a page does not add up votes on every load.
        $this->createTable('{{%urgesta_stars_summary}}', [
            'elementId' => $this->integer()->notNull(),
            'siteId' => $this->integer()->notNull(),
            'voteCount' => $this->integer()->notNull()->defaultValue(0),
            'voteSum' => $this->integer()->notNull()->defaultValue(0),
            'dateUpdated' => $this->dateTime()->notNull(),
            'PRIMARY KEY([[elementId]], [[siteId]])',
        ]);
        $this->addForeignKey(null, '{{%urgesta_stars_summary}}', 'elementId', Table::ELEMENTS, 'id', 'CASCADE', null);
        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists('{{%urgesta_stars_summary}}');
        $this->dropTableIfExists('{{%urgesta_stars_votes}}');
        return true;
    }
}
