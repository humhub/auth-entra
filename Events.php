<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra;

use humhub\modules\authEntra\authclient\EntraAuth;
use humhub\modules\authEntra\models\ConfigureForm;
use humhub\modules\space\models\Space;
use humhub\modules\user\authclient\Collection;
use humhub\modules\user\Module as UserModule;
use humhub\modules\user\services\LinkRegistrationService;
use Yii;
use yii\base\ActionEvent;
use yii\base\Event;

/**
 * @since 1.0.0
 */
class Events
{
    /**
     * Registers the auth client and, if enabled, allows registration through it.
     *
     * @param Event $event Collection::EVENT_AFTER_CLIENTS_SET
     */
    public static function onAuthClientCollectionInit($event): void
    {
        /** @var Collection $collection */
        $collection = $event->sender;
        $config = ConfigureForm::getInstance();

        if (!$config->isConfigured()) {
            return;
        }

        $clientConfig = [
            'class' => EntraAuth::class,
            'tenantId' => $config->tenantId,
            'clientId' => $config->clientId,
            'clientSecret' => $config->getStoredClientSecret(),
            'singleLogout' => (bool)$config->singleLogout,
        ];
        if (!empty($config->title)) {
            $clientConfig['title'] = $config->title;
        }
        $collection->setClient(EntraAuth::ID, $clientConfig);

        if ($config->allowRegistration) {
            /** @var UserModule $userModule */
            $userModule = Yii::$app->getModule('user');
            if (!in_array(EntraAuth::ID, $userModule->allowUserRegistrationFromAuthClientIds, true)) {
                $userModule->allowUserRegistrationFromAuthClientIds[] = EntraAuth::ID;
            }
        }
    }

    /**
     * "Always sign in with Microsoft Entra ID": the login page redirects to Entra.
     *
     * @param ActionEvent $event AuthController::EVENT_BEFORE_ACTION
     */
    public static function onAuthControllerBeforeAction($event): void
    {
        if ($event->action->id === 'login' && Yii::$app->user->isGuest && self::isForcedAuthRequest()) {
            self::redirectToEntra($event);
        }
    }

    /**
     * Invite links (by email token or shared link) are handled by the
     * RegistrationController and would otherwise show the local registration form.
     *
     * @param ActionEvent $event RegistrationController::EVENT_BEFORE_ACTION
     */
    public static function onRegistrationControllerBeforeAction($event): void
    {
        $token = (string)Yii::$app->request->get('token');
        if ($token === '' || !in_array($event->action->id, ['index', 'by-link'], true) || !self::isForcedAuthRequest()) {
            return;
        }

        if ($event->action->id === 'by-link') {
            $linkRegistration = new LinkRegistrationService($token, Space::findOne(['id' => (int)Yii::$app->request->get('spaceId')]));
            if (!$linkRegistration->isValid()) {
                // Core shows the error
                return;
            }
            // Keeps the (space) invitation for the registration after the sign-in
            $linkRegistration->storeInSession();
        }

        self::redirectToEntra($event);
    }

    private static function isForcedAuthRequest(): bool
    {
        $request = Yii::$app->request;
        if (!$request->isGet || !empty($request->get(ConfigureForm::BYPASS_PARAM))) {
            return false;
        }

        $config = ConfigureForm::getInstance();

        return $config->forceEntraAuth && $config->isConfigured();
    }

    private static function redirectToEntra(ActionEvent $event): void
    {
        $event->isValid = false;
        Yii::$app->response->redirect(['/user/auth/external', 'authclient' => EntraAuth::ID]);
    }
}
