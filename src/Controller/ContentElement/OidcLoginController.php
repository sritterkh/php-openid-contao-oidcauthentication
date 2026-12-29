<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\Controller\ContentElement;

use Contao\ContentModel;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Contao\FrontendUser;
use Sritterkh\ContaoOidcAuthentication\Configuration\ContaoProviders;
use Sritterkh\ContaoOidcAuthentication\Configuration\Context;
use Sritterkh\IntegrationKit\Http\TargetPath;
use Sritterkh\OpenIdBundle\Provider\RelyingPartyFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * The content element "OpenID Connect login": a button per provider enabled for members, and the error of a failed
 * login. After the login, members return to the current page.
 */
#[AsContentElement(type: self::TYPE, category: 'user', template: 'content_element/oidcauthentication_login')]
final class OidcLoginController extends AbstractContentElementController
{
    public const string TYPE = 'oidcauthentication_login';

    public function __construct(
        private readonly ContaoProviders $providers,
        private readonly RelyingPartyFactory $relyingParties,
        private readonly AuthenticationUtils $authenticationUtils,
    ) {}

    protected function getResponse(FragmentTemplate $template, ContentModel $model, Request $request): Response
    {
        if ($this->getUser() instanceof FrontendUser) {
            return new Response(status: Response::HTTP_NO_CONTENT);
        }

        $target = TargetPath::sanitize($request->getPathInfo() . ($request->getQueryString() !== null ? '?' . $request->getQueryString() : '')) ?? '/';
        $buttons = [];
        foreach ($this->providers->enabledFor(Context::Frontend) as $provider) {
            $buttons[] = [
                'identifier' => $provider->identifier,
                'title' => $provider->title,
                'url' => $this->relyingParties->loginUrl($provider->identifier, Context::Frontend->routes(), ['_target_path' => $target]),
            ];
        }
        $error = $this->authenticationUtils->getLastAuthenticationError();

        $template->set('providers', $buttons);
        $template->set('error', $error?->getMessageKey());
        $template->set('error_data', $error?->getMessageData() ?? []);

        return $template->getResponse();
    }
}
