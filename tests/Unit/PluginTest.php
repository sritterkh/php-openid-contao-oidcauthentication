<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\Tests\Unit;

use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sritterkh\ContaoOidcAuthentication\ContaoManager\Plugin;
use Sritterkh\ContaoOidcAuthentication\ContaoOidcAuthenticationBundle;
use Sritterkh\OpenIdBundle\SritterkhOpenIdBundle;

#[CoversClass(Plugin::class)]
final class PluginTest extends TestCase
{
    #[Test]
    public function theAuthenticatorIsAddedToBothContaoFirewalls(): void
    {
        $configs = Plugin::addAuthenticator([
            ['password_hashers' => []],
            ['firewalls' => [
                'contao_backend' => ['request_matcher' => 'contao.routing.backend_matcher', 'contao_login' => ['remember_me' => false]],
                'contao_frontend' => ['request_matcher' => 'contao.routing.frontend_matcher', 'contao_login' => ['remember_me' => true]],
                'dev' => ['pattern' => '^/_profiler'],
            ]],
        ]);

        self::assertSame(['password_hashers' => []], $configs[0]);
        $frontend = self::firewall($configs, 1, 'contao_frontend');
        $backend = self::firewall($configs, 1, 'contao_backend');
        self::assertSame([
            'routes' => 'contao_oidcauthentication_frontend',
            'user_loader' => 'contao_oidcauthentication.user_loader.frontend',
            'default_target_path' => '/',
        ], $frontend['openid'] ?? null);
        self::assertSame('contao_login', $frontend['entry_point'] ?? null);
        self::assertIsArray($backend['openid']);
        self::assertSame('contao_backend_login', $backend['openid']['failure_path'] ?? null);
        self::assertSame('contao_oidcauthentication_backend', $backend['openid']['routes'] ?? null);
        self::assertArrayNotHasKey('openid', self::firewall($configs, 1, 'dev'));
    }

    #[Test]
    public function theConfigurationOfTheApplicationIsKept(): void
    {
        $configs = Plugin::addAuthenticator([['firewalls' => [
            'contao_frontend' => ['openid' => ['routes' => 'custom'], 'entry_point' => 'openid'],
        ]]]);

        self::assertSame(['openid' => ['routes' => 'custom'], 'entry_point' => 'openid'], self::firewall($configs, 0, 'contao_frontend'));
    }

    #[Test]
    public function theBundlesAreRegisteredInOrder(): void
    {
        $bundles = new Plugin()->getBundles(self::createStub(ParserInterface::class));

        self::assertSame([SritterkhOpenIdBundle::class, ContaoOidcAuthenticationBundle::class], \array_map(static fn($config): string => $config->getName(), $bundles));
    }

    /**
     * @param list<array<string, mixed>> $configs
     *
     * @return array<array-key, mixed>
     */
    private static function firewall(array $configs, int $index, string $name): array
    {
        $firewalls = $configs[$index]['firewalls'] ?? null;
        self::assertIsArray($firewalls);
        self::assertIsArray($firewalls[$name] ?? null);

        return $firewalls[$name];
    }
}
