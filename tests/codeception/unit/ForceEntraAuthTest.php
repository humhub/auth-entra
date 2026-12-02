<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\tests\codeception\unit;

use humhub\modules\authEntra\Events;
use humhub\modules\authEntra\models\ConfigureForm;
use humhub\modules\user\controllers\AuthController;
use humhub\modules\user\controllers\RegistrationController;
use humhub\modules\user\services\LinkRegistrationService;
use tests\codeception\_support\HumHubDbTestCase;
use Yii;
use yii\base\Action;
use yii\base\ActionEvent;
use yii\web\Response;

class ForceEntraAuthTest extends HumHubDbTestCase
{
    private ?string $requestMethod = null;

    protected function setUp(): void
    {
        parent::setUp();
        Yii::$app->getModule('auth-entra')->settings->deleteAll();
        $this->requestMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        Yii::$app->request->setQueryParams([]);
        Yii::$app->set('response', new Response());
    }

    protected function tearDown(): void
    {
        if ($this->requestMethod === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->requestMethod;
        }
        parent::tearDown();
    }

    public function testLoginPageRedirectsToEntra(): void
    {
        $this->saveSettings(['forceEntraAuth' => true]);

        $event = $this->authEvent('login');
        Events::onAuthControllerBeforeAction($event);

        $this->assertFalse($event->isValid);
        $this->assertRedirectedToEntra();
    }

    public function testLoginPageWithBypassParameterIsShown(): void
    {
        $this->saveSettings(['forceEntraAuth' => true]);
        Yii::$app->request->setQueryParams(['noEntra' => '1']);

        $event = $this->authEvent('login');
        Events::onAuthControllerBeforeAction($event);

        $this->assertTrue($event->isValid);
        $this->assertNotRedirected();
    }

    public function testLoginPageIsShownByDefault(): void
    {
        $this->saveSettings();

        $event = $this->authEvent('login');
        Events::onAuthControllerBeforeAction($event);

        $this->assertTrue($event->isValid);
        $this->assertNotRedirected();
    }

    public function testLoginPageIsShownWhenModuleIsNotConfigured(): void
    {
        $this->saveSettings(['forceEntraAuth' => true, 'enabled' => false]);

        $event = $this->authEvent('login');
        Events::onAuthControllerBeforeAction($event);

        $this->assertTrue($event->isValid);
    }

    public function testLoginFormSubmissionIsNotRedirected(): void
    {
        $this->saveSettings(['forceEntraAuth' => true]);
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $event = $this->authEvent('login');
        Events::onAuthControllerBeforeAction($event);

        $this->assertTrue($event->isValid);
    }

    public function testSignedInUserIsNotRedirected(): void
    {
        $this->saveSettings(['forceEntraAuth' => true]);
        $this->becomeUser('User1');

        $event = $this->authEvent('login');
        Events::onAuthControllerBeforeAction($event);

        $this->assertTrue($event->isValid);
    }

    public function testOtherAuthActionsAreNotRedirected(): void
    {
        $this->saveSettings(['forceEntraAuth' => true]);

        $event = $this->authEvent('external');
        Events::onAuthControllerBeforeAction($event);

        $this->assertTrue($event->isValid);
    }

    public function testInvitationByEmailRedirectsToEntra(): void
    {
        $this->saveSettings(['forceEntraAuth' => true]);
        Yii::$app->request->setQueryParams(['token' => 'invite-token']);

        $event = $this->registrationEvent('index');
        Events::onRegistrationControllerBeforeAction($event);

        $this->assertFalse($event->isValid);
        $this->assertRedirectedToEntra();
    }

    public function testRegistrationWithoutTokenIsNotRedirected(): void
    {
        $this->saveSettings(['forceEntraAuth' => true]);

        $event = $this->registrationEvent('index');
        Events::onRegistrationControllerBeforeAction($event);

        $this->assertTrue($event->isValid);
    }

    public function testInvitationByLinkKeepsTokenAndRedirectsToEntra(): void
    {
        $this->saveSettings(['forceEntraAuth' => true]);
        Yii::$app->getModule('user')->settings->set(LinkRegistrationService::SETTING_VAR_ENABLED, true);
        $token = (new LinkRegistrationService())->setNewToken();
        Yii::$app->request->setQueryParams(['token' => $token]);

        $event = $this->registrationEvent('by-link');
        Events::onRegistrationControllerBeforeAction($event);

        $this->assertFalse($event->isValid);
        $this->assertRedirectedToEntra();
        $this->assertSame($token, Yii::$app->session->get(LinkRegistrationService::class . '::token'));
    }

    public function testInvalidInvitationLinkIsLeftToCore(): void
    {
        $this->saveSettings(['forceEntraAuth' => true]);
        Yii::$app->request->setQueryParams(['token' => 'wrong-token']);

        $event = $this->registrationEvent('by-link');
        Events::onRegistrationControllerBeforeAction($event);

        $this->assertTrue($event->isValid);
    }

    private function saveSettings(array $values = []): void
    {
        $form = new ConfigureForm();
        $form->loadSettings();
        $form->enabled = true;
        $form->tenantId = '72f988bf-86f1-41af-91ab-2d7cd011db47';
        $form->clientId = 'client';
        $form->clientSecret = 'secret';
        foreach ($values as $name => $value) {
            $form->$name = $value;
        }
        $this->assertTrue($form->saveSettings());
    }

    private function authEvent(string $actionId): ActionEvent
    {
        return new ActionEvent(new Action($actionId, new AuthController('auth', Yii::$app->getModule('user'))));
    }

    private function registrationEvent(string $actionId): ActionEvent
    {
        return new ActionEvent(new Action($actionId, new RegistrationController('registration', Yii::$app->getModule('user'))));
    }

    private function assertRedirectedToEntra(): void
    {
        $location = (string)Yii::$app->response->getHeaders()->get('location');
        $this->assertStringContainsString('entra', $location);
        $this->assertStringContainsString('auth', $location);
    }

    private function assertNotRedirected(): void
    {
        $this->assertNull(Yii::$app->response->getHeaders()->get('location'));
    }
}
