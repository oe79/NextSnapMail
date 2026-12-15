# Reporting a security issue

Please do not report a suspected vulnerability in a public issue or pull request.
Use **Report a vulnerability** on the repository's [Security Advisories
page](https://github.com/oe79/NextSnapMail/security/advisories) if the option
is available. If it is not, ask the maintainer for a private reporting channel
without disclosing the details in public.

Include the affected NextSnapMail and Nextcloud versions, relevant configuration,
and which optional plugins are enabled. Remove passwords, tokens, private keys,
and personal information from any logs or attachments.

## Legacy plugins

Review **Nextcloud administration → NextSnapMail → Extensions** for installed
copies of Avatars, Backup, Change Password cPanel, Login Autoconfig and Two
Factor Authentication.
Do not install these legacy versions. Disable an installed copy or replace it
with a verified corrected version. Before disabling the old webmail Two Factor
Authentication plugin, verify that equivalent protection (such as Nextcloud
2FA) is active for affected accounts. Removing a package from the download
catalog does not update or deactivate an installed copy.

If Login Autoconfig 1.1 was enabled, disable it and review any mail domain
configurations it created. Use manually configured domains instead.
