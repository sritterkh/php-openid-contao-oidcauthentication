# Changelog

All notable changes to `sritterkh/contao-oidcauthentication` are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.3.0] - 2026-12-30

### Fixed

- `contao-console sritterkh:openid:assess` failed because it looked for routes Contao doesn't load; it now lists the
  URLs to register for the website and the backend.
- Keys and passphrases given as values (e.g. from `%env()%`) also work in `extensions.jar`, `extensions.dpop` and
  `openid_connect.id_token_decryption`.

## [1.2.0] - 2026-12-29

First release.

### Added

- Bundle for Contao 5.7 and 6 on top of `sritterkh/symfony-bundle`: a Contao Manager plugin registers the bundles and
  routes and adds the authenticator to the firewalls `contao_frontend` and `contao_backend` (own routes per firewall,
  Contao's login form stays the entry point).
- Members and backend users linked by issuer and subject (table `tl_oidcauthentication_identity`), created at the first
  login or only linked, optionally linked by verified e-mail address; access conditions, group mapping with
  synchronisation and fields from claim references; accounts created here are never administrators.
- A button per provider on the backend login page and the content element "OpenID Connect login" for the website.
- RP-initiated logout from the Contao logout of both firewalls.
- Back- and front-channel logout: routes per firewall; a logout reported by the provider ends the logins of that
  provider session in both areas with their next request. Routes the provider calls skip Contao's request token check.
- Backend module "OpenID Connect" (user accounts): the linked identities with account, area, provider, subject and
  last login; deleting an entry unlinks the identity. Links are removed when their member or user is deleted.
- Password login policy per area (`password_login`: `allowed`, `unlinked`, `disabled`) with an emergency switch
  (`emergency_login`, e.g. from an environment variable) that allows password logins while the provider is down.
- Messages in English and German.
