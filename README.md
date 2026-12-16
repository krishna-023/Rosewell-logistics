# Rosewell Logistics Inc. — Laravel Website + Dispatch Portal

This project converts the supplied Rosewell Logistics HTML design into a Laravel 12 application. It keeps the original red / black / silver style and the six website sections, but the dispatch board now stores data in a database and requires staff authentication.

## What's included

### Public website
- Home, Services, About, Request a Quote and Contact pages.
- FTL tri-axle, LTL and straight truck with tailgate service information.
- Responsive layout, mobile navigation, dark-mode-aware colours and the animated road artwork.
- Server-side quote validation and permanent storage in `quote_requests`.
- Every new quote also creates a `dispatch_loads` row with `QUOTED` status, so it is visible in the staff portal.
- Dispatch notification email is sent using the configured Laravel mail transport. Local `MAIL_MAILER=log` writes mail to the application log; it does not send external email.

### Secure dispatch portal
- Staff login only. There is no public registration route.
- Create, edit, copy and soft-delete loads; recently deleted loads can be restored with Undo.
- Work-day and driver filters, search, sortable columns, status-group cards and pagination.
- Original status grouping behaviour: Pending, At pickup, In transit, Delivered and Needs attention.
- Inline status updates, mark applied for payment, select-all and bulk status / payment / delete actions.
- Add load form with sequence, driver, company, load number, status, pickup, delivery, amount, remarks amount and payment flag.
- Paste tab-separated Excel rows; import XLSX, XLS, ODS or CSV; update an existing load using its app ID or the original work-day + load-number + driver match key.
- Export the filtered results as XLSX or CSV and copy visible rows to the clipboard for Excel.
- Outlook email compose, desktop mailto and Outlook calendar compose links for each load; day-summary email link.
- Google Sheets link, import and export/sync endpoints (optional configuration below).

## Requirements

- PHP **8.2 or later** (Laravel 12 requirement). Your PHP 8.2.12 installation meets this requirement.
- Composer 2.
- A database: SQLite for local testing or MySQL 8+ / MariaDB for hosting.
- PHP extensions required by Laravel, plus `curl`, `gd`, `iconv`, `dom`, `fileinfo`, `mbstring`, `simplexml`, `xml`, `xmlreader`, `xmlwriter` and `zip` for Google API / spreadsheet support. Enable `pdo_sqlite` for local SQLite or `pdo_mysql` for MySQL.
- For Google Sheets sync: a Google Cloud project, enabled Google Sheets API and a service-account JSON key.

## Local setup (Windows PowerShell)

Open PowerShell in the project folder. This build is intended for your current XAMPP PHP **8.2.12** CLI. Before installing, verify that `php -v` and `composer -V` both report PHP 8.2.x (or newer):

```powershell
php -v
composer -V
where.exe php
```

Open PowerShell in the project folder:

```powershell
Copy-Item .env.example .env
New-Item -ItemType File -Force database\database.sqlite | Out-Null
composer install
php artisan key:generate
```

Edit `.env` before seeding. Replace `DISPATCH_ADMIN_EMAIL` and `DISPATCH_ADMIN_PASSWORD` with a real administrator email and a strong private password. Then run:

```powershell
php artisan migrate --seed
php artisan serve
```

Open `http://127.0.0.1:8000`. The staff portal is `/dispatch`.

The example `.env` uses SQLite, file sessions, file cache and the synchronous queue so no extra database tables or background worker are needed for a small deployment. For a hosted site, a MySQL database is recommended.

## Hosting / deployment

1. Provision a PHP 8.2+ hosting environment with Composer, the extensions above, and a MySQL database.
2. Upload the full project **outside the public web root** where possible. Set the web server document root to the project's `public/` directory. Do not expose `.env`, `storage/`, `vendor/` or the project root through the web server.
3. Set `.env` values for `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain`, `APP_KEY`, MySQL connection details, mail SMTP details and the dispatch administrator credentials.
4. Run `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, and `php artisan db:seed --force` once.
5. Ensure `storage/` and `bootstrap/cache/` are writable by the PHP process.
6. Run `php artisan storage:link` only if you later add public uploaded assets. The current dispatch imports are processed directly and are not left in a public upload folder.
7. Run `php artisan optimize` after configuration is final. After changing `.env`, run `php artisan config:clear` before rebuilding the cache.

For shared hosting, the hosting control panel must point the domain to the project's `public` directory. If it cannot, ask the hosting provider how to set the Laravel public document root; do not solve this by making the whole Laravel project public.

## Dispatch administrator

There is deliberately no public sign-up. The first admin account is created by the seeder using:

```dotenv
DISPATCH_ADMIN_NAME="Rosewell Administrator"
DISPATCH_ADMIN_EMAIL=your-admin-email@example.com
DISPATCH_ADMIN_PASSWORD=a-long-unique-password
```

The seeder refuses the sample placeholder password. Change these values before running the seed command. To change a password later, use `php artisan tinker` and update the relevant `User` record, or add a private admin-management screen in a future iteration.

## Google Sheets connection (optional)

The portal can both open the Sheet in a new tab and import/export its data through the Google Sheets API. Use a **dedicated tab** in the spreadsheet, named `Dispatch` by default.

1. In Google Cloud Console, create/select a project and enable the Google Sheets API.
2. Create a service account and download its JSON key. Store it privately on the Laravel server at `storage/app/google/service-account.json` (or another private path). Never place the JSON key in `public/`, commit it to Git, or paste its private-key contents into the website.
3. Open the JSON key and copy the `client_email` value. Share your dispatch Google Sheet with that service-account email and give it Editor access.
4. Configure `.env` on the server:

```dotenv
GOOGLE_SHEETS_SPREADSHEET_ID=your_spreadsheet_id
GOOGLE_SHEETS_RANGE=Dispatch!A1:L
GOOGLE_SHEETS_CREDENTIALS=storage/app/google/service-account.json
GOOGLE_SHEETS_URL=https://docs.google.com/spreadsheets/d/your_spreadsheet_id/edit
```

5. Run `php artisan config:clear`, sign in to `/dispatch`, then use **Import from Google Sheet** or **Sync portal to Sheet**.

The integration uses a service account (server-to-server access). The spreadsheet must be shared with the service account. The sheet headers managed by the portal are:

`app_id, work_day, sequence, driver, company, load_number, status, pickup, delivery, amount, remarks_amount, applied_for_payment`

**Important sync behaviour:** importing reads the configured range and updates matching portal rows. Export/sync clears and rewrites the configured range with the active portal loads. It does not merge or preserve formulas/extra columns inside that configured range. Use a dedicated Dispatch tab/range and keep a backup before the first export. The local Laravel database remains the master record; editing the Google Sheet does not instantly change the portal until you import it.

If you only want the portal's **Dispatch portal** navigation item to open an existing Google Sheet, configure `GOOGLE_SHEETS_URL`. The service-account credentials and spreadsheet ID are only required for API import/export.

## Email and Outlook

Per-load Outlook links open a prefilled Outlook email or calendar event, matching the original HTML behaviour. The public quote form also sends a notification to `DISPATCH_EMAIL`. Configure your host's SMTP details in `.env` for actual delivery, for example:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-smtp-username
MAIL_PASSWORD=your-smtp-password
MAIL_SCHEME=smtp
MAIL_FROM_ADDRESS=dispatch@rosewelllogistics.com
MAIL_FROM_NAME="Rosewell Logistics Inc."
DISPATCH_EMAIL=dispatch@rosewelllogistics.com
```

The Outlook deep links are compose links, not automatic sending. A dispatcher reviews and sends the email in Outlook.

## Data tables

- `users`: staff login credentials.
- `quote_requests`: public quote submissions and customer contact details.
- `dispatch_loads`: active dispatch board data, including soft deletes and quote links.

## Validation / checks

Feature tests are included under `tests/Feature`. Run them on a configured PHP environment with the SQLite PDO extension:

```bash
php artisan test
```

This delivery contains the complete Laravel application source and setup files. The project dependency constraints target Laravel 12 and PHP 8.2+. The current execution environment did not include Composer or PHP database/XML/ZIP extensions, so Composer dependency installation, database migrations and browser-level runtime tests could not be executed here. Run the setup and tests above in your hosting/local PHP environment before going live.
