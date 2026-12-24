<?php

namespace urgesta\stars\tests\unit;

use PHPUnit\Framework\TestCase;
use urgesta\stars\services\RateLimit;
use urgesta\stars\services\Signer;

class SignerTest extends TestCase
{
    public function testTokenFitsOnlyItsOwnEntryAndSite(): void
    {
        $t = Signer::token(12, 1, 'secret');
        $this->assertTrue(Signer::verify($t, 12, 1, 'secret'));
        $this->assertFalse(Signer::verify($t, 13, 1, 'secret'));
        $this->assertFalse(Signer::verify($t, 12, 2, 'secret'));
        $this->assertFalse(Signer::verify($t, 12, 1, 'other'));
        $this->assertFalse(Signer::verify('', 12, 1, 'secret'));
        $this->assertFalse(Signer::verify(substr($t, 0, -1) . ($t[-1] === 'a' ? 'b' : 'a'), 12, 1, 'secret'));
    }

    public function testVoterKeyIsAHashAndHoldsNoRawId(): void
    {
        $cookie = Signer::newCookieId();
        $this->assertTrue(Signer::validCookieId($cookie));
        $k = Signer::voterKey(null, $cookie, 'secret');
        $this->assertSame(64, strlen($k));
        $this->assertStringNotContainsString($cookie, $k);
        $this->assertSame($k, Signer::voterKey(null, $cookie, 'secret'));
        $this->assertNotSame($k, Signer::voterKey(null, Signer::newCookieId(), 'secret'));
    }

    public function testSignedInUserCountsOnceWhateverTheCookie(): void
    {
        $a = Signer::voterKey(7, Signer::newCookieId(), 'secret');
        $b = Signer::voterKey(7, Signer::newCookieId(), 'secret');
        $c = Signer::voterKey(7, null, 'secret');
        $this->assertSame($a, $b);
        $this->assertSame($a, $c);
        $this->assertNotSame($a, Signer::voterKey(8, null, 'secret'));
    }

    public function testBadCookieIdGivesNoVoter(): void
    {
        foreach (['', 'abc', str_repeat('g', 32), str_repeat('a', 33), "../etc"] as $bad) {
            $this->assertNull(Signer::voterKey(null, $bad, 'secret'), $bad);
        }
        $this->assertNull(Signer::voterKey(null, null, 'secret'));
    }

    public function testRateLimitStopsAtTheLimitAndResetsNextMinute(): void
    {
        $store = [];
        $get = function ($k) use (&$store) { return $store[$k] ?? null; };
        $set = function ($k, $v, $s) use (&$store) { $store[$k] = $v; };
        $r = new RateLimit($get, $set, 600);
        $this->assertTrue($r->hit('a', 2));
        $this->assertTrue($r->hit('a', 2));
        $this->assertFalse($r->hit('a', 2));
        $this->assertTrue($r->hit('b', 2), 'another bucket has its own count');
        $later = new RateLimit($get, $set, 660);
        $this->assertTrue($later->hit('a', 2), 'a new minute starts at zero');
    }
}
