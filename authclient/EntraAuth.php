<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\authclient;

use humhub\modules\authEntra\services\EmailLinkService;
use humhub\modules\user\authclient\interfaces\SingleLogout;
use humhub\modules\user\Module as UserModule;
use humhub\modules\user\services\LoginHintService;
use Jose\Component\Core\JWKSet;
use Jose\Component\KeyManagement\JWKFactory;
use Throwable;
use Yii;
use yii\authclient\InvalidResponseException;
use yii\authclient\OpenIdConnect;
use yii\base\InvalidConfigException;
use yii\helpers\Url;
use yii\web\HttpException;
use yii\web\Response;

/**
 * Sign-in with Microsoft Entra ID (OpenID Connect, single tenant).
 *
 * The ID token is validated by {@see OpenIdConnect} (signature, issuer from the
 * tenant's discovery document, audience, nonce). Users are identified by the
 * immutable Entra object ID (`oid`).
 *
 * @since 1.0.0
 */
class EntraAuth extends OpenIdConnect implements SingleLogout
{
    public const ID = 'entra';
    public const DEFAULT_TITLE = 'Microsoft Entra ID';
    public const LOGIN_BASE_URL = 'https://login.microsoftonline.com/';

    /**
     * Microsoft recommends refreshing the signing keys at least once a day.
     */
    private const JWKS_CACHE_DURATION = 86400;

    private ?JWKSet $jwkSet = null;
    private bool $jwkSetFromCache = false;

    /**
     * @var string|null Directory (tenant) ID or a verified domain of the tenant
     */
    public $tenantId;

    /**
     * @var bool Whether signing out of HumHub also signs the user out of Microsoft
     */
    public $singleLogout = false;

    /**
     * @inheritdoc
     */
    public $scope = 'openid profile email';

    /**
     * @inheritdoc
     */
    public $accessTokenLocation = self::ACCESS_TOKEN_LOCATION_HEADER;

    /**
     * @inheritdoc
     */
    public function init()
    {
        if (empty($this->tenantId)) {
            throw new InvalidConfigException('The tenant ID of the Microsoft Entra ID auth client must be set.');
        }

        $this->issuerUrl = self::LOGIN_BASE_URL . rawurlencode((string)$this->tenantId) . '/v2.0';

        // The default prefix gives the discovery document a key per client ID only and
        // the signing keys one key shared by all OpenIdConnect clients (e.g. Keycloak).
        $this->configParamsCacheKeyPrefix = 'auth-entra-' . $this->tenantId . '-';

        parent::init();
    }

    /**
     * Signing keys, cached per tenant, see {@see loadJwkSet()}.
     *
     * @inheritdoc
     */
    protected function getJwkSet()
    {
        if ($this->jwkSet === null) {
            $this->loadJwkSet(false);
        }

        return $this->jwkSet;
    }

    /**
     * Microsoft rotates its signing keys: if the signature cannot be verified
     * with cached keys, the keys are loaded again once.
     *
     * @inheritdoc
     */
    protected function loadJws($jws)
    {
        try {
            return parent::loadJws($jws);
        } catch (HttpException $e) {
            if (!$this->jwkSetFromCache) {
                throw $e;
            }
            $this->loadJwkSet(true);

            return parent::loadJws($jws);
        }
    }

    private function loadJwkSet(bool $refresh): void
    {
        $cache = $this->getCache();
        $cacheKey = $this->configParamsCacheKeyPrefix . 'jwks';

        if (!$refresh && $cache !== null) {
            $jwkSet = $cache->get($cacheKey);
            if ($jwkSet instanceof JWKSet) {
                $this->jwkSet = $jwkSet;
                $this->jwkSetFromCache = true;
                return;
            }
        }

        $response = $this->sendRequest(
            $this->createRequest()
                ->setMethod('GET')
                ->setUrl($this->getConfigParam('jwks_uri')),
        );
        $jwkSet = JWKFactory::createFromValues($response);
        if (!$jwkSet instanceof JWKSet) {
            throw new InvalidResponseException($response, 'The signing keys of Microsoft Entra ID could not be loaded.');
        }

        $cache?->set($cacheKey, $jwkSet, self::JWKS_CACHE_DURATION);
        $this->jwkSet = $jwkSet;
        $this->jwkSetFromCache = false;
    }

    /**
     * Returns the redirect URI to be registered in the Entra app registration.
     */
    public static function getRedirectUri(): string
    {
        return Url::to(['/user/auth/external', 'authclient' => self::ID], true);
    }

    /**
     * @inheritdoc
     */
    protected function defaultReturnUrl()
    {
        return static::getRedirectUri();
    }

    /**
     * Forwards the identity entered in step 1 of the login form as `login_hint`.
     *
     * @inheritdoc
     */
    public function buildAuthUrl(array $params = [])
    {
        if (!isset($params['login_hint'])) {
            $loginHint = (new LoginHintService())->consume();
            if (!empty($loginHint)) {
                $params['login_hint'] = $loginHint;
            }
        }

        return parent::buildAuthUrl($params);
    }

    /**
     * Links an existing HumHub account with the same email before core looks
     * the user up, see {@see EmailLinkService}.
     *
     * @inheritdoc
     */
    public function fetchAccessToken($authCode, array $params = [])
    {
        $token = parent::fetchAccessToken($authCode, $params);

        (new EmailLinkService())->link($this);

        return $token;
    }

    /**
     * Combines the validated ID token claims (which hold `oid`) with the
     * userinfo response (which holds the names and the email).
     *
     * @inheritdoc
     */
    protected function initUserAttributes()
    {
        $claims = $this->getAccessToken()->getParams();

        $userInfo = [];
        $userInfoEndpoint = $this->getConfigParam('userinfo_endpoint');
        if (!empty($userInfoEndpoint)) {
            try {
                $response = $this->api($userInfoEndpoint, 'GET');
                if (is_array($response)) {
                    $userInfo = $response;
                }
            } catch (Throwable $e) {
                Yii::warning('Could not load the user info from Microsoft Entra ID: ' . $e->getMessage(), 'auth-entra');
            }
        }

        return $this->buildUserAttributes($claims, $userInfo);
    }

    /**
     * Maps the Entra claims to HumHub user attributes.
     *
     * @param array $claims validated ID token claims
     * @param array $userInfo response of the userinfo endpoint
     * @return array with the keys `id`, `email`, `firstname`, `lastname` and `username` (each only if available)
     */
    public function buildUserAttributes(array $claims, array $userInfo): array
    {
        $attributes = array_filter([
            'id' => self::firstNonEmpty($claims['oid'] ?? null),
            'email' => self::firstNonEmpty($userInfo['email'] ?? null, $claims['email'] ?? null),
            'firstname' => self::firstNonEmpty($userInfo['given_name'] ?? null, $claims['given_name'] ?? null),
            'lastname' => self::firstNonEmpty($userInfo['family_name'] ?? null, $claims['family_name'] ?? null),
        ], static fn($value) => $value !== null);

        $username = $this->buildUsername(
            self::firstNonEmpty($claims['preferred_username'] ?? null, $userInfo['preferred_username'] ?? null)
            ?? $attributes['email']
            ?? null,
        );
        if ($username !== null) {
            $attributes['username'] = $username;
        }

        return $attributes;
    }

    /**
     * Uses the local part of the user principal name or email as username.
     */
    private function buildUsername(?string $principal): ?string
    {
        if ($principal === null) {
            return null;
        }

        $localPart = str_contains($principal, '@') ? strstr($principal, '@', true) : $principal;
        $username = trim((string)preg_replace('/[^\p{L}\d_\-.]+/u', '.', $localPart), '.');

        /** @var UserModule $userModule */
        $userModule = Yii::$app->getModule('user');
        $username = mb_substr($username, 0, $userModule->maximumUsernameLength);

        return $username === '' ? null : $username;
    }

    private static function firstNonEmpty(mixed ...$values): ?string
    {
        foreach ($values as $value) {
            if (is_scalar($value) && trim((string)$value) !== '') {
                return trim((string)$value);
            }
        }

        return null;
    }

    /**
     * Redirects to the Entra logout endpoint if enabled. The local logout is
     * done by core, see {@see SingleLogout}.
     */
    public function singleLogout(): ?Response
    {
        if (!$this->singleLogout) {
            return null;
        }

        try {
            $endSessionEndpoint = $this->getConfigParam('end_session_endpoint');
        } catch (Throwable $e) {
            Yii::warning('Could not determine the Microsoft Entra ID logout endpoint: ' . $e->getMessage(), 'auth-entra');
            return null;
        }

        if (empty($endSessionEndpoint)) {
            return null;
        }

        /** @var UserModule $userModule */
        $userModule = Yii::$app->getModule('user');
        $postLogoutRedirectUri = Url::to($userModule->logoutUrl ?: Yii::$app->homeUrl, true);

        $url = $endSessionEndpoint
            . (str_contains($endSessionEndpoint, '?') ? '&' : '?')
            . http_build_query(['post_logout_redirect_uri' => $postLogoutRedirectUri]);

        return Yii::$app->getResponse()->redirect($url);
    }

    /**
     * @inheritdoc
     */
    protected function defaultName()
    {
        return self::ID;
    }

    /**
     * @inheritdoc
     */
    protected function defaultTitle()
    {
        return self::DEFAULT_TITLE;
    }

    /**
     * @inheritdoc
     */
    protected function defaultViewOptions()
    {
        return [
            'popupWidth' => 860,
            'popupHeight' => 600,
            'cssIcon' => 'fa fa-windows',
            'buttonBackgroundColor' => '#0078d4',
        ];
    }
}
