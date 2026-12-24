<?php

namespace urgesta\stars\controllers;

use Craft;
use craft\elements\Entry;
use craft\web\Controller;
use urgesta\stars\Plugin;
use urgesta\stars\services\Aggregate;
use urgesta\stars\services\RateLimit;
use urgesta\stars\services\Signer;
use urgesta\stars\services\Votes;
use yii\web\Cookie;
use yii\web\Response;

/**
 * POST /actions/urgesta-stars/vote/cast with elementId, siteId, token and value.
 * Craft's CSRF token is off here on purpose: pages behind a static cache hold an old one.
 * The signed per-entry token, the POST-only rule, the SameSite cookie and the rate limits stand in for it.
 */
class VoteController extends Controller
{
    public const COOKIE = 'urgesta_stars_id';

    protected array|int|bool $allowAnonymous = self::ALLOW_ANONYMOUS_LIVE;
    public $enableCsrfValidation = false;

    public function actionCast(): Response
    {
        $this->requirePostRequest();
        $req = $this->request;
        $settings = Plugin::getInstance()->getSettings();
        $key = Craft::$app->getConfig()->getGeneral()->securityKey;

        $elementId = (int)$req->getBodyParam('elementId');
        $siteId = (int)$req->getBodyParam('siteId');
        $token = (string)$req->getBodyParam('token');
        $value = $req->getBodyParam('value');

        if (!$elementId || !$siteId || !Signer::verify($token, $elementId, $siteId, $key)) {
            return $this->fail(403, 'This vote could not be checked. Reload the page and try again.');
        }
        if (!Aggregate::validValue($value, $settings->mode)) {
            return $this->fail(400, 'That is not a vote this page accepts.');
        }
        if (!Entry::find()->id($elementId)->siteId($siteId)->exists()) {
            return $this->fail(404, 'There is nothing to rate here.');
        }

        $cookieId = $req->getCookies()->getValue(self::COOKIE);
        $newCookie = null;
        $user = Craft::$app->getUser()->getIdentity();
        if (!$user && (!is_string($cookieId) || !Signer::validCookieId($cookieId))) {
            $cookieId = $newCookie = Signer::newCookieId();
        }
        $voter = Signer::voterKey($user?->id, is_string($cookieId) ? $cookieId : null, $key);
        if (!$voter) {
            return $this->fail(400, 'This vote could not be counted.');
        }

        $cache = Craft::$app->getCache();
        $limit = new RateLimit(
            static fn(string $k) => ($v = $cache->get($k)) === false ? null : (int)$v,
            static fn(string $k, int $v, int $s) => $cache->set($k, $v, $s)
        );
        if (!$limit->hit('v-' . substr($voter, 0, 16), $settings->votesPerVoterPerMinute)
            || !$limit->hit("e-$elementId-$siteId", $settings->votesPerEntryPerMinute)) {
            return $this->fail(429, 'Too many votes just now. Try again in a minute.');
        }

        $sum = Votes::cast($elementId, $siteId, $voter, (int)$value);

        if ($newCookie) {
            Craft::$app->getResponse()->getCookies()->add(new Cookie([
                'name' => self::COOKIE,
                'value' => $newCookie,
                'expire' => time() + 365 * 86400,
                'httpOnly' => true,
                'secure' => $req->getIsSecureConnection(),
                'sameSite' => Cookie::SAME_SITE_LAX,
                'path' => '/',
            ]));
        }
        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');
        return $this->asJson([
            'ok' => true,
            'count' => $sum['count'],
            'average' => Aggregate::average($sum['count'], $sum['sum'], $settings->mode),
            'mode' => $settings->mode,
        ]);
    }

    private function fail(int $status, string $message): Response
    {
        $this->response->setStatusCode($status);
        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');
        return $this->asJson(['ok' => false, 'error' => $message]);
    }
}
