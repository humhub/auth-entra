# Microsoft Entra ID Sign-In

Let your users sign in to HumHub with their Microsoft Entra ID (formerly Azure AD) work account. Only members and guests of your organization's tenant can sign in, and existing HumHub accounts are linked automatically by email. To create, update and deactivate accounts from Entra ID as well, combine the module with the SCIM module.

## Key features

- **Single sign-on:** A "Microsoft Entra ID" button on the login page signs users in with OpenID Connect.
- **Restricted to your tenant:** Accounts of other organizations and personal Microsoft accounts cannot sign in.
- **Automatic account linking:** Existing local, LDAP or SCIM-provisioned accounts are linked by email on the first sign-in.
- **Always sign in with Entra ID:** Optionally, the login page and invite links go straight to Microsoft.
- **Optional self-registration:** New users can get an account on their first sign-in.
- **Sign-out from Microsoft:** Optionally, signing out of HumHub also signs out of Microsoft.

## External connections

The module connects to Microsoft only when a user signs in or out:

- `login.microsoftonline.com`: sign-in, sign-out, OpenID Connect configuration and signing keys
- `graph.microsoft.com`: name and email of the signed-in user (OpenID Connect userinfo endpoint)

Setup and configuration are described in the [manual](MANUAL.md).
