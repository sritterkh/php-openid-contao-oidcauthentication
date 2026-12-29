<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication;

use Sritterkh\ContaoOidcAuthentication\Configuration\ContaoProviders;
use Sritterkh\ContaoOidcAuthentication\Security\PasswordLoginPolicy;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * OpenID Connect login for Contao members and backend users, on top of sritterkh/symfony-bundle:
 *
 *     sritterkh_openid:
 *         providers:
 *             keycloak: { issuer: …, client: { … } }      # the protocol part, see sritterkh/symfony-bundle
 *
 *     contao_oidcauthentication:
 *         providers:
 *             keycloak:
 *                 frontend: { enabled: true, groups: [1] }
 *                 backend: { enabled: true, create: false }
 */
final class ContaoOidcAuthenticationBundle extends AbstractBundle
{
    private const array PASSWORD_POLICIES = [PasswordLoginPolicy::ALLOWED, PasswordLoginPolicy::UNLINKED, PasswordLoginPolicy::DISABLED];

    protected string $extensionAlias = 'contao_oidcauthentication';

    public function configure(DefinitionConfigurator $definition): void
    {
        $root = $definition->rootNode();
        \assert($root instanceof ArrayNodeDefinition);
        $providers = $root->children()->arrayNode('providers')
            ->info('How members (frontend) and backend users (backend) sign in, by identifier of sritterkh_openid.providers.')
            ->useAttributeAsKey('identifier')
            ->arrayPrototype();
        foreach (['frontend' => true, 'backend' => false] as $context => $create) {
            self::context($providers->children()->arrayNode($context)->addDefaultsIfNotSet(), $create);
        }
        $root->children()
            ->arrayNode('password_login')
                ->info('Contao\'s password login: "allowed", "unlinked" (only accounts without a linked identity) or "disabled".')
                ->addDefaultsIfNotSet()
                ->children()
                    ->enumNode('frontend')->values(self::PASSWORD_POLICIES)->defaultValue(PasswordLoginPolicy::ALLOWED)->end()
                    ->enumNode('backend')->values(self::PASSWORD_POLICIES)->defaultValue(PasswordLoginPolicy::ALLOWED)->end()
                ->end()
            ->end()
            ->booleanNode('emergency_login')
                ->info('Allows password logins despite "password_login", e.g. while the provider is down: \'%env(bool:OIDC_EMERGENCY_LOGIN)%\'.')
                ->defaultFalse()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration of {@see configure()}
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.php');
        $services = $container->services();
        $services->get(ContaoProviders::class)->arg('$config', \is_array($config['providers'] ?? null) ? $config['providers'] : []);
        // the emergency login may be an environment variable, resolved at runtime
        $services->get(PasswordLoginPolicy::class)
            ->arg('$policies', \is_array($config['password_login'] ?? null) ? $config['password_login'] : [])
            ->arg('$emergencyLogin', $config['emergency_login'] ?? false);
    }

    private static function context(ArrayNodeDefinition $node, bool $create): void
    {
        $node->children()
            ->booleanNode('enabled')->defaultFalse()->end()
            ->booleanNode('create')->info('Create accounts for identities that are not linked yet.')->defaultValue($create)->end()
            ->booleanNode('link_by_verified_email')->info('Link an existing account with the same verified e-mail address at the first login.')->defaultFalse()->end()
            ->arrayNode('groups')->info('Groups of new accounts (IDs of tl_member_group or tl_user_group).')->integerPrototype()->end()->end()
            ->arrayNode('access')
                ->info('Who may sign in: conditions on claims, any (default) or all of them.')
                ->children()
                    ->enumNode('match')->values(['any', 'all'])->defaultValue('any')->end()
                    ->arrayNode('rules')
                        ->arrayPrototype()
                            ->children()
                                ->scalarNode('claim')->isRequired()->cannotBeEmpty()->end()
                                ->scalarNode('value')->isRequired()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end()
            ->arrayNode('group_mapping')
                ->info('Groups granted when a claim contains a value.')
                ->arrayPrototype()
                    ->children()
                        ->scalarNode('claim')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('value')->isRequired()->end()
                        ->integerNode('group')->isRequired()->min(1)->end()
                    ->end()
                ->end()
            ->end()
            ->enumNode('group_sync')->info('"sync" also removes mapped groups whose rule no longer matches.')->values(['add', 'sync'])->defaultValue('add')->end()
            ->arrayNode('fields')->info('Fields set from claims at every login: field => claim reference.')->useAttributeAsKey('field')->scalarPrototype()->end()->end()
            ->scalarNode('username_claim')->defaultValue('preferred_username')->end()
        ->end();
    }
}
