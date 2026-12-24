<?php

namespace urgesta\stars\controllers;

use Craft;
use craft\web\Controller;
use craft\elements\Entry;
use urgesta\stars\Plugin;
use urgesta\stars\services\Aggregate;
use urgesta\stars\services\Votes;
use yii\web\Response;

/** Control panel actions: reset one entry's ratings. */
class RatingsController extends Controller
{
    protected array|int|bool $allowAnonymous = false;

    public function actionIndex(): Response
    {
        $this->requirePermission('accessPlugin-urgesta-stars');
        $mode = Plugin::getInstance()->getSettings()->mode;
        $rows = [];
        foreach (Votes::topRows() as $r) {
            $r['entry'] = Entry::find()->id($r['elementId'])->siteId($r['siteId'])->status(null)->one();
            // Only entries this user may open in Craft's own control panel. A rating of one they may not view stays off the list.
            // A deleted entry has no title to leak, so its row stays for cleaning up.
            if ($r['entry'] && !Craft::$app->getElements()->canView($r['entry'])) {
                continue;
            }
            $r['average'] = Aggregate::average($r['count'], $r['sum'], $mode);
            $rows[] = $r;
        }
        return $this->renderTemplate('urgesta-stars/ratings.twig', [
            'rows' => $rows,
            'mode' => $mode,
            'canManage' => Craft::$app->getUser()->checkPermission('urgesta-stars:manageRatings'),
        ]);
    }

    public function actionReset(): Response
    {
        $this->requirePostRequest();
        $this->requirePermission('urgesta-stars:manageRatings');
        $elementId = (int)$this->request->getRequiredBodyParam('elementId');
        $siteId = (int)$this->request->getRequiredBodyParam('siteId');
        // Clearing ratings changes the entry's content as far as visitors see it: it needs the right to save that entry.
        // trashed(null): an entry in the trash is still checked, so its votes cannot be cleared by someone who may not save it.
        $entry = Entry::find()->id($elementId)->siteId($siteId)->status(null)->trashed(null)->one();
        if ($entry && !Craft::$app->getElements()->canSave($entry)) {
            throw new \yii\web\ForbiddenHttpException('You are not allowed to change this entry.');
        }
        $n = Votes::reset($elementId, $siteId);
        $this->setSuccessFlash($n . ($n === 1 ? ' vote was' : ' votes were') . ' removed.');
        return $this->redirectToPostedUrl();
    }
}
