# Rukenya SACCO System

Laravel application for SACCO member registration, savings, loan applications and repayments, withdrawals, M-Pesa integration, notifications, and administrative reporting.

## Requirements

- PHP 8.2 or newer with `pdo_mysql`, `openssl`, `mbstring`, `fileinfo`, `curl`, `xml`, and `ctype`
- Composer 2
- MySQL 8 or a supported MySQL-compatible hosting database
- Node.js and npm for compiling frontend assets (can be run locally before upload)
- A domain with HTTPS for member access and M-Pesa callbacks

## Local development

```sh
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
npm ci
npm run build
php artisan serve
```

The local seeder creates demo accounts with the password `password`. Never run it in production; demo accounts are intentionally disabled by the seeder in production.

The public SACCO photos have versioned WebP derivatives for delivery. After replacing a source PNG, run `php scripts/optimize-public-images.php` and update its Blade reference to the newly generated versioned filename. Apache caching rules in `public/.htaccess` give versioned images and Vite assets long-lived immutable caching; other static images use a shorter cache lifetime. These rules require Apache `mod_expires` and `mod_headers`; configure equivalent static cache headers at the CDN or web server if hosting on Nginx.

## Shared-hosting deployment

1. Create a MySQL database and a dedicated database user with only the permissions the application needs. Back up any existing data before deployment.
2. Upload the application outside the web document root. Configure the domain's document root to the application's `public` directory. Do not expose `.env`, `vendor`, `storage`, or application source from a public directory.
3. Build frontend assets before upload with `npm ci && npm run build`. Install production PHP dependencies with `composer install --no-dev --optimize-autoloader`; if shell access is unavailable, build these artifacts in a compatible deployment environment.
4. Create `.env` outside the public directory and set at minimum:

   ```dotenv
   APP_NAME="Rukenya SACCO"
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://your-domain.example
   APP_TIMEZONE=Africa/Nairobi
   APP_KEY= # Generate once with php artisan key:generate; preserve it across deployments

   DB_CONNECTION=mysql
   DB_HOST=localhost
   DB_PORT=3306
   DB_DATABASE=your_database
   DB_USERNAME=your_database_user
   DB_PASSWORD=your_strong_database_password

   SESSION_DRIVER=database
   CACHE_STORE=database
   QUEUE_CONNECTION=sync

   MAIL_MAILER=smtp
   MAIL_HOST=your_smtp_host
   MAIL_PORT=587
   MAIL_USERNAME=your_smtp_username
   MAIL_PASSWORD=your_smtp_password
   MAIL_FROM_ADDRESS=your_verified_sender@example.com
   MAIL_FROM_NAME="Rukenya SACCO"

   MPESA_ENV=sandbox
   MPESA_CONSUMER_KEY=your_sandbox_consumer_key
   MPESA_CONSUMER_SECRET=your_sandbox_consumer_secret
   MPESA_SHORTCODE=your_sandbox_shortcode
   MPESA_LIPA_NA_MPESA_ONLINE_PASSKEY=your_sandbox_passkey
   MPESA_CALLBACK_TOKEN=generate_a_long_random_secret
   ```

   Keep credentials out of source control. Configure the exact callback URLs registered with Daraja; the application appends the callback token to each configured callback URL. All callback URLs must be publicly reachable over HTTPS. Protect access to hosting logs and the Daraja portal because callback URLs contain this secret. Configure the B2C variables only if B2C disbursements have been provisioned for the account.
5. From the project directory, run `php artisan migrate --force`. Do not use `migrate:fresh` on a production database. Ensure `storage` and `bootstrap/cache` are writable by the PHP process.
6. Register the initial operator account, then promote that specific account to administrator using the hosting provider's database manager (`UPDATE users SET role = 'admin' WHERE email = 'the-operator@example.com';`). Confirm the account owner's identity through the SACCO's out-of-band process; never use seeded/demo credentials or leave a shared default password.
7. Enable HTTPS and redirect HTTP to HTTPS at the hosting layer. Confirm the hosting provider's PHP version and document-root configuration before opening registration.
8. Configure the hosting control panel's cron to run `php /absolute/path/to/artisan schedule:run` every minute. This runs the scheduled monthly loan reminder. No persistent queue worker is required with `QUEUE_CONNECTION=sync`.
9. Run `php artisan optimize` after setting production configuration. After each deployment, run migrations, clear/rebuild caches as appropriate, and verify login, password reset email delivery, M-Pesa callbacks, and backups.

## Financial transaction behavior

- Savings deposits are credited only after a matching successful M-Pesa STK callback.
- Loan repayments are pending until an M-Pesa callback confirms the amount and receipt; duplicate callbacks do not debit the loan twice.
- Withdrawal and loan disbursements remain subject to provider confirmation and should be reconciled against Daraja and bank statements.
- Keep regular encrypted database backups and test restoration before processing real member funds.
- When upgrading a database with old manual loan payments, the migration marks them `pending_review` rather than treating unverified entries as provider-confirmed. Reconcile each legacy payment against trusted statements before setting its status to `completed`.
- Admin actions that change member status, loans, withdrawals, or SACCO settings are recorded in the admin audit log, together with asynchronous M-Pesa payout results. Blocked, failed, and uncertain payout outcomes are included. Entries preserve actor ID/name, target, time, outcome, status changes, IP address, and browser user-agent; setting values and request payloads are not copied into the log. Application-level edits/deletes are prohibited, and no automatic retention cleanup is configured. The SACCO should approve a formal retention/privacy policy and restrict database and backup access. Admin and member communication currently uses in-app notifications; email/SMS delivery requires separate provider setup and testing.

## Before accepting live funds

This checkout is configured for M-Pesa sandbox by default. A sandbox test is not a live payment readiness check. Before switching `MPESA_ENV` to `production`, provision and verify live Daraja credentials, registered HTTPS callbacks, B2C permissions/credentials, reconciliation procedures, and a real end-to-end test under SACCO supervision. Production email is also not configured until the hosting SMTP provider supplies its settings; password-reset delivery must be tested before launch.

The configured loan rules are 12% flat interest rounded to the nearest whole shilling, a maximum loan of three times settled savings, and equal monthly installments due on the 25th. The first due date is the next 25th strictly after confirmed disbursement. Payments are allocated oldest installment first; the overdue reports include only unpaid amounts whose due date has passed. Grace periods and late fees are not configured. Active legacy loans without an installment ledger require reconciliation by SACCO staff; the system does not invent due dates for them.

Admin dashboard, date-based lists, and reports support date ranges, month, and year filters; no filter means all available history. Filters can be combined. Financial events are dated by confirmation/disbursement when available, with legacy transactions falling back to their creation date; overdue installments are filtered by due date. Dashboard totals explicitly labeled all-time/current remain snapshots rather than period totals. Reported interest is recognized only for fully repaid loans and capped at the configured 12% flat-interest contract amount; confirm this convention with the SACCO's accounting policy before using it as a financial statement.

## Validation

```sh
php artisan test
npm run build
```
