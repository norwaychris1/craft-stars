<?php

namespace urgesta\stars;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\web\twig\variables\CraftVariable;
use urgesta\stars\models\Settings;
use urgesta\stars\variables\StarsVariable;
use craft\elements\Entry;
use craft\elements\db\ElementQuery;
use craft\events\DefineGqlTypeFieldsEvent;
use craft\events\RegisterElementSortOptionsEvent;
use craft\events\RegisterElementTableAttributesEvent;
use craft\events\DefineAttributeHtmlEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\gql\TypeManager;
use craft\services\UserPermissions;
use craft\web\UrlManager;
use GraphQL\Type\Definition\Type;
use urgesta\stars\services\Aggregate;
use urgesta\stars\services\Ranking;
use urgesta\stars\services\Votes;
use yii\base\Event;

/**
 * Stars: star or thumbs ratings for Craft entries, one vote per browser, no IP address stored.
 */
class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';
    public bool $hasCpSettings = true;
    public bool $hasCpSection = true;

    public function init(): void
    {
        parent::init();
        Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, static function ($e) {
            $e->sender->set('stars', StarsVariable::class);
        });

        // Sorting by rating, in element queries and in the entry index.
        Event::on(ElementQuery::class, ElementQuery::EVENT_BEFORE_PREPARE, [Ranking::class, 'onBeforePrepare']);

        // Entry index: a Rating column, and two sort options.
        Event::on(Entry::class, Entry::EVENT_REGISTER_TABLE_ATTRIBUTES, static function (RegisterElementTableAttributesEvent $e) {
            $e->tableAttributes['urgesta-stars'] = ['label' => Craft::t('urgesta-stars', 'Rating')];
        });
        Event::on(Entry::class, Entry::EVENT_DEFINE_ATTRIBUTE_HTML, static function (DefineAttributeHtmlEvent $e) {
            if ($e->attribute !== 'urgesta-stars') {
                return;
            }
            /** @var Entry $entry */
            $entry = $e->sender;
            $s = Votes::summary((int)$entry->id, (int)$entry->siteId);
            $avg = Aggregate::average($s['count'], $s['sum'], Plugin::getInstance()->getSettings()->mode);
            $thumbs = Plugin::getInstance()->getSettings()->mode === 'thumbs';
            $e->html = $avg === null ? '' : \craft\helpers\Html::encode($avg . ($thumbs ? '%' : '') . ' (' . $s['count'] . ')');
        });
        Event::on(Entry::class, Entry::EVENT_REGISTER_SORT_OPTIONS, static function (RegisterElementSortOptionsEvent $e) {
            $e->sortOptions[] = ['label' => Craft::t('urgesta-stars', 'Rating'), 'orderBy' => Ranking::AVG, 'attribute' => 'urgesta-stars'];
            $e->sortOptions[] = ['label' => Craft::t('urgesta-stars', 'Votes'), 'orderBy' => Ranking::COUNT, 'attribute' => 'urgesta-stars-count'];
        });

        // GraphQL: starsAverage and starsCount on every entry type.
        Event::on(TypeManager::class, TypeManager::EVENT_DEFINE_GQL_TYPE_FIELDS, static function (DefineGqlTypeFieldsEvent $e) {
            if ($e->typeName !== 'EntryInterface') {
                return;
            }
            $e->fields['starsAverage'] = [
                'name' => 'starsAverage',
                'type' => Type::float(),
                'description' => 'The average rating (percent liked in thumbs mode). Null with no votes.',
                'resolve' => static function ($source) {
                    $s = Votes::summary((int)$source->id, (int)$source->siteId);
                    $a = Aggregate::average($s['count'], $s['sum'], Plugin::getInstance()->getSettings()->mode);
                    return $a === null ? null : (float)$a;
                },
            ];
            $e->fields['starsCount'] = [
                'name' => 'starsCount',
                'type' => Type::nonNull(Type::int()),
                'description' => 'How many people have voted on this entry.',
                'resolve' => static fn($source) => Votes::summary((int)$source->id, (int)$source->siteId)['count'],
            ];
        });

        // Control panel: Ratings screen and its permission.
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, static function (RegisterUrlRulesEvent $e) {
            $e->rules['urgesta-stars'] = 'urgesta-stars/ratings/index';
        });
        Event::on(UserPermissions::class, UserPermissions::EVENT_REGISTER_PERMISSIONS, static function (RegisterUserPermissionsEvent $e) {
            $e->permissions[] = [
                'heading' => 'Entry Stars',
                'permissions' => ['urgesta-stars:manageRatings' => ['label' => Craft::t('urgesta-stars', 'Reset ratings')]],
            ];
        });
    }

    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        $item['label'] = Craft::t('urgesta-stars', 'Ratings');
        return $item;
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('urgesta-stars/settings.twig', [
            'settings' => $this->getSettings(),
            'config' => Craft::$app->getConfig()->getConfigFromFile('urgesta-stars'),
        ]);
    }
}
