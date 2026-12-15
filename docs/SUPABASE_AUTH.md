# Sign-in with Supabase Auth

Supabase Auth handles passwords, Google sign-in, email confirmation, password resets and two-factor authentication (authenticator apps). Laravel keeps everything else: workspaces, roles, invitations, account approval, platform administration and API keys.

## How it works

1. The browser signs in with Supabase (`@supabase/supabase-js`): email and password, or Google.
2. If the account has an authenticator app, the browser asks for a code first.
3. The browser posts the Supabase access token once to `POST /auth/session`.
4. Laravel asks Supabase who the token belongs to (`GET /auth/v1/user`), so it only trusts tokens Supabase accepts. Laravel then:
   - refuses addresses that aren't confirmed
   - refuses sessions without the second factor when the account has one
   - finds the EventJunction user by Supabase ID, or by email the first time
   - copies a confirmed email change
5. Laravel then starts its normal session cookie, so pages, middleware and API keys work as before.

New people get an EventJunction account the first time they sign in, if they accepted the terms when signing up. These accounts start pending review, as before, and an administrator alert is queued.

Signing in again counts as confirming your password for sensitive actions such as deleting your account or changing two-factor settings. **Log out other browser sessions** ends the other Supabase sessions and every other EventJunction session.

Deleting an account also deletes the Supabase user. If Supabase can't delete it, nothing is deleted.

## Set up Supabase

Use the Supabase project that already holds the database and image storage, or a separate one.

1. **Authentication → Sign In / Providers**
   - Turn on **Email** and keep **Confirm email** on. EventJunction refuses unconfirmed addresses.
   - Turn on **Google**. In Google Cloud, create an OAuth client (type: Web application) and add Supabase's callback URL, shown on this page, as an authorised redirect URI. Paste the client ID and secret into Supabase. This is separate from the Google Calendar connection, which stays in Laravel.
   - Leave **Allow manual linking** off. Supabase automatically links Google to an existing account with the same confirmed email.
2. **Authentication → URL Configuration**
   - Site URL: `https://eventjunction.app`
   - Redirect URLs: `https://eventjunction.app/auth/callback**` and `https://eventjunction.app/reset-password**`. Add the same paths for staging and local hosts.
3. **Authentication → Multi-Factor**: turn on **TOTP (App Authenticator)**.
4. **Authentication → Attack Protection**
   - To use Cloudflare Turnstile, turn on CAPTCHA protection, choose Turnstile and paste the **secret** key here. Keep `TURNSTILE_SITE_KEY` on Fly so the forms show the widget. Supabase then requires it for sign-in, sign-up and password resets.
   - Leave **Secure password change** off. The profile page already asks you to sign in again before a password change.
5. **Authentication → Emails → SMTP Settings**: send through Resend, using the verified domain from [REGISTRATION_ALERTS.md](REGISTRATION_ALERTS.md). Supabase's built-in mailer is only for testing.
6. **Project Settings → API Keys**: copy the publishable key and create a secret key.

## Fly secrets

```sh
flyctl secrets set --stage --app event-aggregator \
  SUPABASE_URL='https://PROJECT_REF.supabase.co' \
  SUPABASE_PUBLISHABLE_KEY='sb_publishable_…' \
  SUPABASE_SECRET_KEY='sb_secret_…'
```

The publishable key is sent to browsers. The secret key stays on the server; Laravel only uses it to delete users and for the import below. A legacy `service_role` key also works.

## Move existing users

Deploy first so the migration adds `users.supabase_id`, then run:

```sh
php artisan eventjunction:import-users-to-supabase --dry-run
php artisan eventjunction:import-users-to-supabase
```

- Each user is created in Supabase, marked confirmed, with their existing bcrypt password hash, so they keep their password.
- Users already in Supabase are skipped and linked by email the first time they sign in.
- Two-factor secrets can't be moved. The command lists the people who had two-factor on; ask them to set it up again under **Profile**.
- `eventjunction:bootstrap-admin` now creates the first administrator in Supabase Auth too, with `EVENTJUNCTION_ADMIN_PASSWORD`. It needs `SUPABASE_SECRET_KEY`.

The old `password` and `two_factor_*` columns are no longer read. Drop them once everyone has moved over.

## Or start fresh

To discard all existing data instead of importing it, reset the database and seed a new administrator. **This permanently deletes every user, workspace, event, integration and API key.** Back up first if anything might be needed.

1. Set the Supabase secrets above, plus the administrator to create:

   ```sh
   flyctl secrets set --app event-aggregator \
     EVENTJUNCTION_ADMIN_EMAIL='you@example.com' \
     EVENTJUNCTION_ADMIN_PASSWORD='16 to 72 characters'
   ```

2. Deploy a version that includes the Supabase-aware `eventjunction:bootstrap-admin`.
3. In the Supabase SQL editor, drop the workspace schemas. `migrate:fresh` only clears the `public` tables:

   ```sql
   DO $$ DECLARE s text; BEGIN
     FOR s IN SELECT schema_name FROM information_schema.schemata WHERE schema_name ~ '^team_[a-f0-9]{32}$' LOOP
       EXECUTE format('DROP SCHEMA %I CASCADE', s);
     END LOOP;
   END $$;
   ```

4. Rebuild the tables and seed the administrator:

   ```sh
   flyctl ssh console --app event-aggregator -C "sh -c 'php /var/www/html/artisan migrate:fresh --force && php /var/www/html/artisan teams:migrate && php /var/www/html/artisan eventjunction:bootstrap-admin'"
   ```

5. Sign in at `/login` with the administrator email and password. Then remove `EVENTJUNCTION_ADMIN_PASSWORD` from Fly secrets.

Images in the `eventjunction-images` storage bucket are not removed. Empty the bucket in Supabase Storage if you want those gone too. Users left over in Supabase Auth from earlier tests can be deleted under **Authentication → Users**. A leftover sign-in with the administrator's email links to the new account on first sign-in, and keeps its existing Supabase password.

## Not covered

- A Laravel session isn't ended when its Supabase session is revoked from the Supabase dashboard. To sign someone out everywhere, suspend the account in Administration, or use **Log out other browser sessions**.
- There are no two-factor recovery codes in Supabase. Someone who loses their authenticator app needs an administrator to remove the factor in the Supabase dashboard.
