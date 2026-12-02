<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

use humhub\modules\authEntra\Events;
use humhub\modules\authEntra\Module;
use humhub\modules\user\authclient\Collection;
use humhub\modules\user\controllers\AuthController;
use humhub\modules\user\controllers\RegistrationController;
use yii\web\UrlRule;

return [
    'id' => 'auth-entra',
    'class' => Module::class,
    'namespace' => 'humhub\modules\authEntra',
    'events' => [
        [Collection::class, Collection::EVENT_AFTER_CLIENTS_SET, [Events::class, 'onAuthClientCollectionInit']],
        [AuthController::class, AuthController::EVENT_BEFORE_ACTION, [Events::class, 'onAuthControllerBeforeAction']],
        [RegistrationController::class, RegistrationController::EVENT_BEFORE_ACTION, [Events::class, 'onRegistrationControllerBeforeAction']],
    ],
    'urlManagerRules' => [
        [
            'class' => UrlRule::class,
            'pattern' => 'user/auth/entra',
            'route' => 'user/auth/external',
            'defaults' => [
                'authclient' => 'entra',
            ],
        ],
    ],
];
