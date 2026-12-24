<?php

namespace urgesta\stars\variables;

use Craft;
use craft\base\ElementInterface;
use craft\helpers\Html;
use craft\helpers\UrlHelper;
use craft\web\View;
use urgesta\stars\Plugin;
use urgesta\stars\services\Aggregate;
use urgesta\stars\services\Signer;
use urgesta\stars\services\Votes;
use Twig\Markup;

/** craft.stars in Twig. */
class StarsVariable
{
    public function count(ElementInterface $element): int
    {
        return Votes::summary((int)$element->id, (int)$element->siteId)['count'];
    }

    /** Average out of 5 for stars, percent liked for thumbs, null with no votes. */
    public function average(ElementInterface $element): float|int|null
    {
        $s = Votes::summary((int)$element->id, (int)$element->siteId);
        return Aggregate::average($s['count'], $s['sum'], Plugin::getInstance()->getSettings()->mode);
    }

    /** The voting widget and the current average, as HTML. */
    public function widget(ElementInterface $element): Markup
    {
        $settings = Plugin::getInstance()->getSettings();
        $s = Votes::summary((int)$element->id, (int)$element->siteId);
        $html = Craft::$app->getView()->renderTemplate('urgesta-stars/widget.twig', [
            'id' => 'stars-' . $element->id . '-' . $element->siteId,
            'elementId' => (int)$element->id,
            'siteId' => (int)$element->siteId,
            'token' => Signer::token((int)$element->id, (int)$element->siteId, Craft::$app->getConfig()->getGeneral()->securityKey),
            'url' => UrlHelper::actionUrl('urgesta-stars/vote/cast'),
            'mode' => $settings->mode,
            'count' => $s['count'],
            'average' => Aggregate::average($s['count'], $s['sum'], $settings->mode),
        ], View::TEMPLATE_MODE_CP);
        return new Markup($html, 'UTF-8');
    }

    /** schema.org AggregateRating script tag. Empty unless the owner turned it on and there are enough real votes. */
    public function schema(ElementInterface $element): Markup
    {
        $settings = Plugin::getInstance()->getSettings();
        $s = Votes::summary((int)$element->id, (int)$element->siteId);
        $json = Aggregate::schemaJson((string)$element->title, $s['count'], $s['sum'], $settings->mode, $settings->enableSchema, $settings->minVotesForSchema);
        return new Markup($json === null ? '' : '<script type="application/ld+json">' . $json . '</script>', 'UTF-8');
    }
}
