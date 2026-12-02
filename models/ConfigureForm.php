<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\models;

use humhub\modules\authEntra\authclient\EntraAuth;
use humhub\modules\authEntra\Module;
use Yii;
use yii\base\Model;
use yii\helpers\Url;

/**
 * Module settings.
 *
 * The client secret is write-only: it is never loaded back into the form, and
 * saving the form with an empty secret keeps the stored one.
 *
 * @since 1.0.0
 */
class ConfigureForm extends Model
{
    /**
     * Multi-tenant endpoints. Their discovery documents contain the issuer
     * placeholder `{tenantid}`, and they would let users of any organization
     * (or personal accounts) sign in.
     */
    public const RESERVED_TENANTS = ['common', 'organizations', 'consumers'];

    /**
     * Query parameter that shows the HumHub login form although
     * {@see $forceEntraAuth} is enabled.
     */
    public const BYPASS_PARAM = 'noEntra';

    /**
     * @var bool
     */
    public $enabled = false;

    /**
     * @var string|null Directory (tenant) ID or a verified domain of the tenant
     */
    public $tenantId;

    /**
     * @var string|null Application (client) ID
     */
    public $clientId;

    /**
     * @var string|null New client secret entered in the form (never loaded from the settings)
     */
    public $clientSecret;

    /**
     * @var string|null Label of the login button
     */
    public $title;

    /**
     * @var bool Whether new users may register through Entra even if anonymous registration is disabled
     */
    public $allowRegistration = false;

    /**
     * @var bool Whether signing out of HumHub also signs the user out of Microsoft
     */
    public $singleLogout = false;

    /**
     * @var bool Whether the login page and invite links redirect to Microsoft Entra ID
     */
    public $forceEntraAuth = false;

    /**
     * @var string Read-only, to be registered as redirect URI in Entra
     */
    public $redirectUri;

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['enabled', 'allowRegistration', 'singleLogout', 'forceEntraAuth'], 'boolean'],
            [['tenantId', 'clientId', 'clientSecret', 'title'], 'trim'],
            [['tenantId', 'clientId'], 'required', 'when' => fn() => (bool)$this->enabled],
            ['clientSecret', 'required', 'when' => fn() => (bool)$this->enabled && !$this->hasClientSecret()],
            ['tenantId', 'match', 'pattern' => '/^[a-zA-Z0-9][a-zA-Z0-9.\-]*$/'],
            ['tenantId', 'validateTenantId'],
            [['tenantId', 'clientId', 'title'], 'string', 'max' => 255],
            ['clientSecret', 'string', 'max' => 1024],
        ];
    }

    public function validateTenantId(string $attribute): void
    {
        if (in_array(strtolower((string)$this->$attribute), self::RESERVED_TENANTS, true)) {
            $this->addError($attribute, Yii::t('AuthEntraModule.base', 'Please enter the ID or a domain of your tenant. Multi-tenant endpoints (common, organizations, consumers) are not supported.'));
        }
    }

    /**
     * @inheritdoc
     */
    public function attributeLabels()
    {
        return [
            'enabled' => Yii::t('AuthEntraModule.base', 'Enabled'),
            'tenantId' => Yii::t('AuthEntraModule.base', 'Directory (tenant) ID'),
            'clientId' => Yii::t('AuthEntraModule.base', 'Application (client) ID'),
            'clientSecret' => Yii::t('AuthEntraModule.base', 'Client secret'),
            'title' => Yii::t('AuthEntraModule.base', 'Button label'),
            'allowRegistration' => Yii::t('AuthEntraModule.base', 'Allow new users to register with Microsoft Entra ID'),
            'singleLogout' => Yii::t('AuthEntraModule.base', 'Also sign out of Microsoft when signing out of HumHub'),
            'forceEntraAuth' => Yii::t('AuthEntraModule.base', 'Always sign in with Microsoft Entra ID'),
            'redirectUri' => Yii::t('AuthEntraModule.base', 'Redirect URI'),
        ];
    }

    /**
     * @inheritdoc
     */
    public function attributeHints()
    {
        return [
            'tenantId' => Yii::t('AuthEntraModule.base', 'The tenant ID (GUID) or a verified domain, e.g. contoso.onmicrosoft.com. Only users of this tenant can sign in.'),
            'clientSecret' => $this->hasClientSecret()
                ? Yii::t('AuthEntraModule.base', 'A client secret is saved. Leave empty to keep it.')
                : '',
            'title' => Yii::t('AuthEntraModule.base', 'Default: {title}', ['title' => EntraAuth::DEFAULT_TITLE]),
            'allowRegistration' => Yii::t('AuthEntraModule.base', 'Users without a HumHub account get one on their first sign-in, even if anonymous registration is disabled. Keep this disabled if accounts are provisioned with the SCIM module.'),
            'singleLogout' => Yii::t('AuthEntraModule.base', 'This also signs the user out of other Microsoft services in the browser, e.g. Outlook or Teams.'),
            'forceEntraAuth' => Yii::t('AuthEntraModule.base', 'The login page and invite links redirect to Microsoft. Make sure at least one administrator can sign in with Microsoft Entra ID. The HumHub login form remains available at: {url}', ['url' => Url::to(['/user/auth/login', self::BYPASS_PARAM => 1], true)]),
            'redirectUri' => Yii::t('AuthEntraModule.base', 'Add this URI as "Web" redirect URI in the app registration.'),
        ];
    }

    public function loadSettings(): void
    {
        $settings = static::getModule()->settings;

        $this->enabled = (bool)$settings->get('enabled');
        $this->tenantId = $settings->get('tenantId');
        $this->clientId = $settings->get('clientId');
        $this->clientSecret = null;
        $this->title = $settings->get('title');
        $this->allowRegistration = (bool)$settings->get('allowRegistration');
        $this->singleLogout = (bool)$settings->get('singleLogout');
        $this->forceEntraAuth = (bool)$settings->get('forceEntraAuth');

        $this->redirectUri = EntraAuth::getRedirectUri();
    }

    public function saveSettings(): bool
    {
        $settings = static::getModule()->settings;

        $settings->set('enabled', (bool)$this->enabled);
        $settings->set('tenantId', $this->tenantId);
        $settings->set('clientId', $this->clientId);
        if (!empty($this->clientSecret)) {
            $settings->set('clientSecret', $this->clientSecret);
        }
        $settings->set('title', $this->title);
        $settings->set('allowRegistration', (bool)$this->allowRegistration);
        $settings->set('singleLogout', (bool)$this->singleLogout);
        $settings->set('forceEntraAuth', (bool)$this->forceEntraAuth);

        $this->clientSecret = null;

        return true;
    }

    public function getStoredClientSecret(): ?string
    {
        $secret = static::getModule()->settings->get('clientSecret');

        return empty($secret) ? null : (string)$secret;
    }

    public function hasClientSecret(): bool
    {
        return $this->getStoredClientSecret() !== null;
    }

    /**
     * Whether the auth client can be registered.
     */
    public function isConfigured(): bool
    {
        return $this->enabled
            && !empty($this->tenantId)
            && !empty($this->clientId)
            && $this->hasClientSecret();
    }

    public static function getInstance(): static
    {
        $form = new static();
        $form->loadSettings();

        return $form;
    }

    protected static function getModule(): Module
    {
        /** @var Module $module */
        $module = Yii::$app->getModule('auth-entra');

        return $module;
    }
}
