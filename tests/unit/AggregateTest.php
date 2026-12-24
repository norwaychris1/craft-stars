<?php

namespace urgesta\stars\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\stars\services\Aggregate;

class AggregateTest extends TestCase
{
    public function testStarsAcceptOneToFiveOnly(): void
    {
        foreach ([1, 2, 3, 4, 5, '3'] as $v) {
            $this->assertTrue(Aggregate::validValue($v, 'stars'), (string)$v);
        }
        foreach ([0, 6, -1, '', 'x', null, 3.5, '10', [], true] as $v) {
            $this->assertFalse(Aggregate::validValue($v, 'stars'), var_export($v, true));
        }
    }

    public function testThumbsAcceptZeroOrOneOnly(): void
    {
        foreach ([0, 1, '0', '1'] as $v) {
            $this->assertTrue(Aggregate::validValue($v, 'thumbs'));
        }
        foreach ([2, 5, -1, 'up', null] as $v) {
            $this->assertFalse(Aggregate::validValue($v, 'thumbs'));
        }
    }

    public function testAverageAndNoVotes(): void
    {
        $this->assertNull(Aggregate::average(0, 0, 'stars'));
        $this->assertSame(4.3, Aggregate::average(3, 13, 'stars'));
        $this->assertSame(5.0, Aggregate::average(2, 10, 'stars'));
        $this->assertSame(67, Aggregate::average(3, 2, 'thumbs'));
    }

    public function testSchemaIsOffUnlessTurnedOnAndBackedByEnoughVotes(): void
    {
        $this->assertNull(Aggregate::schemaJson('Post', 10, 40, 'stars', false), 'off by default');
        $this->assertNull(Aggregate::schemaJson('Post', 0, 0, 'stars', true), 'no votes');
        $this->assertNull(Aggregate::schemaJson('Post', 2, 8, 'stars', true, 3), 'below the minimum');
        $this->assertNull(Aggregate::schemaJson('Post', 10, 8, 'thumbs', true), 'thumbs has no star rating');
        $json = Aggregate::schemaJson('Post', 4, 18, 'stars', true, 3);
        $d = json_decode($json, true);
        $this->assertSame('AggregateRating', $d['aggregateRating']['@type']);
        $this->assertSame('4.5', $d['aggregateRating']['ratingValue']);
        $this->assertSame(4, $d['aggregateRating']['ratingCount']);
        $this->assertSame(5, $d['aggregateRating']['bestRating']);
    }

    public function testSchemaTitleCannotCloseTheScriptTag(): void
    {
        $json = Aggregate::schemaJson('</script><b>x', 3, 12, 'stars', true, 1);
        $this->assertStringNotContainsString('</script>', $json);
        $this->assertSame('</script><b>x', json_decode($json, true)['name']);
    }
}
