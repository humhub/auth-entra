# Manual

## 1. Register the application in Microsoft Entra ID

1. In the [Microsoft Entra admin center](https://entra.microsoft.com), go to **Identity → Applications → App registrations → New registration**.
2. Enter a name (e.g. "HumHub") and select **Accounts in this organizational directory only (Single tenant)**.
3. Under **Redirect URI**, select **Web** and enter the redirect URI shown on the module configuration page in HumHub (e.g. `https://humhub.example.com/user/auth/entra`).
4. After the registration, copy the **Application (client) ID** and the **Directory (tenant) ID** from the overview page.
5. Under **Certificates & secrets → Client secrets**, create a new client secret and copy its **value**. Note its expiry date: HumHub cannot sign anyone in with an expired secret.
6. Under **API permissions**, the delegated Microsoft Graph permissions `openid`, `profile` and `email` are needed (`User.Read` is added by default and can stay). If users are not allowed to consent to apps in your tenant, click **Grant admin consent**.

Optional, recommended: in **Enterprise applications → (your app) → Properties**, set **Assignment required?** to **Yes** and assign the users or groups who may use HumHub under **Users and groups**.

## 2. Configure the module

Go to `Administration -> Modules -> Microsoft Entra ID Sign-In -> Configure`:

| Field | Description |
|---|---|
| Enabled | Shows the login button |
| Directory (tenant) ID | The tenant ID or a verified domain (e.g. `contoso.onmicrosoft.com`). The multi-tenant endpoints `common`, `organizations` and `consumers` are not supported. |
| Application (client) ID | From the app registration |
| Client secret | The secret value. Once saved, it is not displayed again; leave the field empty to keep it. |
| Button label | Default: "Microsoft Entra ID" |
| Always sign in with Microsoft Entra ID | The login page and invite links redirect to Microsoft instead of showing the HumHub login form. Make sure at least one administrator can sign in with Microsoft Entra ID. The HumHub login form remains available at `/user/auth/login?noEntra=1`. Enable "Also sign out of Microsoft" as well, otherwise users who sign out are signed in again right away by their Microsoft session. |
| Allow new users to register with Microsoft Entra ID | Users without a HumHub account get one on their first sign-in, even if the anonymous registration is disabled. The approval settings of HumHub apply. Keep it disabled if accounts are provisioned with SCIM. |
| Also sign out of Microsoft when signing out of HumHub | Redirects to the Microsoft sign-out page. This also signs the user out of other Microsoft services in the browser (e.g. Outlook, Teams). If Microsoft does not redirect back to HumHub afterwards, add the URL of the HumHub start page as additional redirect URI of the app (under **Redirect URIs**, not "Front-channel logout URL"). |
| Redirect URI | To be entered in the app registration (see above) |

## 3. How accounts are linked

On each sign-in, HumHub looks the user up by the Entra object ID (`oid`).

On the first sign-in, the Entra account is linked to an existing HumHub account with the same email address, if the user source of that account allows this login method. Afterwards, only the object ID counts, so later email changes don't matter.

If an Entra account is deleted and created again (e.g. when an employee is rehired), it gets a new object ID and is linked by email again.

Security note: anyone allowed to change the `mail` attribute of users in your tenant can thereby sign in to the HumHub account with the same email address. This is the same as with the SAML module. Accounts of other tenants can never sign in.

## 4. Using the SCIM module for provisioning

1. In Entra ID, enable provisioning for the same enterprise application and configure the SCIM module as described in its manual (provider preset "Microsoft Entra ID").
2. Configure this module with the same tenant and keep **Allow new users to register** disabled.
3. On their first sign-in, users provisioned by SCIM are linked by email. No change of the SCIM attribute mapping is needed.

Known limitation (HumHub 1.19): if the SCIM tenant lists `entra` under **Restrict to auth clients**, HumHub treats the login method as trusted for registration. A user who is assigned to the application in Entra ID but not yet provisioned (Entra ID provisions about every 40 minutes) then gets a local HumHub account on the first sign-in, and the later SCIM request for this user fails because the email is already taken (unless "Adopt existing users" is enabled). Until this is changed in HumHub, either:

- don't restrict the auth clients of the SCIM tenant and keep the anonymous registration disabled, or
- use **Provision on demand** in Entra ID for new users before they sign in.

## 5. Troubleshooting

| Message | Cause |
|---|---|
| "Missing E-Mail Attribute from AuthClient." | The Entra account has no email address (`mail` attribute), e.g. no mailbox. |
| "This login method is not allowed for your account." | The user source of the HumHub account (e.g. a SCIM tenant restricted to other auth clients) does not allow Microsoft Entra ID. |
| "You're not registered." | No HumHub account with this email exists and the registration is not allowed (see "Allow new users to register"). |
| Microsoft shows "AADSTS50011" (redirect URI mismatch) | The redirect URI from the module configuration is not registered as "Web" redirect URI of the app. |
| Microsoft shows "AADSTS700016" (application not found) | The tenant ID or client ID does not match the app registration. |
| `Invalid "aud"` | The client ID does not match the app registration. |
| "Invalid JWS" / "Unable to verify JWS" | The signature of the ID token could not be verified, even after reloading Microsoft's signing keys. Check that HumHub can reach `login.microsoftonline.com`. |
