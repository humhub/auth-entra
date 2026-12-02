<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\tests\codeception\unit;

use humhub\modules\authEntra\authclient\EntraAuth;
use humhub\modules\authEntra\models\ConfigureForm;
use humhub\modules\user\authclient\Collection;
use humhub\modules\user\Module as UserModule;
use tests\codeception\_support\HumHubDbTestCase;
use Yii;

class EventsTest extends HumHubDbTestCase
{
    private const TENANT = '72f988bf-86f1-41af-91ab-2d7cd011db47';

    private array $allowUserRegistrationFromAuthClientIds;

    protected function setUp(): void
    {
        parent::setUp();
        Yii::$app->getModule('auth-entra')->settings->deleteAll();
        $this->allowUserRegistrationFromAuthClientIds = $this->userModule()->allowUserRegistrationFromAuthClientIds;
    }

    protected function tearDown(): void
    {
        $this->userModule()->allowUserRegistrationFromAuthClientIds = $this->allowUserRegistrationFromAuthClientIds;
        parent::tearDown();
    }

    public function testClientIsNotRegisteredWhenDisabled(): void
    {
        $this->saveSettings(['enabled' => false]);

        $this->assertFalse($this->initCollection()->hasClient(EntraAuth::ID));
    }

    public function testClientIsRegisteredWhenEnabled(): void
    {
        $this->saveSettings(['title' => 'Contoso', 'singleLogout' => true]);

        $collection = $this->initCollection();
        $this->assertTrue($collection->hasClient(EntraAuth::ID));

        /** @var EntraAuth $client */
        $client = $collection->getClient(EntraAuth::ID);
        $this->assertInstanceOf(EntraAuth::class, $client);
        $this->assertSame(self::TENANT, $client->tenantId);
        $this->assertSame('client', $client->clientId);
        $this->assertSame('secret', $client->clientSecret);
        $this->assertSame('Contoso', $client->getTitle());
        $this->assertTrue($client->singleLogout);
    }

    public function testDefaultTitleWhenNoneConfigured(): void
    {
        $this->saveSettings();

        $this->assertSame(EntraAuth::DEFAULT_TITLE, $this->initCollection()->getClient(EntraAuth::ID)->getTitle());
    }

    public function testRegistrationIsAllowedWhenEnabled(): void
    {
        $this->saveSettings(['allowRegistration' => true]);

        $this->initCollection();
        $this->initCollection();

        $this->assertSame(
            1,
            count(array_keys($this->userModule()->allowUserRegistrationFromAuthClientIds, EntraAuth::ID, true)),
        );
    }

    public function testRegistrationIsNotAllowedByDefault(): void
    {
        $this->saveSettings();

        $this->initCollection();

        $this->assertNotContains(EntraAuth::ID, $this->userModule()->allowUserRegistrationFromAuthClientIds);
    }

    private function saveSettings(array $values = []): void
    {
        $form = new ConfigureForm();
        $form->loadSettings();
        $form->enabled = true;
        $form->tenantId = self::TENANT;
        $form->clientId = 'client';
        $form->clientSecret = 'secret';
        foreach ($values as $name => $value) {
            $form->$name = $value;
        }
        $this->assertTrue($form->saveSettings());
    }

    private function initCollection(): Collection
    {
        $collection = new Collection();
        $collection->setClients([]);

        return $collection;
    }

    private function userModule(): UserModule
    {
        /** @var UserModule $module */
        $module = Yii::$app->getModule('user');

        return $module;
    }
}
