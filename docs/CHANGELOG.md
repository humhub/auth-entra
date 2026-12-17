Changelog
=========

1.0.1 (December 17, 2026)
-------------------------
- Fix: Linking by email only accepts the address of the account, apart from upper and lower case, not one the database only treats as equal (e.g. with accents)

1.0.0 (December 2, 2026)
------------------------
- Enh: Initial release: sign-in with Microsoft Entra ID (OpenID Connect, single tenant), linking of existing accounts by email (including users provisioned by the SCIM module), optional registration of new users, optional sign-out from Microsoft and an option to always sign in with Microsoft Entra ID
