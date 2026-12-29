<?php

/**
 * A set of routes per Contao firewall. "_scope" selects the firewall (contao_frontend or contao_backend); the routes
 * are outside of the backend path, which is restricted to signed-in users.
 */

declare(strict_types=1);

use Sritterkh\ContaoOidcAuthentication\Configuration\Context;
use Sritterkh\OpenIdBundle\Controller\OpenIdController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $requirements = ['provider' => '[A-Za-z0-9_-]+'];
    foreach (Context::cases() as $context) {
        $prefix = $context->routes();
        $path = '/_oidcauthentication/' . $context->value . '/{provider}';
        $defaults = ['_scope' => $context->value];

        $routes->add($prefix . '_login', $path . '/login')
            ->controller([OpenIdController::class, 'login'])->methods(['GET'])->requirements($requirements)->defaults($defaults);
        $routes->add($prefix . '_initiate', $path . '/initiate')
            ->controller([OpenIdController::class, 'initiate'])->methods(['GET', 'POST'])->requirements($requirements)->defaults($defaults);
        $routes->add($prefix . '_callback', $path . '/callback')
            ->controller([OpenIdController::class, 'callback'])->methods(['GET', 'POST'])->requirements($requirements)->defaults($defaults);
        $routes->add($prefix . '_logged_out', $path . '/logged-out')
            ->controller([OpenIdController::class, 'loggedOut'])->methods(['GET'])->requirements($requirements)->defaults($defaults);
        $routes->add($prefix . '_request_object', $path . '/request-object/{id}')
            ->controller([OpenIdController::class, 'requestObject'])->methods(['GET'])->requirements($requirements + ['id' => '[A-Za-z0-9_-]+'])->defaults($defaults);
    }
};
