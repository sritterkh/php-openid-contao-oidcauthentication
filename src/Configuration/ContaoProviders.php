<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\Configuration;

use Sritterkh\OAuth\Exception\ConfigurationException;
use Sritterkh\OpenIdBundle\Provider\ClaimReferenceProvider;
use Sritterkh\OpenIdBundle\Provider\Provider;
use Sritterkh\OpenIdBundle\Provider\ProviderRegistry;

/**
 * The providers of sritterkh_openid.providers together with how members and backend users sign in with them
 * (contao_oidcauthentication.providers).
 */
final class ContaoProviders implements ClaimReferenceProvider
{
    /** @var array<string, array{frontend: ContextOptions, backend: ContextOptions}> */
    private array $options = [];

    /**
     * @param array<array-key, mixed> $config provider identifier => {frontend: …, backend: …}
     */
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly array $config,
    ) {}

    /**
     * @throws ConfigurationException
     */
    public function options(string $provider, Context $context): ContextOptions
    {
        if (!isset($this->options[$provider])) {
            $config = \is_array($this->config[$provider] ?? null) ? $this->config[$provider] : [];
            $this->options[$provider] = [
                'frontend' => ContextOptions::fromArray(Context::Frontend, \is_array($config['frontend'] ?? null) ? $config['frontend'] : [], 'contao_oidcauthentication.providers.' . $provider . '.frontend'),
                'backend' => ContextOptions::fromArray(Context::Backend, \is_array($config['backend'] ?? null) ? $config['backend'] : [], 'contao_oidcauthentication.providers.' . $provider . '.backend'),
            ];
        }

        return $this->options[$provider][$context->value];
    }

    /**
     * The providers members or users may sign in with.
     *
     * @return list<Provider>
     *
     * @throws ConfigurationException
     */
    public function enabledFor(Context $context): array
    {
        $enabled = [];
        foreach ($this->providers->identifiers() as $identifier) {
            $provider = $this->providers->find($identifier);
            if ($provider !== null && $this->options($identifier, $context)->enabled) {
                $enabled[] = $provider;
            }
        }

        return $enabled;
    }

    public function claimReferences(string $provider): array
    {
        try {
            return [...$this->options($provider, Context::Frontend)->claimReferences(), ...$this->options($provider, Context::Backend)->claimReferences()];
        } catch (ConfigurationException) {
            return []; // reported when the provider is used
        }
    }
}
