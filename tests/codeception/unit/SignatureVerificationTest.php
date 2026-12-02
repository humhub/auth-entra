<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\tests\codeception\unit;

use humhub\modules\authEntra\authclient\EntraAuth;
use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\Algorithm\RS256;
use Jose\Component\Signature\JWSBuilder;
use Jose\Component\Signature\Serializer\CompactSerializer;
use tests\codeception\_support\HumHubDbTestCase;
use yii\caching\ArrayCache;
use yii\caching\CacheInterface;
use yii\web\HttpException;

/**
 * Verifies real RS256-signed ID tokens against the signing keys served by
 * the (stubbed) JWKS endpoint, including the caching of the key set.
 */
class SignatureVerificationTest extends HumHubDbTestCase
{
    private const TENANT = '72f988bf-86f1-41af-91ab-2d7cd011db47';
    private const OID = '00aa00aa-bb11-cc22-dd33-44ee44ee44ee';
    private const LOGIN_URL = 'https://login.microsoftonline.com/' . self::TENANT;

    private static JWK $oldKey;
    private static JWK $newKey;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$oldKey = JWKFactory::createRSAKey(2048, ['alg' => 'RS256', 'use' => 'sig', 'kid' => 'old']);
        self::$newKey = JWKFactory::createRSAKey(2048, ['alg' => 'RS256', 'use' => 'sig', 'kid' => 'new']);
    }

    public function testValidSignatureIsAccepted(): void
    {
        $client = $this->createClient(new ArrayCache(), [self::$newKey], self::$newKey);

        $client->fetchAccessToken('auth-code');

        $this->assertSame(self::OID, $client->getUserAttributes()['id']);
        $this->assertSame(1, $client->jwksRequests);
    }

    public function testRotatedSigningKeyIsReloadedOnce(): void
    {
        $cache = new ArrayCache();
        $this->createClient($cache, [self::$oldKey], self::$oldKey)->fetchAccessToken('auth-code');

        // Microsoft now signs with a new key; the cached key set only has the old one
        $client = $this->createClient($cache, [self::$oldKey, self::$newKey], self::$newKey);
        $client->fetchAccessToken('auth-code');

        $this->assertSame(self::OID, $client->getUserAttributes()['id']);
        $this->assertSame(1, $client->jwksRequests);
    }

    public function testUnknownSigningKeyIsRejected(): void
    {
        $client = $this->createClient(new ArrayCache(), [self::$oldKey], self::$newKey);

        try {
            $client->fetchAccessToken('auth-code');
            $this->fail('The ID token must be rejected');
        } catch (HttpException $e) {
            $this->assertSame(400, $e->statusCode);
        }
        $this->assertSame(1, $client->jwksRequests, 'A freshly loaded key set is not loaded again');
    }

    public function testKeySetOfOtherOpenIdConnectClientIsNotUsed(): void
    {
        $cache = new ArrayCache();
        // Cache entry written by another yii\authclient\OpenIdConnect client (e.g. Keycloak) with the default prefix
        $cache->set('config-params-_jwkSet', JWKFactory::createFromValues(['keys' => [self::$oldKey->toPublic()->all()]]));

        $client = $this->createClient($cache, [self::$newKey], self::$newKey);
        $client->fetchAccessToken('auth-code');

        $this->assertSame(self::OID, $client->getUserAttributes()['id']);
    }

    public function testCacheKeysAreTenantSpecific(): void
    {
        $contoso = new EntraAuth(['tenantId' => 'contoso.onmicrosoft.com', 'clientId' => 'client']);
        $fabrikam = new EntraAuth(['tenantId' => 'fabrikam.onmicrosoft.com', 'clientId' => 'client']);

        $this->assertNotSame($contoso->configParamsCacheKeyPrefix, $fabrikam->configParamsCacheKeyPrefix);
        $this->assertStringStartsWith('auth-entra-', $contoso->configParamsCacheKeyPrefix);
    }

    /**
     * @param JWK[] $publishedKeys keys served by the JWKS endpoint
     */
    private function createClient(CacheInterface $cache, array $publishedKeys, JWK $signingKey): EntraAuth
    {
        $client = new class ([
            'id' => EntraAuth::ID,
            'tenantId' => self::TENANT,
            'clientId' => 'client',
            'clientSecret' => 'secret',
            'validateAuthState' => false,
        ]) extends EntraAuth {
            public string $idToken = '';
            public array $jwks = [];
            public int $jwksRequests = 0;

            protected function sendRequest($request)
            {
                $url = (string)$request->getUrl();
                if (str_ends_with($url, '/token')) {
                    return ['access_token' => 'access-token', 'token_type' => 'Bearer', 'expires_in' => 3600, 'id_token' => $this->idToken];
                }
                if (str_ends_with($url, '/keys')) {
                    $this->jwksRequests++;
                    return $this->jwks;
                }

                return [];
            }
        };

        $client->setCache($cache);
        $client->setConfigParams([
            'issuer' => self::LOGIN_URL . '/v2.0',
            'token_endpoint' => self::LOGIN_URL . '/oauth2/v2.0/token',
            'jwks_uri' => 'https://login.microsoftonline.com/' . self::TENANT . '/discovery/v2.0/keys',
            'userinfo_endpoint' => 'https://graph.microsoft.com/oidc/userinfo',
            'claims_supported' => ['sub', 'iss', 'aud', 'exp', 'iat', 'oid', 'tid', 'email'],
        ]);
        $client->setValidateAuthNonce(false);

        $client->jwks = ['keys' => array_map(static fn(JWK $key) => $key->toPublic()->all(), $publishedKeys)];
        $client->idToken = $this->sign([
            'iss' => self::LOGIN_URL . '/v2.0',
            'aud' => 'client',
            'iat' => time(),
            'exp' => time() + 3600,
            'oid' => self::OID,
            'tid' => self::TENANT,
        ], $signingKey);

        return $client;
    }

    private function sign(array $claims, JWK $key): string
    {
        $jws = (new JWSBuilder(new AlgorithmManager([new RS256()])))
            ->create()
            ->withPayload(json_encode($claims))
            ->addSignature($key, ['alg' => 'RS256', 'kid' => $key->get('kid')])
            ->build();

        return (new CompactSerializer())->serialize($jws, 0);
    }
}
