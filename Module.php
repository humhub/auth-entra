<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra;

use humhub\modules\authEntra\authclient\EntraAuth;
use humhub\modules\user\models\Auth;
use yii\helpers\Url;

/**
 * Microsoft Entra ID sign-in (OpenID Connect).
 *
 * @since 1.0.0
 */
class Module extends \humhub\components\Module
{
    /**
     * @inheritdoc
     */
    public function getConfigUrl()
    {
        return Url::to(['/auth-entra/admin']);
    }

    /**
     * Removes the links between HumHub and Entra accounts. They are recreated
     * by email on the next sign-in if the module is enabled again.
     *
     * @inheritdoc
     */
    public function disable()
    {
        Auth::deleteAll(['source' => EntraAuth::ID]);

        return parent::disable();
    }
}
