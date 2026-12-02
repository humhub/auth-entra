<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\tests\codeception\unit;

use humhub\modules\authEntra\authclient\EntraAuth;
use tests\codeception\_support\HumHubDbTestCase;
use yii\web\Request;
use yii\web\UrlManager;

/**
 * The redirect URI is entered in Entra, so its pretty form must stay stable.
 */
class UrlRuleTest extends HumHubDbTestCase
{
    public function testRedirectUriUsesPrettyUrl(): void
    {
        $this->assertSame(
            'https://humhub.example.com/user/auth/entra',
            $this->urlManager()->createAbsoluteUrl(['/user/auth/external', 'authclient' => EntraAuth::ID]),
        );
    }

    public function testPrettyUrlIsParsedToExternalAuthAction(): void
    {
        $request = new Request(['pathInfo' => 'user/auth/entra']);

        $this->assertSame(
            ['user/auth/external', ['authclient' => EntraAuth::ID]],
            $this->urlManager()->parseRequest($request),
        );
    }

    public function testOtherAuthClientsAreNotAffected(): void
    {
        $this->assertSame(
            '/user/auth/external?authclient=microsoft',
            $this->urlManager()->createUrl(['/user/auth/external', 'authclient' => 'microsoft']),
        );
    }

    private function urlManager(): UrlManager
    {
        $config = require dirname(__DIR__, 3) . '/config.php';

        return new UrlManager([
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'baseUrl' => '',
            'hostInfo' => 'https://humhub.example.com',
            'rules' => $config['urlManagerRules'],
        ]);
    }
}
