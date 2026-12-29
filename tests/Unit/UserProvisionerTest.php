<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\Tests\Unit;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sritterkh\ContaoOidcAuthentication\Configuration\Context;
use Sritterkh\ContaoOidcAuthentication\Configuration\ContextOptions;
use Sritterkh\ContaoOidcAuthentication\Provisioning\ProvisioningException;
use Sritterkh\ContaoOidcAuthentication\Provisioning\UserProvisioner;
use Sritterkh\IntegrationKit\Claims\ClaimSet;
use Sritterkh\OAuth\Exception\ConfigurationException;
use Sritterkh\OAuthTestKit\Clock\FrozenClock;

#[CoversClass(UserProvisioner::class)]
#[CoversClass(ContextOptions::class)]
#[CoversClass(ProvisioningException::class)]
#[CoversClass(Context::class)]
final class UserProvisionerTest extends TestCase
{
    private Connection $db;
    private UserProvisioner $provisioner;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        foreach (['tl_member' => 'firstname TEXT DEFAULT \'\', lastname TEXT DEFAULT \'\', city TEXT DEFAULT \'\', login TEXT DEFAULT \'\'', 'tl_user' => 'name TEXT DEFAULT \'\', admin INTEGER DEFAULT 0'] as $table => $columns) {
            $this->db->executeStatement("CREATE TABLE $table (id INTEGER PRIMARY KEY AUTOINCREMENT, tstamp INTEGER DEFAULT 0, dateAdded INTEGER DEFAULT 0, username TEXT, password TEXT DEFAULT '', email TEXT DEFAULT '', \"groups\" BLOB, disable TEXT DEFAULT '', $columns)");
        }
        $this->db->executeStatement('CREATE TABLE tl_oidcauthentication_identity (id INTEGER PRIMARY KEY AUTOINCREMENT, tstamp INTEGER, context TEXT, provider TEXT, issuer TEXT, subject TEXT, user_id INTEGER, last_login INTEGER, UNIQUE (context, issuer, subject))');
        $this->provisioner = new UserProvisioner($this->db, new FrozenClock(new DateTimeImmutable('2026-12-29 12:00:00')), new NullLogger());
    }

    #[Test]
    public function aFirstLoginCreatesTheMemberWithGroupsAndFields(): void
    {
        $options = $this->frontend(['groups' => [1], 'group_mapping' => [['claim' => 'access_token:realm_access.roles', 'value' => 'premium', 'group' => 3]], 'fields' => ['firstname' => 'given_name', 'email' => 'email', 'city' => 'userinfo:locality']]);

        $username = $this->provisioner->provision('kc', 'https://op.test', 'alice', $this->alice(), $options);

        self::assertSame('alice', $username);
        $member = $this->db->fetchAssociative('SELECT * FROM tl_member');
        self::assertIsArray($member);
        self::assertSame(['Alice', 'alice@example.org', 'Berlin', 1], [$member['firstname'], $member['email'], $member['city'], self::number($member['login'])]);
        self::assertSame(['1', '3'], self::storedGroups($member));
        self::assertIsString($member['password']);
        self::assertNotNull(password_get_info($member['password'])['algo']);
        self::assertSame(1, $this->rows('SELECT COUNT(*) FROM tl_oidcauthentication_identity WHERE context = ? AND subject = ?', ['frontend', 'alice']));
    }

    #[Test]
    public function laterLoginsUpdateTheLinkedAccountAndSynchroniseGroups(): void
    {
        $options = $this->frontend(['groups' => [1], 'group_mapping' => [['claim' => 'access_token:realm_access.roles', 'value' => 'premium', 'group' => 3]], 'group_sync' => 'sync']);
        $this->provisioner->provision('kc', 'https://op.test', 'alice', $this->alice(), $options);
        $this->db->executeStatement('UPDATE tl_member SET "groups" = ?', [serialize(['1', '3', '7'])]);

        $claims = new ClaimSet(['preferred_username' => 'alice', 'given_name' => 'Alicia', 'email' => 'alice@example.org', 'email_verified' => true], ['access_token' => ['realm_access' => ['roles' => []]]]);
        self::assertSame('alice', $this->provisioner->provision('kc', 'https://op.test', 'alice', $claims, $options));

        $member = $this->db->fetchAssociative('SELECT * FROM tl_member');
        self::assertIsArray($member);
        self::assertSame('Alicia', $member['firstname']);
        self::assertSame(['1', '7'], self::storedGroups($member), 'the mapped group is removed, manual ones stay');
        self::assertSame(1, $this->rows('SELECT COUNT(*) FROM tl_member'));
    }

    #[Test]
    public function accessConditionsAndDisabledContextsRefuseLogins(): void
    {
        $this->assertRefused(ProvisioningException::ACCESS_DENIED, $this->frontend(['access' => ['rules' => [['claim' => 'access_token:realm_access.roles', 'value' => 'staff']]]]));
        $this->assertRefused(ProvisioningException::NOT_ENABLED, ContextOptions::fromArray(Context::Frontend, ['enabled' => false], 'frontend'));
        $this->assertRefused(ProvisioningException::NOT_LINKED, $this->frontend(['create' => false]));
        self::assertSame(0, $this->rows('SELECT COUNT(*) FROM tl_member'));
    }

    #[Test]
    public function verifiedEmailAddressesLinkExistingAccountsIfEnabled(): void
    {
        $this->db->insert('tl_member', ['username' => 'existing', 'email' => 'alice@example.org']);

        self::assertSame('existing', $this->provisioner->provision('kc', 'https://op.test', 'alice', $this->alice(), $this->frontend(['create' => false, 'link_by_verified_email' => true])));

        $unverified = new ClaimSet(['email' => 'alice@example.org', 'email_verified' => false]);
        $this->assertRefused(ProvisioningException::NOT_LINKED, $this->frontend(['create' => false, 'link_by_verified_email' => true]), $unverified, 'bob');
    }

    #[Test]
    public function backendUsersAreNeverAdministratorsAndGetUniqueUsernames(): void
    {
        $this->db->insert('tl_user', ['username' => 'alice', 'name' => 'Another Alice']);
        $options = ContextOptions::fromArray(Context::Backend, ['enabled' => true, 'create' => true, 'groups' => [2]], 'backend');

        self::assertSame('alice-2', $this->provisioner->provision('kc', 'https://op.test', 'alice', $this->alice(), $options));

        $user = $this->db->fetchAssociative('SELECT * FROM tl_user WHERE username = ?', ['alice-2']);
        self::assertIsArray($user);
        self::assertSame([0, 'Alice Example', ['2']], [self::number($user['admin']), $user['name'], self::storedGroups($user)]);
    }

    #[Test]
    public function deletedAccountsAreProvisionedAgain(): void
    {
        $options = $this->frontend();
        $this->provisioner->provision('kc', 'https://op.test', 'alice', $this->alice(), $options);
        $this->db->executeStatement('DELETE FROM tl_member');

        $this->provisioner->provision('kc', 'https://op.test', 'alice', $this->alice(), $options);

        self::assertSame(1, $this->rows('SELECT COUNT(*) FROM tl_member'));
        self::assertSame(1, $this->rows('SELECT COUNT(*) FROM tl_oidcauthentication_identity'));
    }

    #[Test]
    public function privilegedFieldsCannotBeMapped(): void
    {
        $this->expectException(ConfigurationException::class);
        ContextOptions::fromArray(Context::Backend, ['fields' => ['admin' => 'is_admin']], 'backend');
    }

    #[Test]
    public function claimReferencesOfEnabledContextsAreReported(): void
    {
        $options = $this->frontend(['access' => ['rules' => [['claim' => 'access_token:roles', 'value' => 'x']]]]);

        self::assertContains('access_token:roles', $options->claimReferences());
        self::assertSame([], ContextOptions::fromArray(Context::Backend, [], 'backend')->claimReferences());
    }

    /**
     * @param array<string, mixed> $config
     */
    private function frontend(array $config = []): ContextOptions
    {
        return ContextOptions::fromArray(Context::Frontend, ['enabled' => true] + $config, 'frontend');
    }

    private function alice(): ClaimSet
    {
        return new ClaimSet(
            ['preferred_username' => 'alice', 'given_name' => 'Alice', 'family_name' => 'Example', 'name' => 'Alice Example', 'email' => 'alice@example.org', 'email_verified' => true],
            ['access_token' => ['realm_access' => ['roles' => ['premium']]], 'userinfo' => ['locality' => 'Berlin']],
        );
    }

    private function assertRefused(string $reason, ContextOptions $options, ?ClaimSet $claims = null, string $subject = 'alice'): void
    {
        try {
            $this->provisioner->provision('kc', 'https://op.test', $subject, $claims ?? $this->alice(), $options);
            self::fail('The login was not refused.');
        } catch (ProvisioningException $exception) {
            self::assertSame($reason, $exception->reason);
            self::assertNotSame('', $exception->userMessage());
        }
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return mixed the unserialized groups
     */
    private static function storedGroups(array $row): mixed
    {
        self::assertIsString($row['groups']);

        return unserialize($row['groups']);
    }

    /**
     * @param list<string> $parameters
     */
    private function rows(string $query, array $parameters = []): int
    {
        $count = $this->db->fetchOne($query, $parameters);
        self::assertIsNumeric($count);

        return (int) $count;
    }

    private static function number(mixed $value): int
    {
        self::assertIsNumeric($value);

        return (int) $value;
    }
}
