<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\EventListener;

use Contao\CoreBundle\Event\MenuEvent;
use Psr\Log\LoggerInterface;
use Sritterkh\ContaoOidcAuthentication\Configuration\ContaoProviders;
use Sritterkh\ContaoOidcAuthentication\Configuration\Context;
use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OpenIdBundle\Provider\RelyingPartyFactory;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Adds a button per provider enabled for backend users to the login page of the backend (the menu of login providers,
 * next to passkeys).
 */
#[AsEventListener]
final readonly class BackendLoginMenuListener
{
    public function __construct(
        private ContaoProviders $providers,
        private RelyingPartyFactory $relyingParties,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(MenuEvent $event): void
    {
        $tree = $event->getTree();
        if ($tree->getName() !== 'loginMenu') {
            return;
        }
        try {
            $providers = $this->providers->enabledFor(Context::Backend);
        } catch (OAuthException $exception) {
            $this->logger->error('The OpenID Connect providers cannot be shown on the login page: {message}', ['message' => $exception->getMessage()]);

            return;
        }

        $target = $this->urls->generate('contao_backend');
        foreach ($providers as $provider) {
            $url = $this->relyingParties->loginUrl($provider->identifier, Context::Backend->routes(), ['_target_path' => $target]);
            $label = $this->translator->trans('MSC.oidcauthentication_sign_in_with', [$provider->title], 'contao_default');
            $tree->addChild(
                $event->getFactory()
                    ->createItem('oidcauthentication_' . $provider->identifier)
                    ->setLabel('<a class="tl_submit oidcauthentication-provider" href="' . htmlspecialchars($url, \ENT_QUOTES) . '">' . htmlspecialchars($label, \ENT_QUOTES) . '</a>')
                    ->setAttribute('class', 'oidcauthentication')
                    ->setExtra('safe_label', true)
                    ->setExtra('translation_domain', false),
            );
        }
    }
}
