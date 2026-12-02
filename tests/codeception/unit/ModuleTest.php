<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\tests\codeception\unit;

use humhub\models\Setting;
use humhub\modules\authEntra\authclient\EntraAuth;
use humhub\modules\authEntra\Module;
use humhub\modules\user\models\Auth;
use tests\codeception\_support\HumHubDbTestCase;
use Yii;

class ModuleTest extends HumHubDbTestCase
{
    public function testModuleIsLoaded(): void
    {
        $this->assertInstanceOf(Module::class, Yii::$app->getModule('auth-entra'));
    }

    public function testDisableRemovesLinksAndSettings(): void
    {
        /** @var Module $module */
        $module = Yii::$app->getModule('auth-entra');
        $module->settings->set('tenantId', 'contoso.onmicrosoft.com');
        (new Auth(['user_id' => 2, 'source' => EntraAuth::ID, 'source_id' => 'oid-1']))->save();
        (new Auth(['user_id' => 2, 'source' => 'other', 'source_id' => 'other-1']))->save();

        try {
            $module->disable();

            $this->assertFalse(Auth::find()->where(['source' => EntraAuth::ID])->exists());
            $this->assertTrue(Auth::find()->where(['source' => 'other'])->exists());
            $this->assertNull(Setting::findOne(['module_id' => 'auth-entra', 'name' => 'tenantId']));
        } finally {
            Auth::deleteAll(['source' => [EntraAuth::ID, 'other']]);
            Yii::$app->moduleManager->getModule('auth-entra')->enable();
        }
    }
}
