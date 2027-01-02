<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\Provisioning;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\ContaoOidcAuthentication\Configuration\Context;
use Sritterkh\ContaoOidcAuthentication\Configuration\ContextOptions;
use Sritterkh\IntegrationKit\Claims\ClaimSet;

/**
 * Finds, links, creates and updates the member (tl_member) or backend user (tl_user) of a login.
 *
 * Order: linked identity → (optional) account with the same verified e-mail address → new account, if the provider
 * creates accounts. Mapped fields and groups are updated at every login. Accounts created here never become
 * administrators; disabled or expired accounts are refused by Contao's user checker afterwards.
 */
final readonly class UserProvisioner
{
    public const string IDENTITIES = 'tl_oidcauthentication_identity';

    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return string the username to load the account by
     *
     * @throws ProvisioningException
     */
    public function provision(string $provider, string $issuer, string $subject, ClaimSet $claims, ContextOptions $options): string
    {
        $context = $options->context;
        if (!$options->enabled) {
            throw new ProvisioningException(ProvisioningException::NOT_ENABLED, \sprintf('Provider "%s" is not enabled for the %s.', $provider, $context->value));
        }
        // Checked at every login, before an account is looked up: linked accounts that no longer meet them are refused.
        if (!$options->access->allows($claims)) {
            throw new ProvisioningException(ProvisioningException::ACCESS_DENIED, 'The claims do not meet the access conditions.');
        }
        $now = $this->clock->now()->getTimestamp();

        $identity = $this->connection->fetchAssociative(
            'SELECT id, user_id FROM ' . self::IDENTITIES . ' WHERE context = ? AND issuer = ? AND subject = ?',
            [$context->value, $issuer, $subject],
        );
        if ($identity !== false) {
            $account = $this->account($context, self::int($identity, 'user_id'));
            if ($account !== null) {
                $this->connection->update(self::IDENTITIES, ['last_login' => $now, 'tstamp' => $now], ['id' => self::int($identity, 'id')]);

                return $this->update($account, $claims, $options, $now);
            }
            // The account was deleted: the identity is linked anew.
            $this->connection->delete(self::IDENTITIES, ['id' => self::int($identity, 'id')]);
        }

        $email = $claims->get('email_verified') === true ? self::email($claims->get('email')) : null;
        if ($options->linkByVerifiedEmail && $email !== null) {
            $rows = $this->connection->fetchAllAssociative('SELECT * FROM ' . $context->table() . ' WHERE email = ? LIMIT 2', [$email]);
            // Ambiguous addresses are never linked.
            if (\count($rows) === 1) {
                $this->link($context, $provider, $issuer, $subject, self::int($rows[0], 'id'), $now);
                $this->logger->info('Linked {context} account {id} to an identity of provider "{provider}" by verified e-mail address.', ['context' => $context->value, 'id' => self::int($rows[0], 'id'), 'provider' => $provider]);

                return $this->update($rows[0], $claims, $options, $now);
            }
        }

        if (!$options->create) {
            throw new ProvisioningException(ProvisioningException::NOT_LINKED, 'The identity is not linked to an account, and the provider does not create accounts.');
        }

        return $this->connection->transactional(function () use ($context, $provider, $issuer, $subject, $claims, $options, $now): string {
            $username = $this->uniqueUsername($context, self::usernameCandidate($claims, $options, $subject));
            $row = [
                'tstamp' => $now,
                'dateAdded' => $now,
                'username' => $username,
                // A random, never disclosed password: the account is used through OpenID Connect.
                'password' => password_hash(bin2hex(random_bytes(32)), \PASSWORD_DEFAULT),
                'groups' => serialize(\array_map(\strval(...), array_values(array_unique([...$options->groups, ...$options->mappedGroups($claims)])))),
            ] + $this->fields($claims, $options);
            // "admin" is left at its default (no administrator); Contao 5 stores flags as char(1), Contao 6 as TINYINT.
            if ($context === Context::Frontend) {
                $row['login'] = 1;
            } else {
                $row['name'] = \is_string($row['name'] ?? null) && $row['name'] !== '' ? $row['name'] : $username;
            }
            $this->insert($context->table(), $row);
            $id = (int) $this->connection->lastInsertId();
            $this->link($context, $provider, $issuer, $subject, $id, $now);
            $this->logger->info('Created {context} account {id} for an identity of provider "{provider}".', ['context' => $context->value, 'id' => $id, 'provider' => $provider]);

            return $username;
        });
    }

    /**
     * @param array<string, mixed> $account
     */
    private function update(array $account, ClaimSet $claims, ContextOptions $options, int $now): string
    {
        $changes = array_filter(
            $this->fields($claims, $options),
            static fn(string $value, string $field): bool => ($account[$field] ?? null) !== $value,
            \ARRAY_FILTER_USE_BOTH,
        );

        $current = self::groups($account['groups'] ?? null);
        $groups = $options->synchronizeGroups ? array_diff($current, $options->managedGroups()) : $current;
        $groups = array_values(array_unique([...$groups, ...$options->mappedGroups($claims)]));
        sort($groups);
        $sortedCurrent = $current;
        sort($sortedCurrent);
        if ($groups !== $sortedCurrent) {
            $changes['groups'] = serialize(\array_map(\strval(...), $groups));
        }

        if ($changes !== []) {
            $this->updateRow($options->context->table(), ['tstamp' => $now] + $changes, self::int($account, 'id'));
        }

        return \is_string($account['username'] ?? null) ? $account['username'] : '';
    }

    /**
     * Field values from claims; e-mail addresses only if the provider does not mark them as unverified.
     *
     * @return array<string, string>
     */
    private function fields(ClaimSet $claims, ContextOptions $options): array
    {
        $fields = [];
        foreach ($options->fields as $field => $reference) {
            $value = $claims->get($reference);
            if (!\is_scalar($value) || \is_bool($value) || (string) $value === '') {
                continue;
            }
            if ($field === 'email' && ($claims->get('email_verified') === false || self::email($value) === null)) {
                continue;
            }
            if ($field === 'website' && preg_match('#^https?://#i', (string) $value) !== 1) {
                continue;
            }
            $fields[$field] = mb_substr((string) $value, 0, $field === 'language' ? 5 : 255);
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function account(Context $context, int $id): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM ' . $context->table() . ' WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    private function link(Context $context, string $provider, string $issuer, string $subject, int $userId, int $now): void
    {
        $this->connection->insert(self::IDENTITIES, [
            'tstamp' => $now,
            'context' => $context->value,
            'provider' => $provider,
            'issuer' => $issuer,
            'subject' => $subject,
            'user_id' => $userId,
            'last_login' => $now,
        ]);
    }

    private function uniqueUsername(Context $context, string $candidate): string
    {
        $username = $candidate;
        for ($suffix = 2; $this->connection->fetchOne('SELECT id FROM ' . $context->table() . ' WHERE username = ?', [$username]) !== false; ++$suffix) {
            $username = mb_substr($candidate, 0, 60) . '-' . $suffix;
        }

        return $username;
    }

    private static function usernameCandidate(ClaimSet $claims, ContextOptions $options, string $subject): string
    {
        $candidate = $claims->get($options->usernameClaim) ?? $claims->get('preferred_username') ?? $claims->get('email');
        $candidate = \is_string($candidate) && $candidate !== '' ? $candidate : 'oidc-' . substr(hash('sha256', $subject), 0, 16);
        $candidate = mb_strtolower((string) preg_replace('/[^\p{L}\p{N}@._-]+/u', '', $candidate));

        return mb_substr($candidate !== '' ? $candidate : 'oidc-user', 0, 64);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function int(array $row, string $column): int
    {
        $value = $row[$column] ?? null;

        return is_numeric($value) ? (int) $value : 0;
    }

    private static function email(mixed $value): ?string
    {
        return \is_string($value) && filter_var($value, \FILTER_VALIDATE_EMAIL) !== false ? $value : null;
    }

    /**
     * @return list<int>
     */
    private static function groups(mixed $value): array
    {
        $groups = \is_string($value) && $value !== '' ? @unserialize($value, ['allowed_classes' => false]) : [];

        return \is_array($groups) ? array_values(array_filter(\array_map(\intval(...), array_filter($groups, is_numeric(...))), static fn(int $group): bool => $group > 0)) : [];
    }

    /**
     * @param array<string, int|string> $row
     */
    private function insert(string $table, array $row): void
    {
        $this->connection->insert($table, $this->quoted($row));
    }

    /**
     * @param array<string, int|string> $changes
     */
    private function updateRow(string $table, array $changes, int $id): void
    {
        $this->connection->update($table, $this->quoted($changes), ['id' => $id]);
    }

    /**
     * Column names quoted: "groups" is a reserved word in MySQL.
     *
     * @param array<string, int|string> $row
     *
     * @return array<string, int|string>
     */
    private function quoted(array $row): array
    {
        $platform = $this->connection->getDatabasePlatform();
        $quoted = [];
        foreach ($row as $column => $value) {
            $quoted[$platform->quoteSingleIdentifier($column)] = $value;
        }

        return $quoted;
    }
}
