<?php

declare(strict_types=1);

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2026 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\authEntra\tests\codeception\unit;

use humhub\modules\authEntra\authclient\EntraAuth;
use humhub\modules\authEntra\services\EmailLinkService;
use humhub\modules\user\models\Auth;
use humhub\modules\user\models\User;
use humhub\modules\user\source\GenericUserSource;
use tests\codeception\_support\HumHubDbTestCase;
use Yii;

class EmailLinkServiceTest extends HumHubDbTestCase
{
    private const OID = '00aa00aa-bb11-cc22-dd33-44ee44ee44ee';
    private const OTHER_OID = '99ff99ff-ee88-dd77-cc66-55bb55bb55bb';
    private const USER1_ID = 2;
    private const USER2_ID = 3;

    protected function setUp(): void
    {
        parent::setUp();
        // `user_auth` is not part of the default fixtures
        Auth::deleteAll(['source' => EntraAuth::ID]);
    }

    protected function tearDown(): void
    {
        Auth::deleteAll(['source' => EntraAuth::ID]);
        User::updateAll(['user_source' => 'local'], ['user_source' => 'restricted']);
        parent::tearDown();
    }

    public function testLinksExistingUserByEmail(): void
    {
        $user = (new EmailLinkService())->link($this->client(['email' => 'user1@example.com']));

        $this->assertNotNull($user);
        $this->assertSame(self::USER1_ID, $user->id);
        $this->assertSame([self::OID], $this->linkedOids(self::USER1_ID));
    }

    public function testAlreadyLinkedOidIsNotRelinked(): void
    {
        $this->addLink(self::USER2_ID, self::OID);

        $this->assertNull((new EmailLinkService())->link($this->client(['email' => 'user1@example.com'])));
        $this->assertSame([], $this->linkedOids(self::USER1_ID));
        $this->assertSame([self::OID], $this->linkedOids(self::USER2_ID));
    }

    public function testWithoutEmailNothingIsLinked(): void
    {
        $this->assertNull((new EmailLinkService())->link($this->client([])));
        $this->assertSame(0, $this->countEntraLinks());
    }

    public function testWithoutIdNothingIsLinked(): void
    {
        $this->assertNull((new EmailLinkService())->link($this->client(['email' => 'user1@example.com'], null)));
        $this->assertSame(0, $this->countEntraLinks());
    }

    public function testUnknownEmailIsNotLinked(): void
    {
        $this->assertNull((new EmailLinkService())->link($this->client(['email' => 'nobody@example.com'])));
        $this->assertSame(0, $this->countEntraLinks());
    }

    public function testEmailInOtherCaseIsLinked(): void
    {
        $user = (new EmailLinkService())->link($this->client(['email' => 'User1@Example.COM']));

        $this->assertSame(self::USER1_ID, $user?->id);
        $this->assertSame([self::OID], $this->linkedOids(self::USER1_ID));
    }

    /**
     * The database collation treats the addresses as equal, but they may belong to different people.
     */
    public function testLookalikeEmailIsNotLinked(): void
    {
        $this->assertNull((new EmailLinkService())->link($this->client(['email' => 'user1@exämple.com'])));
        $this->assertNull((new EmailLinkService())->link($this->client(['email' => 'üser1@example.com'])));
        $this->assertSame(0, $this->countEntraLinks());
    }

    public function testUserSourceNotAllowingTheClientIsNotLinked(): void
    {
        $this->assignUserSource(self::USER1_ID, ['allowedAuthClientIds' => ['other']]);

        $this->assertNull((new EmailLinkService())->link($this->client(['email' => 'user1@example.com'])));
        $this->assertSame([], $this->linkedOids(self::USER1_ID));
    }

    /**
     * Like SCIM-provisioned users: the source disallows the core email
     * auto-link, but explicitly allows this auth client.
     */
    public function testUserSourceWithoutEmailAutoLinkButAllowingTheClientIsLinked(): void
    {
        $this->assignUserSource(self::USER1_ID, ['allowedAuthClientIds' => [EntraAuth::ID], 'emailAutoLink' => false]);

        $user = (new EmailLinkService())->link($this->client(['email' => 'user1@example.com']));

        $this->assertSame(self::USER1_ID, $user?->id);
        $this->assertSame([self::OID], $this->linkedOids(self::USER1_ID));
    }

    /**
     * A signed-in user connecting the account under "Connected accounts" is
     * linked by core to themselves, never by email to another user.
     */
    public function testNothingIsLinkedForSignedInUser(): void
    {
        $this->becomeUser('User2');

        $this->assertNull((new EmailLinkService())->link($this->client(['email' => 'user1@example.com'])));
        $this->assertSame(0, $this->countEntraLinks());
    }

    /**
     * Spec §7: a recreated Entra account (new oid) is linked again by email.
     */
    public function testSecondOidWithSameEmailIsLinkedAdditionally(): void
    {
        $this->addLink(self::USER1_ID, self::OTHER_OID);

        $user = (new EmailLinkService())->link($this->client(['email' => 'user1@example.com']));

        $this->assertSame(self::USER1_ID, $user?->id);
        $this->assertEqualsCanonicalizing([self::OID, self::OTHER_OID], $this->linkedOids(self::USER1_ID));
    }

    private function client(array $attributes, ?string $oid = self::OID): EntraAuth
    {
        $client = new EntraAuth([
            'id' => EntraAuth::ID,
            'tenantId' => '72f988bf-86f1-41af-91ab-2d7cd011db47',
            'clientId' => 'client',
            'clientSecret' => 'secret',
        ]);
        if ($oid !== null) {
            $attributes['id'] = $oid;
        }
        $client->setUserAttributes($attributes);

        return $client;
    }

    private function addLink(int $userId, string $oid): void
    {
        $auth = new Auth(['user_id' => $userId, 'source' => EntraAuth::ID, 'source_id' => $oid]);
        $this->assertTrue($auth->save());
    }

    private function linkedOids(int $userId): array
    {
        return Auth::find()
            ->select('source_id')
            ->where(['user_id' => $userId, 'source' => EntraAuth::ID])
            ->column();
    }

    private function countEntraLinks(): int
    {
        return (int)Auth::find()->where(['source' => EntraAuth::ID])->count();
    }

    private function assignUserSource(int $userId, array $config): void
    {
        Yii::$app->userSourceCollection->setUserSource('restricted', array_merge([
            'class' => GenericUserSource::class,
            'id' => 'restricted',
        ], $config));

        User::findOne(['id' => $userId])->updateAttributes(['user_source' => 'restricted']);
    }
}
