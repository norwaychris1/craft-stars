<?php

namespace urgesta\stars\services;

/**
 * A counter per bucket per minute, kept in whatever cache the caller gives (Craft's cache in the plugin).
 * Two buckets are used: one per voter, and one per entry, so a bot that drops its cookie each time still hits the entry limit.
 * No IP address is used.
 */
class RateLimit
{
    /** @param callable(string):?int $get  @param callable(string,int,int):void $set (key, value, seconds) */
    public function __construct(private $get, private $set, private int $now = 0)
    {
    }

    /** Counts one hit and says whether it is allowed. */
    public function hit(string $bucket, int $limit): bool
    {
        $now = $this->now ?: time();
        $key = 'urgesta-stars-' . $bucket . '-' . intdiv($now, 60);
        $n = (int)(($this->get)($key) ?? 0);
        if ($n >= $limit) {
            return false;
        }
        ($this->set)($key, $n + 1, 120);
        return true;
    }
}
