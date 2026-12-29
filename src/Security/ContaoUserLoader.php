<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\Security;

use Psr\Log\LoggerInterface;
use Sritterkh\ContaoOidcAuthentication\Configuration\ContaoProviders;
use Sritterkh\ContaoOidcAuthentication\Configuration\Context;
use Sritterkh\ContaoOidcAuthentication\Provisioning\ProvisioningException;
use Sritterkh\ContaoOidcAuthentication\Provisioning\UserProvisioner;
use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OpenIdBundle\Security\OpenIdLogin;
use Sritterkh\OpenIdBundle\Security\OpenIdUserLoader;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The user loader of the Contao firewalls: provisions the member or backend user of a login and loads it with Contao's
 * user provider, so Contao's user checker (disabled, start/stop, login allowed) and two-factor authentication apply.
 */
final readonly class ContaoUserLoader implements OpenIdUserLoader
{
    /**
     * @param UserProviderInterface<UserInterface> $users
     */
    public function __construct(
        private Context $context,
        private ContaoProviders $providers,
        private UserProvisioner $provisioner,
        private UserProviderInterface $users,
        private LoggerInterface $logger,
    ) {}

    public function loadUser(OpenIdLogin $login): UserInterface
    {
        $provider = $login->provider->identifier;
        try {
            $username = $this->provisioner->provision($provider, $login->issuer(), $login->subject(), $login->claimSet(), $this->providers->options($provider, $this->context));
        } catch (ProvisioningException $exception) {
            $this->logger->notice('Login with provider "{provider}" refused for the {context}: {message}', ['provider' => $provider, 'context' => $this->context->value, 'message' => $exception->getMessage()]);

            throw new CustomUserMessageAccountStatusException($exception->userMessage(), [], 0, $exception);
        } catch (OAuthException $exception) {
            $this->logger->error('The Contao configuration of provider "{provider}" is invalid: {message}', ['provider' => $provider, 'message' => $exception->getMessage()]);

            throw new CustomUserMessageAccountStatusException('Signing in with this login provider is not possible here.', [], 0, $exception);
        }

        return $this->users->loadUserByIdentifier($username);
    }
}
