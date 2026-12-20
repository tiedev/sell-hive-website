# sell-hive website

Sell Hive was developed to improve the cash point on board game flea market of Bremer Spieletage.
Multiple sellers are able to add their items (in our case board games) on this website.
On an event (in our case Bremer Spieletage) every seller can bring in their items.
All items can paid on a single cash point with an electronic register.

## Architecture

| Part     | Directory   | Technology                                   | Purpose                                              |
|----------|-------------|----------------------------------------------|------------------------------------------------------|
| Frontend | `frontend/` | Vue 3, TypeScript, Vite, Bootstrap 5         | user interface (single page application)             |
| Backend  | `backend/`  | PHP 8.3, Slim 4, Propel, MariaDB             | REST API (`/backend/...`), API docs (`/api`), PDFs   |

The frontend only talks to the backend via the JSON REST API. In production both are delivered from the same
web server and directory (same origin): the frontend as static files (`index.html`, `assets/`, `img/`, `data/`),
everything else goes to `index.php` (see `backend/public/.htaccess`). Same origin means the PHP session cookie works without
CORS or cross-site cookie settings, and nothing else has to be hosted. PHP is not involved in delivering the frontend.

The backend (`backend/`) is a Composer project of its own; Docker configuration (`compose.yaml`, `docker/`) and the
scripts for development and deployment (`scripts/`, `.run/`) stay in the project root:

| File / directory              | Content                                                                     |
|-------------------------------|-----------------------------------------------------------------------------|
| `composer.json`, `.lock`      | PHP dependencies and all build steps (see *Composer scripts*)               |
| `config/`                     | Propel: database schema (`schema.xml`) and connection (`propel.xml.dist`)   |
| `public/`                     | web root: `index.php` (routes), `.htaccess`, application configuration      |
| `public/controller/`          | REST endpoints with their OpenAPI annotations                               |
| `public/service/`, `entity/`  | business logic (fees, mails, PDFs, validation) and data structures          |
| `public/propel/model/`        | Propel model classes (`Base/`, `Map/` are generated)                        |
| `public/templates/`           | Twig templates: mails, Swagger UI page                                      |
| `tests/`, `phpunit.xml.dist`  | PHPUnit tests; HTTP requests (`*.http`) and SoapUI project for manual tests |
| `scripts/clean-dir.php`       | helper of the composer scripts                                              |

## Service Description

### API documentation

All endpoints of the REST API are documented with OpenAPI annotations in the controllers (`backend/public/controller/`,
shared schemas in `backend/public/entity/` and `SwaggerController`) and shown by Swagger UI on `<base url>/api`
(locally http://localhost:8080/api, raw: `/swagger.json`). `<base url>` is the URL of the website including
`common.basePath`. A new or changed endpoint needs its annotation, otherwise it is missing there.

### Cashpoint Connection

The electronic cash registers use these endpoints (group *cashpoint* in the API documentation, with request and
result formats and errors). `{secret}` is the shared secret of the cashpoints (setting on the page *Einstellungen*,
generated at the first start) or the own secret of a cashpoint (page *Kassen*); a call with an invalid secret is
answered with HTTP status 403. With its own secret, the sales of a cashpoint are stored with it (sales log) and it
can take card payments.

| Call                                                | Purpose                                                    |
|-----------------------------------------------------|------------------------------------------------------------|
| `GET /backend/cashpoint/export/sellers/{secret}`    | all sellers                                                |
| `GET /backend/cashpoint/export/items/{secret}`      | all items                                                  |
| `POST /backend/cashpoint/confirm/transfer/{secret}` | items handed over to the flea market (state `transfered`)  |
| `POST /backend/cashpoint/confirm/sold/{secret}`     | items sold (state `sold`), stored in the sales log         |
| `GET /backend/cashpoint/self/{secret}`             | the cashpoint of the secret, card payment possible         |
| `POST /backend/cashpoint/payment/{secret}`          | start a card payment at the SumUp Solo of the cashpoint    |
| `GET /backend/cashpoint/payment/{secret}/{id}`      | status of the card payment (ask until no longer `pending`) |
| `DELETE /backend/cashpoint/payment/{secret}/{id}`   | cancel the card payment at the Solo                        |

Every report of sold items is stored in the sales log (tables `sale_report` and `sale_report_item`, admin page
*Verkaufslog*): time, IP address of the cashpoint and each reported id with its result and the item (name, price,
seller) at that time – including unknown, invalid and repeated ids. An item reported again keeps the sold time of
its first report. The former fields `item_ids` (ids without donation, answered with HTTP status 400 now) and
`analog_items` (items without registration, ignored) are not supported anymore.

### Card payments with SumUp (optional)

The cashpoints can take card payments at a **SumUp Solo** (SumUp Cloud API; the SumUp Air is not supported). Set up:

1. Page *Einstellungen*, section *Kartenzahlung mit SumUp*: API key, merchant code, app id and affiliate key of the
   SumUp account (created in the SumUp developer portal). Empty: no card payments, everything works as before.
2. Page *Kassen*: create a cashpoint per cash register, enter its own secret in the cash register. Pair the Solo
   terminals with the code they show (logged out Solo: Connections › API › Connect, valid for 5 minutes) and assign
   one to each cashpoint (a Solo belongs to one cashpoint at most). The page shows the state of the terminals and the
   last card payments.

Flow (`PaymentService`):

1. The cashpoint sends the items (`{"items": [{"id": 3}, {"id": 4, "donation": 150}]}`) to
   `POST /backend/cashpoint/payment/{secret}`. Only if every item can be sold (same rules as `confirm/sold`), the
   items are **reserved** for this payment and the amount (prices and donations) goes to the Solo of the cashpoint;
   otherwise HTTP 409 with the result of each item. While reserved, other cashpoints get the result `reserved` for
   these items (cash and card), except `multi_sale` items.
2. The cashpoint asks `GET /backend/cashpoint/payment/{secret}/{id}` about every 2 seconds until the status is no
   longer `pending`. The backend learns the result by the webhook of SumUp (`POST /backend/sumup/webhook`, the
   `return_url` of the checkout; only set if the backend is called over HTTPS, as SumUp calls only public HTTPS URLs)
   and asks SumUp itself while the cashpoint asks (at most every 2 seconds per payment). The webhook is only a hint:
   the result is always looked up at SumUp.
3. `successful`: the items are sold, the sales log shows the report with the cashpoint and the card payment.
   `failed`: declined, cancelled (`DELETE …/payment/{secret}/{id}`, possible while the Solo waits for the card or
   PIN) or not started at the Solo within 2 minutes; the reservation ends. `error`: SumUp did not accept the payment,
   e.g. Solo offline (`reader_offline`) or a payment started at it within the last minute (`reader_busy`).

A reservation ends after 5 minutes at the latest. Payments are booked under a database lock, so a webhook and a
status request at the same time sell the items only once. Cash sales of a cashpoint keep using `confirm/sold`.
For tests against a mock server, the configuration `sumup.baseUrl` changes the base URL of the SumUp API.

### Seller profile

Sellers register with mail address, desired number of items and the contract only. After the login they enter first
name, name, street, house number, postal code, city and IBAN on the page *Meine Daten* (first menu entry, start page
as long as a field is missing). The mail address can not be changed there; the other fields can be changed until the
first item of the seller is marked as handed over (`transfered`). Every field may be left empty and completed later.
The IBAN is checked with its check digits and stored without spaces. The admin sees the data in the dialog
*Verkäufer bearbeiten* (read only). Until a seller has entered a name, mails greet without name and lists (sales
log, item list, cashpoint export) show the mail address instead.

### Login "angemeldet bleiben"

With the checkbox *angemeldet bleiben* on the login form, the browser keeps the login in an HttpOnly cookie
(`sellhive_login`, SameSite=Lax, Secure over HTTPS). Without session, the backend logs the user in again with it.
The saved login ends with the active logout, after its lifetime from the login (configuration `login.rememberAdmin`,
default `PT2H`, and `login.rememberSeller`, default `P7D`, as ISO 8601 durations), when the seller requests a new
password or is deleted, and for the admin when `admin.active` is off. The table `login_token` keeps only the SHA-256
hash of the secret part of the cookie. The session cookie itself is HttpOnly and SameSite=Lax as well.

### Settings

The admin manages on the page *Einstellungen* (stored in the table `config`, a setting never saved has the default
value in brackets):

- **website**: online (yes) – offline the website shows only a notice and a login for the admin, who can still use
  all pages; registration possible (no); test mode until a day (none) – the start page shows the test mode notice
  with this date up to and including the day, then it disappears by itself
- **notices on the start page**: many registrations (no), no more limit increases (no)
- **limit of the sellers**: the maximum desired number of items (300; registration, and how many more than entered
  in a limit request), the limit granted at once on the registration (10; a higher request goes to the admin by
  mail, the start page names this number) and the day after which the limit of new sellers is reset to their number
  of items (no reset; job `DELETE /backend/seller/limit/{secret}`)
- **prices of the items**: optional minimum and maximum price (none; steps of 50 cent). Without them only the
  technical limits apply: 0,50 € (steps of 50 cent) to 327,50 € (the column `item.price` is a `SMALLINT`). The limits
  are checked when an item is created or changed; prices saved before stay, but when the seller changes such an item
  (also only another field) the price has to be adjusted. The item list marks such prices, the price fields step
  within the limits with the arrow keys
- **card payments with SumUp**: API key, merchant code, app id and affiliate key of the SumUp account (empty: no
  card payments, see *Card payments with SumUp*); API key and affiliate key are hidden like passwords and masked in
  the log
- **access keys**: the preshared secrets `{secret}` of the cashpoint endpoints and of the job
  `DELETE /backend/seller/limit/{secret}`; a secret never saved is generated at once (40 hex digits), so the endpoints
  are never open. 8 to 128 characters: letters, digits and `. _ ~ -` (they are part of the URL path). The page shows
  the resulting URLs; the keys are hidden like passwords and can be shown, copied and generated anew (icon
  buttons with tooltip; replacing a key asks first, new values take effect when saved). The API never sends them to the frontend except to the admin; the log masks them.
- **SEPA credit transfer**: account holder, IBAN and optional BIC of the organizer and the remittance information of
  the payouts (see below)
- **settlement PDF**: organizer with address, title, notice below the items, VAT rate contained in the fees (default
  19: "inkl. 19 % MwSt." after both fees and a VAT column in the overview; 0: neither) and the date of the transfer (empty: without date) of the
  settlements (see below)

Formerly these were the section `context`, `cashpoint.secret` and `seller.limit.*` of the configuration
file, which are not read anymore. `context.itemsTransferred` (no changes of items after the import into the
cashpoint) was dropped: items are protected by their state – only items not yet labeled can be changed or deleted.

### Reset of the data

At the end of the page *Einstellungen* the admin can delete all operational data, e.g. after the test phase before
the real registration starts: all sellers with their print settings and PDFs (directory `pdf/`), all items, all sales
the sales log and the card payments. The settings, the fee rules and the cashpoints stay unchanged. The dialog requires the
confirmation word `ZURÜCKSETZEN`; the word is checked only in the frontend, the endpoint `DELETE /backend/data`
only requires the admin session (`DataResetService`). The rows are deleted in one transaction, the tables are not
truncated: the ids go on, so a session of a deleted seller can never belong to a new seller. A seller still logged
in is logged out with the next request (`index.php`). It cannot be undone – make a backup of the
database first if the data may still be needed.

### Donations and multiple sales

The admin enables per seller (dialog *Verkäufer bearbeiten*) that the seller may mark items that

- accept a **donation** (`donation`): the cashpoint may report any amount in addition to the price, and / or
- can be **sold more than once** (`multi_sale`, e.g. self-made items): every report of the cashpoint is a sale.

Both can be enabled for a seller and marked for an item at the same time. A mark only takes effect while it is
enabled for the seller: if the admin revokes it, the marks of the items stay, but have no effect (the items export
shows the effective marks).

The cashpoint reports every sold item in `items`, the donation (cent) is optional:
`items: [{"id": 3}, {"id": 4, "donation": 150}]`. A donation
for an item that accepts none is not sold (result `donation_denied`), so the cashpoint can report it again without
donation. Every sale is stored in the table `item_sale` with the price at that time and its donation; `item.sold`
is the time of the first sale.

### Fees

The admin defines the fees for items on the page *Gebühren* (table `fee_rule`). A rule has a type, a price range and
a fixed fee and / or a fee in percent of the price. The type is either

- *Einstellgebühr* (`listing`): due for every item of a seller, sold or not, or
- *Verkaufsgebühr* (`sale`): due for every sale, calculated on the price plus the donation of the sale.

For each type, the fee of an item is the sum of **all** rules of this type whose range contains the price of the
item, rounded to full cent (`FeeService`). A range covers prices over *from* (exclusive) up to *to* (inclusive);
without *to* it has no upper limit. Example for listing fees:

| Price range        | Fixed fee | Percent | Fee for 4 € | Fee for 20 € | Fee for 60 € |
|--------------------|-----------|---------|-------------|--------------|--------------|
| over 0 € to 5 €    | –         | 3 %     | 0,12 €      |              |              |
| over 5 € to 100 €  | 0,50 €    | –       |             | 0,50 €       | 0,50 €       |
| over 50 € to 120 € | –         | 7 %     |             |              | 4,20 €       |
| **sum**            |           |         | **0,12 €**  | **0,50 €**   | **4,70 €**   |

Sellers see their listing and sale fees, revenue (prices of the sales), donations and profit (revenue + donations −
all fees) on the page *Abrechnung*; an item sold more than once has its listing fee once and a sale fee per sale.
The item list (PDF) for the handover shows the sum of the listing fees, plus a hint if there are sale fees.
Without rules there is no fee.

### SEPA credit transfer of the payouts

On the page *Verkaufslog* the admin exports the payouts to the sellers as one SEPA credit transfer file
(*SEPA-Export*), which is uploaded in the online banking as a batch transfer:

- every seller gets the profit of the page *Abrechnung* (revenue + donations − fees), if it is positive and the
  seller has entered name and IBAN (page *Meine Daten*); the dialog lists the transfers and the sellers without
  one with the reason (no balance, name or IBAN missing), IBANs shortened
- format ISO 20022 `pain.001.001.09` (current standard of the German banks), one payment with batch booking,
  execution date chosen in the dialog (today up to one year ahead); the account of the organizer (settings) is
  needed, without BIC the file is IBAN only (`NOTPROVIDED`)
- names and remittance information are converted to the SEPA character set (`ä` → `ae`, accents removed, `&` → `+`,
  other characters dropped) and cut to 70 / 140 characters; the remittance information ends with the seller number,
  the end-to-end id is `SELLHIVE-<seller number>`
- the file always contains all payouts of the current state: generating and submitting it twice transfers twice
- endpoints `GET /backend/sales/sepa` (preview) and `GET /backend/sales/sepa/xml?execution_date=YYYY-MM-DD`;
  the log contains only number and sum of the transfers. A unit test validates the file against the official schema
  (`backend/tests/fixtures/pain.001.001.09.xsd`, from iso20022.org)

### Settlement PDF

The button *Abrechnungen (PDF)* on the page *Verkaufslog* creates one PDF with

- an overview of all sellers with items (landscape): number, name, IBAN, revenue, donations (only if there are any),
  listing fees and sale fees (incl. VAT), the VAT contained in both (fees × rate / (100 + rate), rounded per seller)
  and the transfer amount (a dash without transfer), with sums; a missing name or IBAN is shown in a line below
  the seller
- then the settlement of every seller (portrait), each starting on a new page, so it can be handed out: address of
  the seller (page *Meine Daten*), items with
  price and status (sold, sold n times, returned, not handed over), revenue, donations, listing fees, sale fees and
  payout amount, and the sentence of the transfer with the IBAN – or why there is none

The page *Verkäufer* creates the settlement of one seller (icon next to the pencil). The amounts are the same as on
the page *Abrechnung* and in the SEPA export (`SettlementReportService`); the texts come from the settings. Endpoints
`GET /backend/sales/settlements/pdf` and `GET /backend/seller/{id}/settlement/pdf` (admin); the PDF is not stored.

## Development

Only [Docker](https://www.docker.com/products/docker-desktop/) is required. PHP, Composer, Apache,
MariaDB and Node.js run in containers (see `compose.yaml` and `docker/php/Dockerfile`).

### Start (one click in IntelliJ)

The run configurations in `.run/` are picked up by IntelliJ automatically (run configuration dropdown, top right):

| Run configuration | What it does                                                                                     |
|-------------------|--------------------------------------------------------------------------------------------------|
| **Local: Start**  | starts Docker Desktop if needed, starts the containers (incl. the frontend dev server), installs dependencies, generates the propel config/model, initializes the database on first start (only if it has no tables) and opens Website, API docs, Mailpit and phpMyAdmin in the browser |
| **Local: Build**  | runs `composer build` (install, propel config/sql/model, unit tests) in the `app` container (started without database if needed), the frontend build (type check + vite build) and syncs `vendor` for IntelliJ; shows success / failure by exit code |
| **Local: Logs**   | follows the application logs live                                                                |
| **Local: Stop**   | stops the containers (data is kept)                                                              |

`Local: Start` runs `scripts/dev-start.ps1`. It can be run repeatedly and also works without IntelliJ:

```
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/dev-start.ps1 [-NoBrowser]
```

### Start (manually)

```
docker compose up -d                       # start all containers
docker compose exec app composer build     # install dependencies, generate propel config/model, run tests
docker compose exec app composer db:init   # create tables in the (empty) dev database - drops existing tables!
```

### Test data

```
docker compose exec app php scripts/dev-testdata.php
```

creates 8 sellers (mail `<name>@testdaten.example`, password `test1234`, e.g. `anna.schmidt@testdaten.example`) with
items in every state (created, labeled, handed over, sold), open limit requests, donations, multiple sales and a sales
log with special cases (already sold, unknown, invalid, donation denied). It can be run repeatedly: it replaces only its
own data (sellers `@testdaten.example`, sales reports from `192.0.2.10`); other sellers, fee rules and settings stay.
It runs only with `APP_ENV=dev` and the local database container (`host=db` in `DB_DSN`), never against production.

### Local services

| Service       | Access                                                                         |
|---------------|--------------------------------------------------------------------------------|
| Website       | http://localhost:5173 (admin login: mail `admin`, password `admin`)            |
| REST API      | http://localhost:8080 (API docs: http://localhost:8080/api)                    |
| Mails         | http://localhost:8025 (Mailpit catches all outgoing mails)                     |
| phpMyAdmin    | http://localhost:8081 (logged in automatically as root)                        |
| Database      | `localhost:3306`, database/user/password `sellhive`, root password `root`      |
| Cashpoint API | secret on the page *Einstellungen* (generated), e.g. `/backend/cashpoint/export/sellers/{secret}` |

Ports can be changed with the environment variables `FRONTEND_PORT`, `APP_PORT`, `DB_PORT`, `MAILPIT_PORT` and `PMA_PORT`.

### Frontend

The frontend (`frontend/`) is a Vue 3 single page application written in TypeScript and built with Vite.

| File / directory          | Content                                                                        |
|---------------------------|--------------------------------------------------------------------------------|
| `src/api.ts`, `types.ts`  | all calls of the REST API and their data structures                            |
| `src/router.ts`           | pages (hash URLs like `#/items`) and which role (guest / seller / admin) may see them |
| `src/session.ts`          | logged in role and the frontend settings (`GET /backend/configuration/context`) |
| `src/views/`              | pages; `src/components/` dialogs                                               |
| `public/`                 | static files (images, PDF templates), referenced relatively (`img/...`)         |

The container `frontend` runs the Vite dev server on http://localhost:5173 with hot reload: changes in
`frontend/src` show up in the browser immediately. It forwards `/backend`, `/pdf`, `/api` and `/swagger.json` to the
`app` container, so the browser only sees one origin, as in production. On the first start it installs the npm
packages into `frontend/node_modules` (also used by IntelliJ for code completion), which takes a while.

```
docker compose logs -f frontend                                                    # dev server log
docker compose run --rm --no-deps frontend npm run build                           # type check + build into frontend/dist
docker compose run --rm --no-deps frontend npm test                                # unit tests (Vitest, src/**/*.test.ts)
docker compose run --rm --no-deps frontend npm install <package>                   # add a package
```

The base URL of the REST API can be set at build time with `VITE_API_BASE_URL` (default: same origin and directory).
The backend would then additionally need CORS headers and a `SameSite=None` session cookie.

### Logs

The application logs (monolog, level `DEBUG` in dev) go to the Apache error log, i.e. to the log of the `app` container:

```
docker compose logs -f app                                 # follow live (Ctrl+C to stop), or run configuration 'Local: Logs'
docker compose logs -f --tail 50 app                       # only the last 50 lines, then follow
docker compose logs -f app | Select-String "sell-hive"     # only application logs, without Apache access lines (PowerShell)
docker compose logs -f app | Select-String "ERROR"         # only errors
docker compose logs -f                                     # all containers
```

Alternatively: Docker Desktop → *Containers* → `sell-hive` → `app` → *Logs*,
or the IntelliJ *Services* tool window (`Alt+8`) with a Docker connection.

### Mails

All mails sent by the application are caught by Mailpit and shown on http://localhost:8025 –
the inbox updates live, nothing is delivered for real. *Delete all* clears it between tests.

The sender address must look like a real domain (e.g. `@example.org`); PHPMailer rejects addresses
like `@localhost` and the mail is not sent at all. If a mail does not arrive, the log shows why:

```
docker compose logs -f app | Select-String "mail"          # look for "mailing failed"
```

### Dependencies (`backend/public/vendor`)

The container uses `backend/public/vendor` from a Docker volume, not from the Windows file system: reading the
~5000 PHP files through the Docker Desktop file sharing made every request take ~10 s (now ~0.1 s).

`backend/public/vendor` on Windows is only a **copy for IntelliJ** (autocompletion, debugging into libraries).
`Local: Start` and `Local: Build` update it automatically when the installed packages changed
(takes about a minute). After running composer commands manually (e.g. `composer update`):

```
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/sync-vendor.ps1 [-Force]
```

Changes to files in `backend/public/vendor` on Windows have no effect on the application.
To reinstall everything from scratch: `docker compose down`, `docker volume rm sell-hive_vendor`, `Local: Start`.

### Debugging (Xdebug)

The `app` container contains Xdebug 3 (`docker/php/xdebug.ini`). It connects to IntelliJ on port 9003 only for
requests that ask for it (trigger), so normal requests are not slowed down.

One-time setup in IntelliJ:

0. IntelliJ IDEA Ultimate: install the **PHP** plugin (JetBrains) from the Marketplace – it is not bundled
1. *Settings → PHP → Debug*: Xdebug port `9003` (default)
2. *Settings → PHP → Servers*: add a server named **`sell-hive`** (must match `PHP_IDE_CONFIG` in `compose.yaml`),
   host `localhost`, port `8080`, debugger Xdebug, *Use path mappings*: project root → `/app`
   (alternatively IntelliJ offers to create it on the first incoming connection)
3. Browser extension *Xdebug helper* (Chrome / Firefox), IDE key irrelevant – it sets the trigger cookie

Debugging:

1. IntelliJ: *Run → Start Listening for PHP Debug Connections* (telephone icon)
2. Browser: enable debugging in the Xdebug helper (sets the cookie for all requests incl. AJAX),
   or append `?XDEBUG_TRIGGER=1` to a URL
3. Set breakpoints and reload the page

CLI (e.g. a PHPUnit test):

```
docker compose exec -e XDEBUG_TRIGGER=1 app php public/vendor/bin/phpunit
```

Xdebug can be switched off completely with `XDEBUG_MODE=off` (e.g. in a `.env` file next to `compose.yaml`)
and `docker compose up -d`. For the production build it is always off.

If no connection arrives in IntelliJ: allow IntelliJ in the Windows firewall (private networks).

### Application configuration

The configuration is merged from these files in `backend/public/`:

1. `config.dist.yaml` – defaults (versioned); secrets are `need2configure`, the app refuses to start until they are set
2. `config.dev.yaml` – local development values (versioned), **only loaded if `APP_ENV=dev`**, which `compose.yaml` sets
3. `config.yaml` – local overrides / production values (not versioned)

For production create `config.yaml` on the server (next to `index.php`) with all `need2configure` values.
`config.dev.yaml` is ignored there because `APP_ENV` is not set.

### Composer scripts

All build steps are composer scripts (`backend/composer.json`), run them with `docker compose exec app composer <script>`
(the working directory of the container is `backend/`, all paths below are relative to it):

| Script           | Description                                                          |
|------------------|----------------------------------------------------------------------|
| `build`          | `composer install`, propel config/sql/model, unit tests              |
| `build:prod`     | `composer install --no-dev`, propel config/sql/model                 |
| `test`           | PHPUnit tests in `backend/tests/`                                    |
| `propel:config`  | generate `public/propel/config.php` (+ `loadDatabase.php`)           |
| `propel:sql`     | generate SQL from `config/schema.xml` into `public/propel/sql`       |
| `propel:model`   | clean and regenerate the propel model classes                        |
| `propel:diff`    | generate a migration diff (schema.xml vs. database)                  |
| `propel:migrate` | apply generated migrations                                           |
| `db:init`        | create all tables from `schema.xml` (drops existing tables!)         |

`composer list` shows all of them with descriptions.

### Database configuration

`backend/config/propel.xml.dist` reads the connection from the environment variables
`DB_DSN`, `DB_USER`, `DB_PASSWORD` and `DB_CONNECTION_CLASS`.
For development they are set in `compose.yaml`, no local `backend/config/propel.xml` is needed.

### Production build & deployment

Copy `.env.prod.dist` to `.env.prod` (not versioned) and enter the production database credentials and the
FTP access. If a value contains `$`, put it in single quotes.

| Run configuration          | What it does                                                                      |
|----------------------------|-----------------------------------------------------------------------------------|
| **Prod: Deploy (dry run)** | builds and connects to the server, but only shows which files would be uploaded   |
| **Prod: Deploy**           | builds and uploads – asks for confirmation (type `deploy`)                        |

Both run `scripts/deploy-prod.ps1` (`-DryRun` for the dry run), which can also be used without IntelliJ:

```
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/deploy-prod.ps1 [-DryRun]
```

Steps:

1. **Checks** – Docker running, all values in `.env.prod` configured; shows version (branch / commit),
   uncommitted changes (they are deployed, too!), database and target
2. **Copy** the project into `build/prod` (not versioned) – the working directory and the local dev
   environment stay untouched
3. **Build** there with `composer build:prod`: `composer install --no-dev`, propel config / sql / model with the
   production database (container `prod-build`)
4. **Build the frontend** with `npm ci` and `npm run build` (container `frontend-build`) and copy
   `build/prod/frontend/dist` into `build/prod/backend/public`, next to `index.php`
5. **Upload** `build/prod/backend/public` via FTPS (`FTP_SSL=false`: plain FTP) with `lftp` (container `ftp-upload`)

Upload rules:

- only new and changed files are uploaded, **nothing is deleted** on the server; files that are not needed anymore
  stay there (e.g. old `assets/*.js` of earlier frontend builds, or `bootstrap/`, `js/`, `custom.css` and
  `templates/content`, `templates/modal` of the former Twig user interface) and can be deleted by hand
- never uploaded and never touched on the server: `config.yaml`, `config.dev.yaml`, `pdf/`, `twigcache/`,
  `propel/sql/`, `propel/diff/`
- the server needs its own `config.yaml` with the production values (see *Application configuration*)

After each run (also the dry run) the complete production build is available in `build/prod/backend/public`,
e.g. to check it or to upload it manually.

### Database changes in production

The deployment does not change the production database. Schema changes in `backend/config/schema.xml` have to be applied
by hand (e.g. with phpMyAdmin of the hoster), directly after the deployment of the code that needs them:

| Change                                   | SQL                                       |
|------------------------------------------|-------------------------------------------|
| item notes removed (field `comment`)     | `ALTER TABLE item DROP COLUMN comment;`   |
| fee rules (table `fee_rule`)             | see below                                 |
| sales log (tables `sale_report`, `sale_report_item`) | see below                     |
| donations and multiple sales (table `item_sale`, new columns) | see below            |
| seller profile (address, IBAN; name optional) | see below                            |
| settings (table `config`, if missing)    | see below                                 |
| login "angemeldet bleiben" (table `login_token`) | see below                          |
| cashpoints and card payments (tables `cashpoint`, `payment`, `payment_item`, column `sale_report.fk_cashpoint_id`) | see below |

Until the column is dropped, adding items fails (in strict SQL mode, the MariaDB / MySQL default): the column is
still `NOT NULL` without default, and the new code does not fill it anymore. Dropping it deletes all stored notes.

Fee rules: until the table exists, the item list (PDF), the page *Abrechnung* and the page *Gebühren* fail. After
creating it, define the rules on the page *Gebühren*; without rules there is no fee.

```sql
CREATE TABLE fee_rule
(
    id          INTEGER                NOT NULL AUTO_INCREMENT,
    type        VARCHAR(16)  DEFAULT 'listing' NOT NULL,
    price_from  INTEGER      DEFAULT 0 NOT NULL,
    price_to    INTEGER,
    fixed_fee   INTEGER      DEFAULT 0 NOT NULL,
    percent_fee DECIMAL(5,2) DEFAULT 0 NOT NULL,
    created_at  TIMESTAMP NULL,
    updated_at  TIMESTAMP NULL,
    PRIMARY KEY (id)
) ENGINE = InnoDB;
```

Sales log: until the tables exist, the cashpoint cannot report sold items (HTTP 500, nothing is stored) and the page
*Verkaufslog* fails.

```sql
CREATE TABLE sale_report
(
    id         INTEGER NOT NULL AUTO_INCREMENT,
    client_ip  VARCHAR(45),
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    INDEX sale_report_created_at (created_at)
) ENGINE = InnoDB;

CREATE TABLE sale_report_item
(
    id                INTEGER     NOT NULL AUTO_INCREMENT,
    fk_sale_report_id INTEGER     NOT NULL,
    reported_id       VARCHAR(32) NOT NULL,
    result            VARCHAR(16) NOT NULL,
    item_id           INTEGER,
    seller_id         INTEGER,
    item_name         VARCHAR(128),
    item_price        SMALLINT,
    created_at        TIMESTAMP NULL,
    updated_at        TIMESTAMP NULL,
    PRIMARY KEY (id),
    INDEX sale_report_item_item_id (item_id),
    INDEX sale_report_item_fi_832a6c (fk_sale_report_id),
    CONSTRAINT sale_report_item_fk_832a6c
        FOREIGN KEY (fk_sale_report_id) REFERENCES sale_report (id) ON DELETE CASCADE
) ENGINE = InnoDB;
```

Donations and multiple sales: until the columns and the table exist, reporting sold items, the items export, the
page *Abrechnung* and the seller management fail. The `INSERT` creates one sale for every item sold so far (with its
current price), so that the page *Abrechnung* still shows them.

```sql
ALTER TABLE seller
    ADD donation_enabled   TINYINT(1) DEFAULT 0 NOT NULL AFTER limit_request,
    ADD multi_sale_enabled TINYINT(1) DEFAULT 0 NOT NULL AFTER donation_enabled;

ALTER TABLE item
    ADD donation   TINYINT(1) DEFAULT 0 NOT NULL AFTER sold,
    ADD multi_sale TINYINT(1) DEFAULT 0 NOT NULL AFTER donation;

ALTER TABLE sale_report_item
    ADD donation INTEGER DEFAULT 0 NOT NULL AFTER item_price;

CREATE TABLE item_sale
(
    id                     INTEGER NOT NULL AUTO_INCREMENT,
    fk_item_id             INTEGER NOT NULL,
    fk_sale_report_item_id INTEGER,
    price                  INTEGER NOT NULL,
    donation               INTEGER DEFAULT 0 NOT NULL,
    created_at             TIMESTAMP NULL,
    updated_at             TIMESTAMP NULL,
    PRIMARY KEY (id),
    INDEX item_sale_fi_44755e (fk_item_id),
    INDEX item_sale_fi_991a4f (fk_sale_report_item_id),
    CONSTRAINT item_sale_fk_44755e
        FOREIGN KEY (fk_item_id) REFERENCES item (id),
    CONSTRAINT item_sale_fk_991a4f
        FOREIGN KEY (fk_sale_report_item_id) REFERENCES sale_report_item (id) ON DELETE SET NULL
) ENGINE = InnoDB;

INSERT INTO item_sale (fk_item_id, price, donation, created_at, updated_at)
    SELECT id, price, 0, sold, sold FROM item WHERE sold IS NOT NULL;
```

Seller profile: until the columns exist, the seller management, the login status and the page *Meine Daten* fail;
until the names are optional, registering fails (the registration does not ask for the name anymore).

```sql
ALTER TABLE seller
    MODIFY last_name VARCHAR(64) NULL,
    MODIFY first_name VARCHAR(64) NULL,
    ADD street       VARCHAR(128) NULL AFTER first_name,
    ADD house_number VARCHAR(16)  NULL AFTER street,
    ADD zip          VARCHAR(10)  NULL AFTER house_number,
    ADD city         VARCHAR(64)  NULL AFTER zip,
    ADD iban         VARCHAR(34)  NULL AFTER city;
```

Settings: the table `config` is in the schema since 2024, but may be missing in an older production database;
`IF NOT EXISTS` makes the statement harmless otherwise. Until the table exists, registering, limit requests, the
frontend start (`GET /backend/configuration/context`) and the page *Einstellungen* fail. After the deployment,
check the values on the page *Einstellungen*: the former values of the server's `config.yaml`
(section `context`, `cashpoint.secret`, `seller.limit.*`) are not taken over and can be removed there; without
saved settings the website is online and registering is not possible. **The secrets are generated anew**: enter the
former values of `cashpoint.secret` / `seller.limit.secret` there, or configure the cashpoint and the scheduled job
with the new ones (both shown as URL on the page).

```sql
CREATE TABLE IF NOT EXISTS `config`
(
    `id` INTEGER NOT NULL AUTO_INCREMENT,
    `key` VARCHAR(64) NOT NULL,
    `value` VARCHAR(256) NOT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE INDEX `config_key_unique` (`key`)
) ENGINE=InnoDB;
```

Login "angemeldet bleiben": until the table exists, logins with the checkbox fail (500); logins without it work.

```sql
CREATE TABLE `login_token`
(
    `id` INTEGER NOT NULL AUTO_INCREMENT,
    `fk_seller_id` INTEGER,
    `selector` CHAR(24) NOT NULL,
    `validator_hash` CHAR(64) NOT NULL,
    `expires_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE INDEX `login_token_selector_unique` (`selector`),
    INDEX `login_token_fi_81c4f6` (`fk_seller_id`),
    CONSTRAINT `login_token_fk_81c4f6`
        FOREIGN KEY (`fk_seller_id`) REFERENCES `seller` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Cashpoints and card payments: until the tables exist, the sales log, the page *Kassen* and reports of sold items
fail (`confirm/sold` stores the cashpoint and checks reservations).

```sql
CREATE TABLE `cashpoint`
(
    `id` INTEGER NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(64) NOT NULL,
    `secret` VARCHAR(128) NOT NULL,
    `sumup_reader_id` VARCHAR(64),
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE INDEX `cashpoint_secret_unique` (`secret`)
) ENGINE=InnoDB;

ALTER TABLE `sale_report`
    ADD `fk_cashpoint_id` INTEGER NULL AFTER `client_ip`,
    ADD INDEX `sale_report_fi_969b3e` (`fk_cashpoint_id`),
    ADD CONSTRAINT `sale_report_fk_969b3e`
        FOREIGN KEY (`fk_cashpoint_id`) REFERENCES `cashpoint` (`id`) ON DELETE SET NULL;

CREATE TABLE `payment`
(
    `id` INTEGER NOT NULL AUTO_INCREMENT,
    `fk_cashpoint_id` INTEGER,
    `sumup_reader_id` VARCHAR(64) NOT NULL,
    `client_transaction_id` VARCHAR(64),
    `transaction_code` VARCHAR(32),
    `amount` INTEGER NOT NULL,
    `donation` INTEGER DEFAULT 0 NOT NULL,
    `status` VARCHAR(16) DEFAULT 'pending' NOT NULL,
    `failure_reason` VARCHAR(255),
    `checked_at` TIMESTAMP NULL,
    `fk_sale_report_id` INTEGER,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE INDEX `payment_client_transaction_id_unique` (`client_transaction_id`),
    INDEX `payment_status` (`status`),
    INDEX `payment_fi_969b3e` (`fk_cashpoint_id`),
    INDEX `payment_fi_832a6c` (`fk_sale_report_id`),
    CONSTRAINT `payment_fk_969b3e`
        FOREIGN KEY (`fk_cashpoint_id`)
        REFERENCES `cashpoint` (`id`)
        ON DELETE SET NULL,
    CONSTRAINT `payment_fk_832a6c`
        FOREIGN KEY (`fk_sale_report_id`)
        REFERENCES `sale_report` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- payment_item
-- ---------------------------------------------------------------------

DROP TABLE IF EXISTS `payment_item`;

CREATE TABLE `payment_item`
(
    `id` INTEGER NOT NULL AUTO_INCREMENT,
    `fk_payment_id` INTEGER NOT NULL,
    `fk_item_id` INTEGER NOT NULL,
    `donation` INTEGER DEFAULT 0 NOT NULL,
    PRIMARY KEY (`id`),
    INDEX `payment_item_fi_c63047` (`fk_payment_id`),
    INDEX `payment_item_fi_44755e` (`fk_item_id`),
    CONSTRAINT `payment_item_fk_c63047`
        FOREIGN KEY (`fk_payment_id`)
        REFERENCES `payment` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `payment_item_fk_44755e`
        FOREIGN KEY (`fk_item_id`)
        REFERENCES `item` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB;
```
