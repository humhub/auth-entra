<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\tests\codeception\unit;

use humhub\modules\authEntra\authclient\EntraAuth;
use humhub\modules\user\services\LoginHintService;
use tests\codeception\_support\HumHubDbTestCase;
use yii\authclient\OAuth2;
use yii\base\InvalidConfigException;
use yii\web\Response;

class EntraAuthTest extends HumHubDbTestCase
{
    private const TENANT = '72f988bf-86f1-41af-91ab-2d7cd011db47';
    private const OID = '00aa00aa-bb11-cc22-dd33-44ee44ee44ee';
    private const LOGIN_URL = 'https://login.microsoftonline.com/' . self::TENANT;

    public function testIssuerUrlIsBuiltFromTenant(): void
    {
        $this->assertSame(self::LOGIN_URL . '/v2.0', $this->createClient()->issuerUrl);
    }

    public function testTenantIsRequired(): void
    {
        $this->expectException(InvalidConfigException::class);
        new EntraAuth(['clientId' => 'client', 'clientSecret' => 'secret']);
    }

    public function testDefaults(): void
    {
        $client = $this->createClient();

        $this->assertSame('openid profile email', $client->scope);
        $this->assertSame(OAuth2::ACCESS_TOKEN_LOCATION_HEADER, $client->accessTokenLocation);
        $this->assertSame(EntraAuth::ID, $client->getName());
        $this->assertSame(EntraAuth::DEFAULT_TITLE, $client->getTitle());
    }

    public function testConfiguredTitleOverridesDefault(): void
    {
        $this->assertSame('Contoso', $this->createClient(['title' => 'Contoso'])->getTitle());
    }

    public function testBuildUserAttributesPrefersUserInfo(): void
    {
        $attributes = $this->createClient()->buildUserAttributes(
            [
                'oid' => self::OID,
                'tid' => self::TENANT,
                'preferred_username' => 'max.mustermann@contoso.com',
                'email' => 'old@contoso.com',
                'given_name' => 'Old',
                'family_name' => 'Name',
            ],
            [
                'email' => 'max@contoso.com',
                'given_name' => 'Max',
                'family_name' => 'Mustermann',
            ],
        );

        $this->assertSame([
            'id' => self::OID,
            'email' => 'max@contoso.com',
            'firstname' => 'Max',
            'lastname' => 'Mustermann',
            'username' => 'max.mustermann',
        ], $attributes);
    }

    public function testBuildUserAttributesFallsBackToIdTokenClaims(): void
    {
        $attributes = $this->createClient()->buildUserAttributes(
            [
                'oid' => self::OID,
                'email' => 'max@contoso.com',
                'given_name' => 'Max',
                'family_name' => 'Mustermann',
            ],
            [],
        );

        $this->assertSame(self::OID, $attributes['id']);
        $this->assertSame('max@contoso.com', $attributes['email']);
        $this->assertSame('Max', $attributes['firstname']);
        $this->assertSame('Mustermann', $attributes['lastname']);
    }

    public function testBuildUserAttributesSkipsEmptyValues(): void
    {
        $attributes = $this->createClient()->buildUserAttributes(
            ['oid' => self::OID, 'email' => ' ', 'given_name' => ''],
            ['email' => null],
        );

        $this->assertSame(['id' => self::OID], $attributes);
    }

    public function testBuildUserAttributesWithoutOidHasNoId(): void
    {
        $attributes = $this->createClient()->buildUserAttributes(['sub' => 'pairwise-sub'], ['email' => 'max@contoso.com']);

        $this->assertArrayNotHasKey('id', $attributes);
    }

    public function testUsernameFallsBackToEmail(): void
    {
        $attributes = $this->createClient()->buildUserAttributes(['oid' => self::OID], ['email' => 'erika.musterfrau@contoso.com']);

        $this->assertSame('erika.musterfrau', $attributes['username']);
    }

    public function testUsernameIsSanitized(): void
    {
        $attributes = $this->createClient()->buildUserAttributes(
            ['oid' => self::OID, 'preferred_username' => 'Jürgen Müller#1@contoso.com'],
            [],
        );

        $this->assertSame('Jürgen.Müller.1', $attributes['username']);
    }

    public function testBuildAuthUrlAddsLoginHint(): void
    {
        (new LoginHintService())->set('max@contoso.com');

        $query = $this->authUrlQuery($this->createClient()->buildAuthUrl());

        $this->assertSame('max@contoso.com', $query['login_hint']);
        $this->assertSame('openid profile email', $query['scope']);
        $this->assertSame(EntraAuth::getRedirectUri(), $query['redirect_uri']);
        $this->assertNull((new LoginHintService())->consume(), 'The login hint is consumed');
    }

    public function testBuildAuthUrlWithoutLoginHint(): void
    {
        (new LoginHintService())->clear();

        $query = $this->authUrlQuery($this->createClient()->buildAuthUrl());

        $this->assertArrayNotHasKey('login_hint', $query);
    }

    public function testSingleLogoutIsDisabledByDefault(): void
    {
        $this->assertNull($this->createClient()->singleLogout());
    }

    public function testSingleLogoutRedirectsToEndSessionEndpoint(): void
    {
        $response = $this->createClient(['singleLogout' => true])->singleLogout();

        $this->assertInstanceOf(Response::class, $response);
        $location = $response->getHeaders()->get('location');
        $this->assertStringStartsWith(self::LOGIN_URL . '/oauth2/v2.0/logout?', $location);
        parse_str((string)parse_url($location, PHP_URL_QUERY), $query);
        $this->assertStringStartsWith('http', $query['post_logout_redirect_uri']);
    }

    public function testSingleLogoutWithoutEndSessionEndpoint(): void
    {
        $client = $this->createClient(['singleLogout' => true]);
        $client->setConfigParams(['issuer' => self::LOGIN_URL . '/v2.0']);

        $this->assertNull($client->singleLogout());
    }

    private function createClient(array $config = []): EntraAuth
    {
        $client = new EntraAuth(array_merge([
            'id' => EntraAuth::ID,
            'tenantId' => self::TENANT,
            'clientId' => 'client',
            'clientSecret' => 'secret',
        ], $config));

        // Avoid the discovery request
        $client->setConfigParams([
            'issuer' => self::LOGIN_URL . '/v2.0',
            'authorization_endpoint' => self::LOGIN_URL . '/oauth2/v2.0/authorize',
            'token_endpoint' => self::LOGIN_URL . '/oauth2/v2.0/token',
            'end_session_endpoint' => self::LOGIN_URL . '/oauth2/v2.0/logout',
            'userinfo_endpoint' => 'https://graph.microsoft.com/oidc/userinfo',
            'claims_supported' => ['sub', 'iss', 'aud', 'exp', 'iat', 'nonce', 'oid', 'tid', 'email'],
        ]);

        return $client;
    }

    private function authUrlQuery(string $url): array
    {
        $this->assertStringStartsWith(self::LOGIN_URL . '/oauth2/v2.0/authorize?', $url);
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }
}
