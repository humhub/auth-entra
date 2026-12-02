<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\tests\codeception\unit;

use humhub\modules\authEntra\models\ConfigureForm;
use tests\codeception\_support\HumHubDbTestCase;
use Yii;

class AdminViewTest extends HumHubDbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Yii::$app->getModule('auth-entra')->settings->deleteAll();
    }

    public function testSettingsPageRendersAllFields(): void
    {
        $html = $this->render(ConfigureForm::getInstance());

        foreach (['enabled', 'tenantId', 'clientId', 'clientSecret', 'title', 'forceEntraAuth', 'allowRegistration', 'singleLogout', 'redirectUri'] as $field) {
            $this->assertStringContainsString('ConfigureForm[' . $field . ']', $html, $field);
        }
        $this->assertStringContainsString('type="password"', $html);
    }

    public function testStoredSecretIsNotRendered(): void
    {
        $form = new ConfigureForm();
        $form->loadSettings();
        $form->clientSecret = 'very-secret-value';
        $form->saveSettings();

        $html = $this->render(ConfigureForm::getInstance());

        $this->assertStringNotContainsString('very-secret-value', $html);
        $this->assertStringContainsString('A client secret is saved', $html);
    }

    private function render(ConfigureForm $model): string
    {
        // ActiveForm posts to the current URL
        Yii::$app->request->setUrl('/auth-entra/admin');

        return Yii::$app->view->render('@auth-entra/views/admin/index', ['model' => $model]);
    }
}
