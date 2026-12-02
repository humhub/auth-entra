<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\tests\codeception\unit;

use humhub\modules\authEntra\models\ConfigureForm;
use tests\codeception\_support\HumHubDbTestCase;
use Yii;

class ConfigureFormTest extends HumHubDbTestCase
{
    private const TENANT_GUID = '72f988bf-86f1-41af-91ab-2d7cd011db47';
    private const CLIENT_ID = '11111111-2222-3333-4444-555555555555';

    protected function setUp(): void
    {
        parent::setUp();
        Yii::$app->getModule('auth-entra')->settings->deleteAll();
    }

    /**
     * @dataProvider reservedTenantProvider
     */
    public function testReservedTenantsAreRejected(string $tenant): void
    {
        $form = $this->enabledForm(['tenantId' => $tenant]);

        $this->assertFalse($form->validate());
        $this->assertTrue($form->hasErrors('tenantId'));
    }

    public static function reservedTenantProvider(): array
    {
        return [
            ['common'],
            ['organizations'],
            ['consumers'],
            ['Common'],
            [' organizations '],
        ];
    }

    /**
     * @dataProvider validTenantProvider
     */
    public function testTenantGuidOrDomainIsAccepted(string $tenant): void
    {
        $form = $this->enabledForm(['tenantId' => $tenant]);

        $this->assertTrue($form->validate(), print_r($form->getErrors(), true));
    }

    public static function validTenantProvider(): array
    {
        return [
            [self::TENANT_GUID],
            ['contoso.onmicrosoft.com'],
            ['contoso.com'],
        ];
    }

    public function testTenantWithInvalidCharactersIsRejected(): void
    {
        $form = $this->enabledForm(['tenantId' => 'contoso/../common']);

        $this->assertFalse($form->validate());
        $this->assertTrue($form->hasErrors('tenantId'));
    }

    public function testEnabledRequiresTenantClientIdAndSecret(): void
    {
        $form = new ConfigureForm();
        $form->loadSettings();
        $form->enabled = true;

        $this->assertFalse($form->validate());
        $this->assertTrue($form->hasErrors('tenantId'));
        $this->assertTrue($form->hasErrors('clientId'));
        $this->assertTrue($form->hasErrors('clientSecret'));
    }

    public function testDisabledFormValidatesWithoutCredentials(): void
    {
        $form = new ConfigureForm();
        $form->loadSettings();

        $this->assertTrue($form->validate(), print_r($form->getErrors(), true));
    }

    public function testSavedSecretIsNotLoadedIntoForm(): void
    {
        $this->assertTrue($this->enabledForm()->saveSettings());

        $form = ConfigureForm::getInstance();

        $this->assertTrue($form->enabled);
        $this->assertSame(self::TENANT_GUID, $form->tenantId);
        $this->assertSame(self::CLIENT_ID, $form->clientId);
        $this->assertEmpty($form->clientSecret);
        $this->assertTrue($form->hasClientSecret());
        $this->assertSame('s3cret', $form->getStoredClientSecret());
    }

    public function testEmptySecretKeepsStoredSecret(): void
    {
        $this->assertTrue($this->enabledForm()->saveSettings());

        $form = ConfigureForm::getInstance();
        $form->title = 'Contoso';
        $this->assertTrue($form->validate(), print_r($form->getErrors(), true));
        $this->assertTrue($form->saveSettings());

        $reloaded = ConfigureForm::getInstance();
        $this->assertSame('s3cret', $reloaded->getStoredClientSecret());
        $this->assertSame('Contoso', $reloaded->title);
    }

    public function testNewSecretReplacesStoredSecret(): void
    {
        $this->assertTrue($this->enabledForm()->saveSettings());

        $form = ConfigureForm::getInstance();
        $form->clientSecret = 'n3w';
        $this->assertTrue($form->saveSettings());

        $this->assertSame('n3w', ConfigureForm::getInstance()->getStoredClientSecret());
    }

    public function testOptionsAreSavedAndDefaultToOff(): void
    {
        $defaults = ConfigureForm::getInstance();
        $this->assertFalse($defaults->allowRegistration);
        $this->assertFalse($defaults->singleLogout);
        $this->assertFalse($defaults->forceEntraAuth);

        $form = $this->enabledForm(['allowRegistration' => true, 'singleLogout' => true, 'forceEntraAuth' => true]);
        $this->assertTrue($form->saveSettings());

        $reloaded = ConfigureForm::getInstance();
        $this->assertTrue($reloaded->allowRegistration);
        $this->assertTrue($reloaded->singleLogout);
        $this->assertTrue($reloaded->forceEntraAuth);
    }

    public function testRedirectUriPointsToEntraAuthRoute(): void
    {
        $form = ConfigureForm::getInstance();

        $this->assertStringContainsString('entra', $form->redirectUri);
        $this->assertStringStartsWith('http', $form->redirectUri);
    }

    private function enabledForm(array $values = []): ConfigureForm
    {
        $form = new ConfigureForm();
        $form->loadSettings();
        $form->enabled = true;
        $form->tenantId = self::TENANT_GUID;
        $form->clientId = self::CLIENT_ID;
        $form->clientSecret = 's3cret';
        foreach ($values as $name => $value) {
            $form->$name = $value;
        }

        return $form;
    }
}
