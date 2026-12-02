<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

use humhub\modules\authEntra\authclient\EntraAuth;
use humhub\modules\authEntra\models\ConfigureForm;
use humhub\widgets\bootstrap\Button;
use humhub\widgets\bootstrap\Link;
use humhub\widgets\form\ActiveForm;

/* @var $model ConfigureForm */
?>
<div class="container-fluid">
    <div class="panel panel-default">
        <div class="panel-heading">
            <?= Yii::t('AuthEntraModule.base', '<strong>Microsoft Entra ID</strong> Sign-In configuration') ?>
        </div>

        <div class="panel-body">
            <p>
                <?= Link::primary(Yii::t('AuthEntraModule.base', 'Microsoft Documentation'))
                    ->link('https://learn.microsoft.com/entra/identity-platform/quickstart-register-app')
                    ->blank()->loader(false)
                    ->right()->sm() ?>
                <?= Yii::t('AuthEntraModule.base', 'Register an application in Microsoft Entra ID and enter its <strong>tenant ID</strong>, <strong>client ID</strong> and a <strong>client secret</strong> here.') ?>
            </p>
            <br>

            <?php $form = ActiveForm::begin(['id' => 'configure-form', 'enableClientValidation' => false, 'enableClientScript' => false]); ?>

            <?= $form->field($model, 'enabled')->checkbox() ?>

            <br>
            <?= $form->field($model, 'tenantId') ?>
            <?= $form->field($model, 'clientId') ?>
            <?= $form->field($model, 'clientSecret')->passwordInput([
                'autocomplete' => 'new-password',
                'placeholder' => $model->hasClientSecret() ? '••••••••' : '',
            ]) ?>
            <?= $form->field($model, 'title')->textInput(['placeholder' => EntraAuth::DEFAULT_TITLE]) ?>

            <br>
            <?= $form->field($model, 'forceEntraAuth')->checkbox() ?>
            <?= $form->field($model, 'allowRegistration')->checkbox() ?>
            <?= $form->field($model, 'singleLogout')->checkbox() ?>

            <br>
            <?= $form->field($model, 'redirectUri')->textInput(['readonly' => true]) ?>
            <br>

            <?= Button::save()->submit() ?>

            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>
