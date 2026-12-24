<?php

namespace urgesta\stars\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\stars\services\Ranking;

class RankingTest extends TestCase
{
    public function testOnlyOurTwoNamesAreRewrittenAndOthersKeepTheirOrder(): void
    {
        $this->assertNull(Ranking::rewrite(['title' => SORT_ASC, 'postDate' => SORT_DESC]));
        $out = Ranking::rewrite(['postDate' => SORT_DESC, Ranking::AVG => SORT_DESC]);
        $this->assertCount(2, $out);
        $this->assertSame(SORT_DESC, $out['postDate']);
        $this->assertInstanceOf(\yii\db\Expression::class, $out[0]);
    }

    public function testDirectionIsKept(): void
    {
        $asc = Ranking::rewrite([Ranking::COUNT => SORT_ASC])[0]->expression;
        $desc = Ranking::rewrite([Ranking::COUNT => SORT_DESC])[0]->expression;
        $this->assertStringEndsWith(' ASC', $asc);
        $this->assertStringEndsWith(' DESC', $desc);
    }

    public function testNoVotesCountAsZeroNotNull(): void
    {
        foreach ([Ranking::AVG, Ranking::COUNT] as $k) {
            $this->assertStringStartsWith('COALESCE((SELECT', Ranking::sql($k));
            $this->assertStringEndsWith(', 0)', Ranking::sql($k));
        }
        $this->assertNull(Ranking::sql('title'));
    }
}
