<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\tests\codeception\unit;

use humhub\modules\authEntra\authclient\EntraAuth;
use humhub\modules\user\models\Auth;
use humhub\modules\user\services\AuthClientService;
use tests\codeception\_support\HumHubDbTestCase;
use yii\web\HttpException;

/**
 * Runs the client side of the login (token exchange, ID token claims,
 * userinfo, email linking) without HTTP and without signature verification.
 * The claims validation (issuer, audience) of yii2-authclient still runs.
 */
class LoginFlowTest extends HumHubDbTestCase
{
    private const TENANT = '72f988bf-86f1-41af-91ab-2d7cd011db47';
    private const OID = '00aa00aa-bb11-cc22-dd33-44ee44ee44ee';
    private const LOGIN_URL = 'https://login.microsoftonline.com/' . self::TENANT;

    protected function setUp(): void
    {
        parent::setUp();
        Auth::deleteAll(['source' => EntraAuth::ID]);
    }

    protected function tearDown(): void
    {
        Auth::deleteAll(['source' => EntraAuth::ID]);
        parent::tearDown();
    }

    public function testExistingUserIsLinkedAndFoundByCore(): void
    {
        $client = $this->createClient(userInfo: ['email' => 'user1@example.com', 'given_name' => 'Peter', 'family_name' => 'Tester']);

        $client->fetchAccessToken('auth-code');

        $this->assertSame(
            ['id' => self::OID, 'email' => 'user1@example.com', 'firstname' => 'Peter', 'lastname' => 'Tester', 'username' => 'peter.tester'],
            $client->getUserAttributes(),
        );
        $this->assertSame(2, (new AuthClientService($client))->getUser()?->id);
        $this->assertSame('Bearer access-token', $client->userInfoAuthorization);
    }

    public function testUnknownUserIsNotLinked(): void
    {
        $client = $this->createClient(userInfo: ['email' => 'new.colleague@contoso.com']);

        $client->fetchAccessToken('auth-code');

        $this->assertNull((new AuthClientService($client))->getUser());
        $this->assertSame(0, (int)Auth::find()->where(['source' => EntraAuth::ID])->count());
    }

    public function testFailingUserInfoFallsBackToIdTokenClaims(): void
    {
        $client = $this->createClient(claims: ['email' => 'user1@example.com'], userInfo: null);

        $client->fetchAccessToken('auth-code');

        $this->assertSame('user1@example.com', $client->getUserAttributes()['email']);
        $this->assertSame(2, (new AuthClientService($client))->getUser()?->id);
    }

    public function testTokenOfOtherTenantIsRejected(): void
    {
        $client = $this->createClient(claims: ['iss' => 'https://login.microsoftonline.com/other-tenant/v2.0']);

        $this->expectException(HttpException::class);
        $client->fetchAccessToken('auth-code');
    }

    public function testTokenForOtherAudienceIsRejected(): void
    {
        $client = $this->createClient(claims: ['aud' => 'other-client']);

        $this->expectException(HttpException::class);
        $client->fetchAccessToken('auth-code');
    }

    private function createClient(array $claims = [], ?array $userInfo = []): EntraAuth
    {
        $client = new class ([
            'id' => EntraAuth::ID,
            'tenantId' => self::TENANT,
            'clientId' => 'client',
            'clientSecret' => 'secret',
            'validateAuthState' => false,
        ]) extends EntraAuth {
            public array $idTokenClaims = [];
            public ?array $userInfoResponse = [];
            public ?string $userInfoAuthorization = null;

            protected function sendRequest($request)
            {
                if (str_ends_with((string)$request->getUrl(), '/token')) {
                    return ['access_token' => 'access-token', 'token_type' => 'Bearer', 'expires_in' => 3600, 'id_token' => 'id-token'];
                }
                // Applies the access token, as Request::send() would
                $request->beforeSend();
                $this->userInfoAuthorization = $request->getHeaders()->get('Authorization');
                if ($this->userInfoResponse === null) {
                    throw new HttpException(503, 'Userinfo unavailable');
                }

                return $this->userInfoResponse;
            }

            protected function loadJws($jws)
            {
                return $this->idTokenClaims;
            }
        };

        $client->setConfigParams([
            'issuer' => self::LOGIN_URL . '/v2.0',
            'authorization_endpoint' => self::LOGIN_URL . '/oauth2/v2.0/authorize',
            'token_endpoint' => self::LOGIN_URL . '/oauth2/v2.0/token',
            'userinfo_endpoint' => 'https://graph.microsoft.com/oidc/userinfo',
            'claims_supported' => ['sub', 'iss', 'aud', 'exp', 'iat', 'oid', 'tid', 'email'],
        ]);
        $client->setValidateAuthNonce(false);

        $client->idTokenClaims = array_merge([
            'iss' => self::LOGIN_URL . '/v2.0',
            'aud' => 'client',
            'oid' => self::OID,
            'tid' => self::TENANT,
            'preferred_username' => 'peter.tester@contoso.com',
        ], $claims);
        $client->userInfoResponse = $userInfo;

        return $client;
    }
}
