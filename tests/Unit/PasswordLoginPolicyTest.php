<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\Tests\Unit;

use Contao\BackendUser;
use Contao\FrontendUser;
use Contao\User;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use ReflectionClass;
use Sritterkh\ContaoOidcAuthentication\Security\PasswordLoginPolicy;
use Stringable;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

#[CoversClass(PasswordLoginPolicy::class)]
final class PasswordLoginPolicyTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'sqlite3', 'memory' => true]);
        $this->db->executeStatement('CREATE TABLE tl_oidcauthentication_identity (id INTEGER PRIMARY KEY AUTOINCREMENT, context TEXT, issuer TEXT, subject TEXT, user_id INTEGER)');
        $this->db->insert('tl_oidcauthentication_identity', ['context' => 'backend', 'issuer' => 'https://op.test', 'subject' => 'alice', 'user_id' => 1]);
        $this->db->insert('tl_oidcauthentication_identity', ['context' => 'frontend', 'issuer' => 'https://op.test', 'subject' => 'bob', 'user_id' => 2]);
    }

    #[Test]
    public function passwordLoginsAreAllowedByDefault(): void
    {
        $policy = new PasswordLoginPolicy($this->db, new NullLogger());

        $policy($this->event(self::user(BackendUser::class, 1)));
        $policy($this->event(self::user(FrontendUser::class, 2)));
        $this->addToAssertionCount(2);
    }

    #[Test]
    public function unlinkedAllowsOnlyAccountsWithoutIdentity(): void
    {
        $policy = new PasswordLoginPolicy($this->db, new NullLogger(), ['backend' => PasswordLoginPolicy::UNLINKED]);

        $policy($this->event(self::user(BackendUser::class, 3)));
        // user 2 is linked as a member, not as a backend user
        $policy($this->event(self::user(BackendUser::class, 2)));
        $this->expectException(CustomUserMessageAccountStatusException::class);
        $this->expectExceptionMessage(PasswordLoginPolicy::MESSAGE);
        $policy($this->event(self::user(BackendUser::class, 1)));
    }

    #[Test]
    public function disabledRefusesEveryPasswordLoginOfTheContext(): void
    {
        $policy = new PasswordLoginPolicy($this->db, new NullLogger(), ['frontend' => PasswordLoginPolicy::DISABLED]);

        $policy($this->event(self::user(BackendUser::class, 3)));
        $this->expectException(CustomUserMessageAccountStatusException::class);
        $policy($this->event(self::user(FrontendUser::class, 9)));
    }

    #[Test]
    public function loginsWithoutPasswordAreNotAffected(): void
    {
        $policy = new PasswordLoginPolicy($this->db, new NullLogger(), ['frontend' => PasswordLoginPolicy::DISABLED, 'backend' => PasswordLoginPolicy::DISABLED]);
        $user = self::user(BackendUser::class, 1);

        $policy(new CheckPassportEvent(self::createStub(AuthenticatorInterface::class), new SelfValidatingPassport(new UserBadge('alice', static fn(): User => $user))));
        $this->addToAssertionCount(1);
    }

    #[Test]
    public function theEmergencyLoginLiftsTheRestrictionAndIsLogged(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $warnings = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->warnings[] = (\is_string($level) ? $level : '') . ': ' . strtr((string) $message, ['{context}' => \is_string($context['context'] ?? null) ? $context['context'] : '']);
            }
        };
        $policy = new PasswordLoginPolicy($this->db, $logger, ['backend' => PasswordLoginPolicy::DISABLED], true);

        $policy($this->event(self::user(BackendUser::class, 1)));

        self::assertCount(1, $logger->warnings);
        self::assertStringStartsWith('warning: Password login of backend account', $logger->warnings[0]);
    }

    private function event(User $user): CheckPassportEvent
    {
        return new CheckPassportEvent(
            self::createStub(AuthenticatorInterface::class),
            new Passport(new UserBadge('user' . (string) $user->id, static fn(): User => $user), new PasswordCredentials('secret')),
        );
    }

    /**
     * @param class-string<BackendUser|FrontendUser> $class
     */
    private static function user(string $class, int $id): User
    {
        $user = new ReflectionClass($class)->newInstanceWithoutConstructor();
        $user->id = $id;
        $user->username = 'user' . $id;

        return $user;
    }
}
