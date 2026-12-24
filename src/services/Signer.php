<?php

namespace urgesta\stars\services;

/**
 * The page cannot hold a CSRF token that stays fresh behind a static page cache, so each widget carries
 * a signed token for its own entry. A vote needs the token for the entry it names, so a script cannot
 * vote on entries it has not seen the page of. Votes also come from a first-party cookie that is hashed before saving.
 */
class Signer
{
    public static function token(int $elementId, int $siteId, string $key): string
    {
        return hash_hmac('sha256', "stars|$elementId|$siteId", $key);
    }

    public static function verify(string $token, int $elementId, int $siteId, string $key): bool
    {
        return hash_equals(self::token($elementId, $siteId, $key), $token);
    }

    /** Hash of who voted. Raw cookie ids and user ids are never saved. */
    public static function voterKey(?int $userId, ?string $cookieId, string $key): ?string
    {
        if ($userId) {
            return hash_hmac('sha256', "user|$userId", $key);
        }
        if ($cookieId !== null && self::validCookieId($cookieId)) {
            return hash_hmac('sha256', "cookie|$cookieId", $key);
        }
        return null;
    }

    public static function validCookieId(string $id): bool
    {
        return (bool)preg_match('/^[a-f0-9]{32}$/', $id);
    }

    public static function newCookieId(): string
    {
        return bin2hex(random_bytes(16));
    }
}
