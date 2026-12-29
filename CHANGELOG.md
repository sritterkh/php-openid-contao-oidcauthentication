# Changelog

All notable changes to `sritterkh/contao-oidcauthentication` are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Bundle for Contao 5.7 and 6 on top of `sritterkh/symfony-bundle`: a Contao Manager plugin registers the bundles and
  routes and adds the authenticator to the firewalls `contao_frontend` and `contao_backend` (own routes per firewall,
  Contao's login form stays the entry point).
- Members and backend users linked by issuer and subject (table `tl_oidcauthentication_identity`), created at the first
  login or only linked, optionally linked by verified e-mail address; access conditions, group mapping with
  synchronisation and fields from claim references; accounts created here are never administrators.
- A button per provider on the backend login page and the content element "OpenID Connect login" for the website.
- RP-initiated logout from the Contao logout of both firewalls.
- Messages in English and German.
