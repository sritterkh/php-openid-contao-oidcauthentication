<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\ContaoManager;

use Contao\CoreBundle\ContaoCoreBundle;
use Contao\ManagerPlugin\Bundle\BundlePluginInterface;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
use Contao\ManagerPlugin\Config\ContainerBuilder;
use Contao\ManagerPlugin\Config\ExtensionPluginInterface;
use Contao\ManagerPlugin\Routing\RoutingPluginInterface;
use Sritterkh\ContaoOidcAuthentication\Configuration\Context;
use Sritterkh\ContaoOidcAuthentication\ContaoOidcAuthenticationBundle;
use Sritterkh\OpenIdBundle\Security\Factory\OpenIdFactory;
use Sritterkh\OpenIdBundle\SritterkhOpenIdBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\RouteCollection;

/**
 * Contao Manager plugin: registers the bundles and routes and adds the authenticator "openid" to the firewalls
 * contao_frontend and contao_backend. Contao's login form stays the entry point of both firewalls.
 */
final class Plugin implements BundlePluginInterface, RoutingPluginInterface, ExtensionPluginInterface
{
    public const array FIREWALLS = ['contao_frontend' => Context::Frontend, 'contao_backend' => Context::Backend];

    public function getBundles(ParserInterface $parser): array
    {
        return [
            BundleConfig::create(SritterkhOpenIdBundle::class)->setLoadAfter([FrameworkBundle::class, SecurityBundle::class]),
            BundleConfig::create(ContaoOidcAuthenticationBundle::class)->setLoadAfter([ContaoCoreBundle::class, SritterkhOpenIdBundle::class]),
        ];
    }

    public function getRouteCollection(LoaderResolverInterface $resolver, KernelInterface $kernel): ?RouteCollection
    {
        $file = __DIR__ . '/../../config/routes.php';
        $loader = $resolver->resolve($file);
        $routes = $loader === false ? null : $loader->load($file);

        return $routes instanceof RouteCollection ? $routes : null;
    }

    /**
     * @param list<array<string, mixed>> $extensionConfigs
     *
     * @return list<array<string, mixed>>
     */
    public function getExtensionConfig($extensionName, array $extensionConfigs, ContainerBuilder $container): array
    {
        return $extensionName === 'security' ? self::addAuthenticator($extensionConfigs) : $extensionConfigs;
    }

    /**
     * Adds the authenticator to the Contao firewalls where they are defined, unless the application configures it.
     *
     * @param list<array<string, mixed>> $configs the configurations of the security extension
     *
     * @return list<array<string, mixed>>
     */
    public static function addAuthenticator(array $configs): array
    {
        foreach ($configs as $index => $config) {
            if (!\is_array($config['firewalls'] ?? null)) {
                continue;
            }
            foreach (self::FIREWALLS as $firewall => $context) {
                $settings = $config['firewalls'][$firewall] ?? null;
                if (!\is_array($settings) || \array_key_exists(OpenIdFactory::KEY, $settings)) {
                    continue;
                }
                $settings[OpenIdFactory::KEY] = self::authenticator($context);
                // Two authenticators offer an entry point; Contao's login page stays the one.
                $settings['entry_point'] ??= 'contao_login';
                $config['firewalls'][$firewall] = $settings;
            }
            $configs[$index] = $config;
        }

        return $configs;
    }

    /**
     * @return array<string, string>
     */
    private static function authenticator(Context $context): array
    {
        return [
            'routes' => $context->routes(),
            'user_loader' => 'contao_oidcauthentication.user_loader.' . $context->value,
            'default_target_path' => $context === Context::Frontend ? '/' : 'contao_backend',
        ] + ($context === Context::Backend ? ['failure_path' => 'contao_backend_login'] : []);
    }
}
