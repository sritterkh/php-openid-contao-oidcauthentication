<?php

declare(strict_types=1);

use Sritterkh\ContaoOidcAuthentication\Configuration\ContaoProviders;
use Sritterkh\ContaoOidcAuthentication\Configuration\Context;
use Sritterkh\ContaoOidcAuthentication\Controller\ContentElement\OidcLoginController;
use Sritterkh\ContaoOidcAuthentication\EventListener\BackendLoginMenuListener;
use Sritterkh\ContaoOidcAuthentication\EventListener\IdentityListener;
use Sritterkh\ContaoOidcAuthentication\Provisioning\UserProvisioner;
use Sritterkh\ContaoOidcAuthentication\Security\ContaoUserLoader;
use Sritterkh\ContaoOidcAuthentication\Security\PasswordLoginPolicy;
use Sritterkh\OAuth\Http\SystemClock;
use Sritterkh\OpenIdBundle\Provider\ProviderRegistry;
use Sritterkh\OpenIdBundle\Provider\RelyingPartyFactory;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

use function Symfony\Component\DependencyInjection\Loader\Configurator\abstract_arg;
use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();
    $logger = service('logger')->nullOnInvalid();

    $services->set(ContaoProviders::class)
        ->args([service(ProviderRegistry::class), abstract_arg('contao_oidcauthentication.providers')])
        ->tag('sritterkh_openid.claim_references');

    $services->set(UserProvisioner::class)
        ->args([service('database_connection'), inline_service(SystemClock::class), $logger]);

    foreach (Context::cases() as $context) {
        $services->set('contao_oidcauthentication.user_loader.' . $context->value, ContaoUserLoader::class)
            ->args([
                $context,
                service(ContaoProviders::class),
                service(UserProvisioner::class),
                service('contao.security.' . $context->value . '_user_provider'),
                $logger,
            ]);
    }

    $services->set(OidcLoginController::class)
        ->args([service(ContaoProviders::class), service(RelyingPartyFactory::class), service('security.authentication_utils')])
        ->autoconfigure()
        ->tag('controller.service_arguments');

    $services->set(PasswordLoginPolicy::class)
        ->args([service('database_connection'), $logger, abstract_arg('password_login'), abstract_arg('emergency_login'), service('translator')])
        ->tag('kernel.event_listener', ['event' => CheckPassportEvent::class, 'priority' => 32])
        ->tag('kernel.event_listener', ['event' => LoginFailureEvent::class, 'method' => 'onLoginFailure']);

    $services->set(IdentityListener::class)
        ->args([service('database_connection'), service('translator')])
        ->autoconfigure();

    $services->set(BackendLoginMenuListener::class)
        ->args([service(ContaoProviders::class), service(RelyingPartyFactory::class), service('router'), service('translator'), $logger])
        ->autoconfigure();
};
