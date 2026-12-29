<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\Security;

use Contao\BackendUser;
use Contao\FrontendUser;
use Contao\Message;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Sritterkh\ContaoOidcAuthentication\Configuration\Context;
use Sritterkh\ContaoOidcAuthentication\Provisioning\UserProvisioner;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Restricts Contao's password login per context: "allowed" (default), "unlinked" (only accounts without a linked
 * identity) or "disabled". Passkeys and the login through OpenID Connect are not affected. Members see the refusal in
 * the content element "OpenID Connect login", backend users on the login page.
 *
 * The emergency login lifts the restriction, e.g. while the provider is unavailable; it is meant to be switched on
 * for a short time through an environment variable, and every password login is logged while it is on.
 */
final readonly class PasswordLoginPolicy
{
    public const string ALLOWED = 'allowed';
    public const string UNLINKED = 'unlinked';
    public const string DISABLED = 'disabled';

    public const string MESSAGE = 'Please sign in with your login provider.';

    /**
     * @param array<string, string> $policies policy by context ("frontend", "backend")
     */
    public function __construct(
        private Connection $connection,
        private LoggerInterface $logger,
        private array $policies = [],
        private bool $emergencyLogin = false,
        private ?TranslatorInterface $translator = null,
    ) {}

    /**
     * The backend login page shows a generic message for every failure; the refusal is explained next to it.
     */
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $exception = $event->getException();
        if ($exception instanceof CustomUserMessageAccountStatusException && $exception->getMessageKey() === self::MESSAGE && $event->getFirewallName() === 'contao_backend') {
            Message::addInfo($this->translator?->trans(self::MESSAGE, [], 'security') ?? self::MESSAGE);
        }
    }

    public function __invoke(CheckPassportEvent $event): void
    {
        $passport = $event->getPassport();
        if (!$passport->hasBadge(PasswordCredentials::class)) {
            return;
        }
        $user = $passport->getUser();
        $context = match (true) {
            $user instanceof BackendUser => Context::Backend,
            $user instanceof FrontendUser => Context::Frontend,
            default => null,
        };
        if ($context === null) {
            return;
        }
        $policy = $this->policies[$context->value] ?? self::ALLOWED;
        if ($policy === self::ALLOWED || ($policy === self::UNLINKED && !$this->isLinked($context, $user))) {
            return;
        }
        if ($this->emergencyLogin) {
            $this->logger->warning('Password login of {context} account "{user}" through the emergency login.', ['context' => $context->value, 'user' => $user->getUserIdentifier()]);

            return;
        }

        throw new CustomUserMessageAccountStatusException(self::MESSAGE);
    }

    private function isLinked(Context $context, BackendUser|FrontendUser $user): bool
    {
        $id = $user->id;

        return is_numeric($id) && $this->connection->fetchOne(
            'SELECT id FROM ' . UserProvisioner::IDENTITIES . ' WHERE context = ? AND user_id = ? LIMIT 1',
            [$context->value, (int) $id],
        ) !== false;
    }
}
