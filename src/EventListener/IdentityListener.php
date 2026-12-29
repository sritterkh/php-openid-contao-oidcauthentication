<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\EventListener;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Doctrine\DBAL\Connection;
use Sritterkh\ContaoOidcAuthentication\Configuration\Context;
use Sritterkh\ContaoOidcAuthentication\Provisioning\UserProvisioner;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The backend module of the linked identities: names of the accounts in the list, and links removed with their
 * account.
 */
final readonly class IdentityListener
{
    public function __construct(
        private Connection $connection,
        private TranslatorInterface $translator,
    ) {}

    /**
     * @param array<string, mixed> $row
     * @param list<string>         $columns the columns of list.label.fields
     *
     * @return list<string>
     */
    #[AsCallback(table: UserProvisioner::IDENTITIES, target: 'list.label.label')]
    public function label(array $row, string $label, DataContainer $dc, array $columns): array
    {
        $context = Context::tryFrom(\is_string($row['context'] ?? null) ? $row['context'] : '');
        $userId = $row['user_id'] ?? null;
        if ($context !== null && is_numeric($userId)) {
            $columns[0] = $this->account($context, (int) $userId)
                ?? $this->translator->trans('tl_oidcauthentication_identity.deleted', [(int) $userId], 'contao_tl_oidcauthentication_identity');
        }

        return $columns;
    }

    #[AsCallback(table: 'tl_member', target: 'config.ondelete')]
    public function memberDeleted(DataContainer $dc): void
    {
        $this->unlink(Context::Frontend, $dc);
    }

    #[AsCallback(table: 'tl_user', target: 'config.ondelete')]
    public function userDeleted(DataContainer $dc): void
    {
        $this->unlink(Context::Backend, $dc);
    }

    private function unlink(Context $context, DataContainer $dc): void
    {
        if ($dc->id !== null && is_numeric($dc->id)) {
            $this->connection->delete(UserProvisioner::IDENTITIES, ['context' => $context->value, 'user_id' => (int) $dc->id]);
        }
    }

    private function account(Context $context, int $id): ?string
    {
        $columns = $context === Context::Frontend ? 'username, firstname, lastname' : 'username, name';
        $row = $this->connection->fetchAssociative('SELECT ' . $columns . ' FROM ' . $context->table() . ' WHERE id = ?', [$id]);
        if ($row === false) {
            return null;
        }
        $name = $context === Context::Frontend
            ? trim((\is_string($row['firstname'] ?? null) ? $row['firstname'] : '') . ' ' . (\is_string($row['lastname'] ?? null) ? $row['lastname'] : ''))
            : (\is_string($row['name'] ?? null) ? $row['name'] : '');
        $username = \is_string($row['username'] ?? null) ? $row['username'] : '';

        return $name !== '' && $username !== '' ? \sprintf('%s (%s)', $name, $username) : ($name !== '' ? $name : $username);
    }
}
