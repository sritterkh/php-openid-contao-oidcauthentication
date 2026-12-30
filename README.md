# OpenID Connect for Contao

OpenID Connect login for members and backend users in Contao 5.7 and 6.

[![CI](https://github.com/sritterkh/php-openid/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/sritterkh/php-openid/actions/workflows/ci.yml)
[![License](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)

Part of [php-openid](https://github.com/sritterkh/php-openid). Built on the Symfony bundle
[`sritterkh/symfony-bundle`](https://github.com/sritterkh/php-openid-symfony-bundle) and
[`sritterkh/openid-connect`](https://github.com/sritterkh/php-openid-openid-connect): PKCE, issuer identification
(RFC 9207), pushed authorization requests and full ID token validation are always on. Security profiles (OAuth 2.1,
FAPI 2.0), signed request objects, DPoP and mutual TLS each need one configuration entry.

> [!NOTE]
> This is a read-only split of the php-openid monorepository. Please open issues and pull requests
> [there](https://github.com/sritterkh/php-openid).

## Features

- Login for members (website) and backend users, with several providers.
- A button per provider on the backend login page, next to passkeys, and the content element
  **OpenID Connect login** for the website.
- Accounts linked by issuer and subject; created at the first login or only linked; optionally linked by verified
  e-mail address.
- Access conditions and group mapping on claims, which can also come from the UserInfo response or the access token
  (e.g. Keycloak's `access_token:realm_access.roles`). Fields are updated from claims at every login.
- Contao's user checker (disabled, start/stop, login allowed) and two-factor authentication still apply; accounts
  created through OpenID Connect are never administrators.
- RP-initiated logout: logging out of Contao also ends the session at the provider. Back- and front-channel logout
  work the other way round: when the session ends at the provider, the Contao login ends with its next request.
- The backend module "OpenID Connect" (user accounts) lists the linked identities; deleting an entry unlinks it.
- Password logins can be restricted per area (only for unlinked accounts, or not at all), with an emergency switch for
  the time the provider is down.

## Installation

```bash
composer require sritterkh/contao-oidcauthentication
vendor/bin/contao-console contao:migrate
```

The Contao Manager plugin registers the bundles and routes and adds the authenticator to the firewalls
`contao_frontend` and `contao_backend`. `contao:migrate` creates the table `tl_oidcauthentication_identity`.

## Configuration

`config/config.yaml` holds the provider (the protocol part, see
[`sritterkh/symfony-bundle`](https://github.com/sritterkh/php-openid-symfony-bundle)) and how members and backend users
sign in with it:

```yaml
sritterkh_openid:
    providers:
        keycloak:
            title: Company account
            issuer: https://id.example.com/realms/company
            client:
                id: contao
                authentication: { method: auto, secret: '%env(OIDC_CLIENT_SECRET)%' }
            scopes: [profile, email]
            profiles: [oauth21]

contao_oidcauthentication:
    providers:
        keycloak:
            frontend:
                enabled: true
                create: true                      # create members at the first login (default)
                groups: [1]                       # member groups of new members
                access:                           # who may sign in (optional)
                    rules: [{ claim: groups, value: customers }]
                fields: { firstname: given_name, lastname: family_name, email: email }
            backend:
                enabled: true
                create: false                     # only users linked before (default for the backend)
                link_by_verified_email: true      # link existing users with the same verified address
                access:
                    match: all
                    rules:
                        - { claim: 'access_token:realm_access.roles', value: contao-editor }
                group_mapping:
                    - { claim: 'access_token:realm_access.roles', value: contao-admins, group: 2 }
                group_sync: sync                  # also remove mapped groups that no longer match
```

| Option (per context) | Default | Meaning |
|---|---|---|
| `enabled` | `false` | offer the provider to members (`frontend`) or backend users (`backend`) |
| `create` | frontend `true`, backend `false` | create accounts for identities not linked yet |
| `link_by_verified_email` | `false` | link an existing account with the same verified e-mail address (exactly one) |
| `groups` | `[]` | groups of new accounts (`tl_member_group` or `tl_user_group`) |
| `access` | everyone | conditions on claims, `match: any` (default) or `all` |
| `group_mapping` | `[]` | groups granted when a claim contains a value |
| `group_sync` | `add` | `sync` also removes mapped groups whose rule no longer matches; manual groups stay |
| `fields` | names and e-mail | `field: claim`; members: `firstname`, `lastname`, `email`, `company`, `street`, `postal`, `city`, `state`, `country`, `phone`, `mobile`, `fax`, `website`, `language`, `gender`; users: `name`, `email`, `language` |
| `username_claim` | `preferred_username` | username of new accounts (made unique) |

Claims are taken from the ID token and the UserInfo response; `id_token:`, `userinfo:` and `access_token:` take them
from one source, and dots address nested claims. Claims of the access token are read automatically when referenced.

Register these URLs at the provider (`{provider}` is the key below `providers`):

| Purpose | Frontend | Backend |
|---|---|---|
| Redirect URI | `/_oidcauthentication/frontend/{provider}/callback` | `/_oidcauthentication/backend/{provider}/callback` |
| Post-logout redirect URI | `/_oidcauthentication/frontend/{provider}/logged-out` | `/_oidcauthentication/backend/{provider}/logged-out` |
| Initiate login URI | `/_oidcauthentication/frontend/{provider}/initiate` | `/_oidcauthentication/backend/{provider}/initiate` |
| Back-channel logout URI | `/_oidcauthentication/frontend/{provider}/backchannel-logout` | `/_oidcauthentication/backend/{provider}/backchannel-logout` |
| Front-channel logout URI | `/_oidcauthentication/frontend/{provider}/frontchannel-logout` | `/_oidcauthentication/backend/{provider}/frontchannel-logout` |

A logout reported to either URI ends the logins of that provider session in both areas, so a client used for the
website and the backend needs only one of them. Back-channel logout is the better choice where the provider supports
it. The logouts are kept in the cache pool of the Symfony bundle (`cache.app` by default). That pool lives below
`var/cache` and is emptied by `cache:clear`, so name a pool that survives deployments in
`sritterkh_openid.session_revocations.cache` (Redis, database).

`vendor/bin/contao-console sritterkh:openid:assess` checks the connection and rates the security of the configuration.

## Protocol options

The providers below `sritterkh_openid.providers` take the array schema of `sritterkh/openid-connect`. Redirect and
post-logout URIs are set by the bundle; secrets and keys from `%env()%` can be given as values.

| Feature | Configuration below `sritterkh_openid.providers.<id>` |
|---|---|
| Client authentication | `client.authentication.method`: `auto` (the default when a `secret` or `key` is given), `client_secret_basic`, `client_secret_post`, `client_secret_jwt`, `private_key_jwt` (with `key`, `key_passphrase`, `algorithm`), `tls_client_auth`, `self_signed_tls_client_auth`, `none` |
| Mutual TLS (client certificate, certificate-bound tokens) | `extensions.mtls`: `certificate` and `key` (paths), `passphrase` |
| Pushed authorization requests | used when the provider offers them; `settings.require_pushed_authorization_requests: true` makes them mandatory |
| Signed request objects | `extensions.jar`: `key`, `key_passphrase`, `algorithm`; `by_reference: true` passes them by reference |
| DPoP | `extensions.dpop`: `required` (default `true`), `key`, `algorithm` |
| Issuer identification (RFC 9207) | automatic; `settings.require_issuer_parameter: true` also requires it from providers that don't advertise it |
| Security profiles | `profiles`: `oauth21`, `fapi2-security`, `legacy`; the baseline (RFC 9700) is always active |
| Encrypted ID tokens and UserInfo | `openid_connect.id_token_decryption`: `key`, `key_passphrase`, `algorithms`, `content_algorithms` |
| UserInfo | `openid_connect.fetch_userinfo` (default `true`) |
| Authentication age | `openid_connect.default_max_age`, `openid_connect.require_auth_time` |
| Request objects by reference | served on `/_oidcauthentication/{frontend\|backend}/{provider}/request-object/{id}`, register both as `request_uris` |
| Sign-up at the provider | link to `/_oidcauthentication/frontend/{provider}/login?register=1` |
| Response mode `form_post` | the callback routes accept cross-site POSTs without a Contao request token |
| Logout at the provider | on by default; `logout_at_provider: false` turns it off for a provider |

All features with their specifications and conformance tests: [features](https://sritterkh.github.io/php-openid/features/).

## Password logins

Contao's own login form stays available. To make OpenID Connect the only way in:

```yaml
contao_oidcauthentication:
    password_login:
        frontend: allowed      # default
        backend: unlinked      # only accounts without a linked identity, e.g. a local administrator
    emergency_login: '%env(bool:OIDC_EMERGENCY_LOGIN)%'

parameters:
    env(OIDC_EMERGENCY_LOGIN): 'false'
```

`disabled` refuses every password login of the area; passkeys and two-factor authentication are not affected. Keep
at least one way in that does not depend on the provider: an unlinked administrator with `unlinked`, or the
emergency login. Setting `OIDC_EMERGENCY_LOGIN=true` (and clearing the cache if the container is compiled) allows
password logins again while the provider is unavailable; each such login is logged as a warning. Refused members see
the reason in the content element, backend users on the login page.

## Linked identities

*User accounts › OpenID Connect* lists the identities linked to members and backend users, with provider, subject and
last login. Deleting an entry removes the link; the account stays, and the next login with that identity links or
creates an account again as configured. Links of deleted members and users are removed with them.

## Login on the website

Add the content element **OpenID Connect login** (category "User") to a page. It shows a button per provider enabled
for members and the error of a failed login; after the login, members return to that page. Links to start the login
elsewhere: `/_oidcauthentication/frontend/{provider}/login?_target_path=/members`.

## Without the Contao Manager

Applications with their own `security.yaml` add the authenticator to the Contao firewalls themselves and import
`@ContaoOidcAuthenticationBundle/config/routes.php`:

```yaml
security:
    firewalls:
        contao_backend:
            entry_point: contao_login
            openid:
                routes: contao_oidcauthentication_backend
                user_loader: contao_oidcauthentication.user_loader.backend
                default_target_path: contao_backend
                failure_path: contao_backend_login
        contao_frontend:
            entry_point: contao_login
            openid:
                routes: contao_oidcauthentication_frontend
                user_loader: contao_oidcauthentication.user_loader.frontend
```

## License

MIT, see [LICENSE](LICENSE).
