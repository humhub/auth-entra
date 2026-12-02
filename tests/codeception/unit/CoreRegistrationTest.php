<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\tests\codeception\unit;

use humhub\modules\authEntra\authclient\EntraAuth;
use humhub\modules\user\services\AuthClientService;
use humhub\modules\user\source\GenericUserSource;
use humhub\modules\user\source\LocalUserSource;
use tests\codeception\_support\HumHubDbTestCase;
use Yii;

/**
 * Pins the core behaviour described as known limitation in docs/MANUAL.md
 * ("Using the SCIM module for provisioning"). If this test fails, core has
 * changed: update the manual.
 */
class CoreRegistrationTest extends HumHubDbTestCase
{
    private mixed $anonymousRegistration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->anonymousRegistration = Yii::$app->getModule('user')->settings->get('auth.anonymousRegistration');
    }

    protected function tearDown(): void
    {
        Yii::$app->getModule('user')->settings->set('auth.anonymousRegistration', $this->anonymousRegistration);
        parent::tearDown();
    }

    public function testClientClaimedOnlyForLoginAllowsRegistrationIntoLocalSource(): void
    {
        Yii::$app->getModule('user')->settings->set('auth.anonymousRegistration', false);

        // Like a SCIM tenant restricted to this client: claims logins, but not the user creation
        Yii::$app->userSourceCollection->setUserSource('scim_like', new class (['id' => 'scim_like', 'allowedAuthClientIds' => [EntraAuth::ID]]) extends GenericUserSource {
            public function claimsUserCreation(string $authClientId, array $attributes): bool
            {
                return false;
            }
        });

        $client = new EntraAuth(['id' => EntraAuth::ID, 'tenantId' => 'contoso.onmicrosoft.com', 'clientId' => 'client']);

        $this->assertTrue((new AuthClientService($client))->allowSelfRegistration());
        $this->assertInstanceOf(
            LocalUserSource::class,
            Yii::$app->userSourceCollection->findUserSourceForAuthClient(EntraAuth::ID, ['email' => 'new@contoso.com']),
        );
    }
}
