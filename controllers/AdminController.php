<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\controllers;

use humhub\modules\admin\components\Controller;
use humhub\modules\authEntra\models\ConfigureForm;
use Yii;

/**
 * Module settings
 *
 * @since 1.0.0
 */
class AdminController extends Controller
{
    public function actionIndex()
    {
        $model = ConfigureForm::getInstance();

        if ($model->load(Yii::$app->request->post()) && $model->validate() && $model->saveSettings()) {
            $this->view->saved();
        }

        return $this->render('index', ['model' => $model]);
    }
}
