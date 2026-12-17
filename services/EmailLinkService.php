<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\services;

use humhub\modules\user\models\Auth;
use humhub\modules\user\models\User;
use humhub\modules\user\services\AuthClientUserService;
use humhub\modules\user\services\UserSourceService;
use Yii;
use yii\authclient\ClientInterface;

/**
 * Links an existing HumHub account to an Entra account by email on the first
 * sign-in, like `saml-sso` does.
 *
 * This runs before core's own email auto-link, which is refused for users of
 * sources that disable it (e.g. SCIM). Only the user source's allowed auth
 * clients are respected. Once linked, the account is found by the Entra
 * object ID (`oid`) and later email changes don't matter.
 *
 * @since 1.0.0
 */
class EmailLinkService
{
    /**
     * @return User|null the linked user, or null if nothing was linked
     */
    public function link(ClientInterface $client): ?User
    {
        // A signed-in user connects the account to themselves (done by core)
        if (!Yii::$app->user->isGuest) {
            return null;
        }

        $attributes = $client->getUserAttributes();
        $sourceId = trim((string)($attributes['id'] ?? ''));
        $email = trim((string)($attributes['email'] ?? ''));

        if ($sourceId === '' || $email === '') {
            return null;
        }

        $clientId = $client->getId();
        if (Auth::find()->where(['source' => $clientId, 'source_id' => $sourceId])->exists()) {
            return null;
        }

        $user = User::findOne(['email' => $email]);
        // The database collation also finds an address that only looks alike, e.g. user@exämple.com for
        // user@example.com, which may belong to someone else: only the case of ASCII letters may differ
        if ($user === null || strtolower((string)$user->email) !== strtolower($email)) {
            return null;
        }

        if (!UserSourceService::getForUser($user)->isAuthClientAllowed($clientId)) {
            Yii::info(sprintf('Not linking %s account %s to user %d: the user source does not allow this auth client.', $clientId, $sourceId, $user->id), 'auth-entra');
            return null;
        }

        (new AuthClientUserService($user))->add($client);
        Yii::info(sprintf('Linked %s account %s to user %d by email.', $clientId, $sourceId, $user->id), 'auth-entra');

        return $user;
    }
}
