# OpenID Connect for Contao

**OpenID Connect login for Contao 5.7 and 6: members and backend users, secure by default.**

[![CI](https://github.com/sritterkh/php-openid/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/sritterkh/php-openid/actions/workflows/ci.yml)
[![License](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)

Part of [php-openid](https://github.com/sritterkh/php-openid). Built on the Symfony bundle
[`sritterkh/symfony-bundle`](https://github.com/sritterkh/php-openid-symfony-bundle) and
[`sritterkh/openid-connect`](https://github.com/sritterkh/php-openid-openid-connect): PKCE, issuer identification
(RFC 9207), pushed authorization requests and complete ID token validation are always on; security profiles
(OAuth 2.1, FAPI 2.0), signed request objects, DPoP and mutual TLS are a line of configuration away.

> [!WARNING]
> Under development, not yet released.

> [!NOTE]
> This is a read-only split of the php-openid monorepository. Please open issues and pull requests
> [there](https://github.com/sritterkh/php-openid).

## Features

- Login for **members** (website) and **backend users**, with several providers.
- A button per provider on the **backend login page**, next to passkeys, and the content element
  **OpenID Connect login** for the website.
- Accounts linked by issuer and subject; created at the first login or only linked; optionally linked by verified
  e-mail address.
- **Access conditions** and **group mapping** on claims — also from the UserInfo response or the access token, e.g.
  Keycloak's `access_token:realm_access.roles`; fields from claims at every login.
- Contao's user checker (disabled, start/stop, login allowed) and two-factor authentication still apply; accounts
  created through OpenID Connect are never administrators.
- **RP-initiated logout**: logging out of Contao ends the session at the provider.

## Installation

```bash
composer require sritterkh/contao-oidcauthentication
vendor/bin/contao-console contao:migrate
```

The Contao Manager plugin registers the bundles and routes and adds the authenticator to the firewalls
`contao_frontend` and `contao_backend`. `contao:migrate` creates the table `tl_oidcauthentication_identity`.

## Configuration

In `config/config.yaml`: the provider — the protocol part, see [`sritterkh/symfony-bundle`](https://github.com/sritterkh/php-openid-symfony-bundle) —
and how members and backend users sign in with it:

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

`vendor/bin/contao-console sritterkh:openid:assess` checks the connection and rates the security of the configuration.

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
