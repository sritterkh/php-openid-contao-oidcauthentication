<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\Configuration;

use Sritterkh\IntegrationKit\Access\AccessCondition;
use Sritterkh\IntegrationKit\Access\AccessRules;
use Sritterkh\IntegrationKit\Claims\ClaimSet;
use Sritterkh\OAuth\Exception\ConfigurationException;

/**
 * How the members (frontend) or backend users of a provider sign in: who may, whether they are created or linked, and
 * which groups and fields they get from claims.
 */
final readonly class ContextOptions
{
    /** Fields of tl_member that may be set from claims. */
    public const array MEMBER_FIELDS = ['firstname', 'lastname', 'email', 'company', 'street', 'postal', 'city', 'state', 'country', 'phone', 'mobile', 'fax', 'website', 'language', 'gender'];

    /** Fields of tl_user that may be set from claims. */
    public const array USER_FIELDS = ['name', 'email', 'language'];

    public const array DEFAULT_MEMBER_FIELDS = ['firstname' => 'given_name', 'lastname' => 'family_name', 'email' => 'email'];
    public const array DEFAULT_USER_FIELDS = ['name' => 'name', 'email' => 'email'];

    /**
     * @param list<int>                                            $groups       groups of new members or users
     * @param list<array{claim: string, value: string, group: int}> $groupMapping
     * @param array<string, string>                                $fields       field => claim reference
     */
    public function __construct(
        public Context $context,
        public bool $enabled = false,
        public bool $create = true,
        public bool $linkByVerifiedEmail = false,
        public array $groups = [],
        public AccessRules $access = new AccessRules(),
        public array $groupMapping = [],
        public bool $synchronizeGroups = false,
        public array $fields = [],
        public string $usernameClaim = 'preferred_username',
    ) {
        $allowed = $context === Context::Frontend ? self::MEMBER_FIELDS : self::USER_FIELDS;
        foreach (array_keys($fields) as $field) {
            if (!\in_array($field, $allowed, true)) {
                throw ConfigurationException::invalid(\sprintf('The field "%s" cannot be set from claims; use one of %s.', $field, implode(', ', $allowed)));
            }
        }
    }

    /**
     * @param array<array-key, mixed> $config the normalised bundle configuration of the context
     *
     * @throws ConfigurationException
     */
    public static function fromArray(Context $context, array $config, string $key): self
    {
        $groupMapping = [];
        foreach (\is_array($config['group_mapping'] ?? null) ? $config['group_mapping'] : [] as $rule) {
            if (!\is_array($rule) || !\is_string($rule['claim'] ?? null) || !\is_scalar($rule['value'] ?? null) || !is_numeric($rule['group'] ?? null)) {
                throw ConfigurationException::invalid(\sprintf('Every rule of "%s.group_mapping" needs "claim", "value" and "group".', $key));
            }
            $groupMapping[] = ['claim' => $rule['claim'], 'value' => \is_bool($rule['value']) ? ($rule['value'] ? 'true' : 'false') : (string) $rule['value'], 'group' => (int) $rule['group']];
        }
        $fields = $config['fields'] ?? null;
        $fields = \is_array($fields) && $fields !== [] ? array_filter($fields, \is_string(...)) : ($context === Context::Frontend ? self::DEFAULT_MEMBER_FIELDS : self::DEFAULT_USER_FIELDS);
        $groups = \is_array($config['groups'] ?? null) ? array_values(\array_map(\intval(...), array_filter($config['groups'], is_numeric(...)))) : [];

        /** @var array<string, string> $fields */
        return new self(
            $context,
            ($config['enabled'] ?? false) === true,
            ($config['create'] ?? true) === true,
            ($config['link_by_verified_email'] ?? false) === true,
            array_values(array_filter($groups, static fn(int $group): bool => $group > 0)),
            AccessRules::fromArray($config['access'] ?? null, $key . '.access'),
            $groupMapping,
            ($config['group_sync'] ?? 'add') === 'sync',
            $fields,
            \is_string($config['username_claim'] ?? null) && $config['username_claim'] !== '' ? $config['username_claim'] : 'preferred_username',
        );
    }

    /**
     * Groups granted by the mapping rules for these claims.
     *
     * @return list<int>
     */
    public function mappedGroups(ClaimSet $claims): array
    {
        $groups = [];
        foreach ($this->groupMapping as $rule) {
            if (new AccessCondition($rule['claim'], $rule['value'])->matches($claims)) {
                $groups[] = $rule['group'];
            }
        }

        return array_values(array_unique($groups));
    }

    /**
     * All groups the mapping rules manage (removed again with group synchronisation).
     *
     * @return list<int>
     */
    public function managedGroups(): array
    {
        return array_values(array_unique(\array_map(static fn(array $rule): int => $rule['group'], $this->groupMapping)));
    }

    /**
     * The claims referenced by access conditions, group and field mapping and the username.
     *
     * @return list<string>
     */
    public function claimReferences(): array
    {
        if (!$this->enabled) {
            return [];
        }

        return [...$this->access->references(), ...\array_map(static fn(array $rule): string => $rule['claim'], $this->groupMapping), ...array_values($this->fields), $this->usernameClaim];
    }
}
