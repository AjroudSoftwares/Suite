---
title: Add a second step to the login
summary: Ask for a code from an authenticator app after the password, for those who want it or for everyone who opens the admin, with recovery codes for a lost phone.
applies_to: 0.7
related: [how-to/restrict-access.md, reference/configuration.md, reference/console-commands.md]
---

# Add a second step to the login

**Result:** knowing someone's password is no longer enough to open the admin. After it, the admin asks for the six digits an app shows on that person's phone.

## 1. Turn it on

```yaml
# config/packages/ajroud_admin.yaml
ajroud_admin:
    two_factor: true      # each user may turn it on
    # two_factor: required  # everyone who opens the admin must
```

Create the table (`admin_two_factor`):

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Your user entity and `security.yaml` stay as they are. It works with any login that keeps a session: a form, "remember me", HTTP basic. API tokens on a stateless firewall are never asked.

Until the migration has run, people log in with the password alone, so run it right after the deployment.

## 2. Set it up

*Two-factor login* is in the user menu. Scan the image with an authenticator app, type the code it shows, and keep the eight recovery codes: each replaces a code once. The same page gives new recovery codes and turns it off; both ask for a code.

With `required`, people without it land on this page after their password and open nothing else before it is done.

## 3. Help someone who lost everything

```bash
php bin/console admin:two-factor:reset admin@example.com
```

They log in with the password alone, then set it up again.

## How it behaves

- Between the password and the code, every permission check answers no, on the whole site behind the same firewall, whatever your own voters say. Your templates and controllers still see the user (`app.user`), so protect pages with a role or a voter, not by checking that there is a user.
- A code works once. After five wrong ones, none is accepted for 15 minutes.
- "Remember me" replaces the password, never the code.
- Turning it on does not end the sessions already open.
- It belongs to the user identifier: someone whose identifier changes (a new email) has to set it up again. With `true` instead of `required`, their password is enough until then.
- Keys are encrypted with `APP_SECRET`. After changing it, recovery codes and phones no longer work: reset each user.
- The server and the phone need the right time, within 30 seconds.
