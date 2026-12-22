# Backend

[← Overview](../README.md) · [Frontend](../frontend/README.md) · [Cashpoint app](../cashpoint/README.md)

The backend is the REST API of the website (PHP 8.3, Slim 4, Propel, MariaDB): `/backend/...`, the API documentation
(`/backend/api`) and the PDFs. On the web server it is the directory `backend/` of the website (see
[Architecture](../README.md#architecture)), so all its routes start with `/backend`. It is a Composer project of its own; Docker configuration (`compose.yaml`, `docker/`) and the
scripts for development and deployment (`scripts/`, `.run/`) stay in the project root (see the
[overview](../README.md)). Paths below are relative to the project root unless stated otherwise.

| File / directory              | Content                                                                     |
|-------------------------------|-----------------------------------------------------------------------------|
| `composer.json`, `.lock`      | PHP dependencies and all build steps (see [Composer scripts](#composer-scripts)) |
| `config/`                     | Propel: database schema (`schema.xml`) and connection (`propel.xml.dist`)   |
| `public/`                     | web root: `index.php` (routes), `.htaccess`, application configuration      |
| `public/controller/`          | REST endpoints with their OpenAPI annotations                               |
| `public/service/`, `entity/`  | business logic (fees, mails, PDFs, validation) and data structures          |
| `public/propel/model/`        | Propel model classes (`Base/`, `Map/` are generated)                        |
| `public/templates/`           | Twig templates: mails, Swagger UI page                                      |
| `tests/`, `phpunit.xml.dist`  | PHPUnit tests; HTTP requests (`*.http`) and SoapUI project for manual tests |
| `scripts/`                    | helpers of the composer scripts (`clean-dir.php`, `relative-autoload.php`)  |

## Functions

### API documentation

All endpoints of the REST API are documented with OpenAPI annotations in the controllers (`backend/public/controller/`,
shared schemas in `backend/public/entity/` and `SwaggerController`) and shown by Swagger UI on `<base url>/backend/api`
(locally http://localhost:8080/backend/api, raw: `/backend/swagger.json`). `<base url>` is the URL of the website including
`common.basePath`. A new or changed endpoint needs its annotation, otherwise it is missing there.

### Cashpoint Connection

The electronic cash registers ([cashpoint app](../cashpoint/README.md)) use these endpoints (group *cashpoint* in the
API documentation, with request and result formats and errors). Every call sends the secret of a cashpoint in the
header `X-Cashpoint-Secret` (admin page *Kassen*: one cashpoint per cash register, the secret is generated when it is
created); a call with a missing or invalid secret is answered with HTTP status 403. A header and not the path: the
path is written to the access logs of the web server. The sales are stored with the cashpoint (sales log).

| Call                                                | Purpose                                                    |
|-----------------------------------------------------|------------------------------------------------------------|
| `GET /backend/cashpoint/export/sellers`             | all sellers                                                |
| `GET /backend/cashpoint/export/items`               | all items                                                  |
| `POST /backend/cashpoint/confirm/transfer`          | items handed over to the flea market (state `transfered`)  |
| `POST /backend/cashpoint/confirm/sold`              | items sold (state `sold`), stored in the sales log         |
| `GET /backend/cashpoint/self`                       | the cashpoint of the secret, card payment possible         |
| `POST /backend/cashpoint/payment`                   | start a card payment at the SumUp Solo of the cashpoint    |
| `GET /backend/cashpoint/payment/{id}`               | status of the card payment (ask until no longer `pending`) |
| `DELETE /backend/cashpoint/payment/{id}`            | cancel the card payment at the Solo                        |

Every report of sold items is stored in the sales log (tables `sale_report` and `sale_report_item`, admin page
*Verkaufslog*): time, cashpoint, its IP address and each reported id with its result and the item (name, price,
seller) at that time – including unknown, invalid and repeated ids. An item reported again keeps the sold time of
its first report.

The answer of `confirm/sold` has the result of each reported entry (`results`, in the order of the request), so the
cashpoint can show which item was not sold. Two optional fields make reporting safe over a bad connection:

- `client_sale_id`: id of the sale given by the cashpoint (e.g. a UUID). A sale reported again with the same id (the
  answer got lost and the cashpoint repeats the request, or it sends its sales made while offline) is not booked
  again; the answer is the one of the first report with `repeated: true`.
- `sold_at`: time of the sale at the cashpoint (unix timestamp) for sales made while offline, at most 30 days ago
  and 10 minutes ahead. It becomes the sold time of the items; the sales log shows it besides the time of the report.

`confirm/transfer` (acceptance of the handed over items) answers with the result of each id as well (`transfered`,
`already_transfered`, `unknown`, `invalid`). An item that is already transfered keeps the time of its first report,
so reporting it again is harmless; the optional `transfered_at` is the time of an acceptance made while offline
(same limits as `sold_at`).

The cashpoint endpoints allow calls from every origin (CORS, `Access-Control-Allow-Origin: *`), so the cashpoint app
can call them from the browser and from the Android app. They are authorized by the header `X-Cashpoint-Secret`, not by
cookies, so this opens nothing else; all other endpoints send no CORS headers.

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
   `POST /backend/cashpoint/payment`. Only if every item can be sold (same rules as `confirm/sold`), the
   items are **reserved** for this payment and the amount (prices and donations) goes to the Solo of the cashpoint;
   otherwise HTTP 409 with the result of each item. While reserved, other cashpoints get the result `reserved` for
   these items (cash and card), except `multi_sale` items.
2. The cashpoint asks `GET /backend/cashpoint/payment/{id}` about every 2 seconds until the status is no
   longer `pending`. The backend learns the result by the webhook of SumUp (`POST /backend/sumup/webhook`, the
   `return_url` of the checkout; only set if the backend is called over HTTPS, as SumUp calls only public HTTPS URLs)
   and asks SumUp itself while the cashpoint asks (at most every 2 seconds per payment). The webhook is only a hint:
   the result is always looked up at SumUp.
3. `successful`: the items are sold, the sales log shows the report with the cashpoint and the card payment.
   `failed`: declined, cancelled (`DELETE …/payment/{id}`, possible while the Solo waits for the card or
   PIN) or not started at the Solo within 2 minutes; the reservation ends. `error`: SumUp did not accept the payment,
   e.g. Solo offline (`reader_offline`) or a payment started at it within the last minute (`reader_busy`).

A reservation ends after 5 minutes at the latest. Payments are booked under a database lock, so a webhook and a
status request at the same time sell the items only once. Cash sales of a cashpoint keep using `confirm/sold`.
For tests against a mock server, the configuration `sumup.baseUrl` changes the base URL of the SumUp API; for tests
with a virtual Solo see [SumUp test account](#sumup-test-account).

### Checklist of a seller

After the login a seller lands on the page *Checkliste* (first menu entry): what is done and what is still to do,
each step with a link to its page, the first open step highlighted. Steps: *Daten vervollständigen* (done when name,
address and IBAN are entered), *Spiele eintragen* (at least one item), *Etikettieren* (a label for every item) and
*Abgabe* (every item handed over); the steps about the items are open without items. Computed in the frontend
(`frontend/src/checklist.ts`) from `GET /backend/auth` and the items of the seller.

### Seller profile

Sellers register with mail address, desired number of items and the contract only. After the login they enter first
name, name, street, house number, postal code, city and IBAN on the page *Daten*. The mail address can not be changed there; the other fields can be changed until the
first item of the seller is marked as handed over (`transfered`). Every field may be left empty and completed later.
The IBAN is checked with its check digits and stored without spaces. Optional is the *Kontoinhaber* (account holder),
if the account is not the seller's own: the SEPA transfers and the Excel list use it as name, else first and last
name. The admin sees the data in the dialog
*Verkäufer bearbeiten* (read only). Until a seller has entered a name, mails greet without name and lists (sales
log, item list, cashpoint export) show the mail address instead.

### Login "angemeldet bleiben"

With the checkbox *angemeldet bleiben* on the login form, the browser keeps the login in an HttpOnly cookie
(`sellhive_login`, SameSite=Lax, Secure over HTTPS). Without session, the backend logs the user in again with it.
The saved login ends with the active logout, after its lifetime from the login (configuration `login.rememberAdmin`,
default `PT2H`, and `login.rememberSeller`, default `P7D`, as ISO 8601 durations), when the seller requests a new
password or is deleted, and for the admin when `admin.active` is off. The table `login_token` keeps only the SHA-256
hash of the secret part of the cookie. The session cookie itself is HttpOnly and SameSite=Lax as well.

### Admin logged in as a seller

On the page *Verkäufer* the admin logs in as a seller (icon with the arrow into a door, `POST
/backend/auth/seller/{id}`): the session becomes the one of the seller, the website looks the same as for the seller,
also when the website is offline. Left of *logout* the navbar shows *Admin*, which goes back to the administration
(`DELETE /backend/auth/seller`); *logout* ends the session. Meanwhile the admin pages are closed (403), changes are
made as the seller. Both steps are logged (`admin logged in as seller …`, `admin back from seller …`); a seller deleted
meanwhile leads back to the admin. The saved login of the admin stays.

### Settings

The admin manages on the page *Einstellungen* (stored in the table `config`, a setting never saved has the default
value in brackets):

- **website**: online (yes) – offline the website shows only a notice and a login for the admin, who can still use
  all pages; registration possible (no)
- **start page**: title (input field) and text (WYSIWYG editor, Tiptap: bold, italic, underlined, struck through,
  headings, lists, quote, line, links; default: the text of the 15th Bremer Spiele-Tage); `{sofortfreigabe}` in the
  text is replaced by the limit granted at once. Below the title three notices: error (red box), warning (yellow
  box, default text: the notice of the test mode), success (green box) and info (blue box), each shown or not (switch, off) with its
  text in the editor (a notice without text is not shown). The backend cleans the HTML with a
  whitelist (`HtmlSanitizer`: `p br strong b em i u s ul ol li h3 h4 h5 blockquote hr` and `a` with `http`, `https`
  or `mailto`; all other attributes and elements are removed, `script`, `style`, `iframe` etc. with their content),
  the start page shows it as it is. The column `config.value` is a `TEXT` for this text
- **limit of the sellers**: the maximum desired number of items (300; registration, and how many more than entered
  in a limit request), the limit granted at once on the registration (10; a higher request goes to the admin by
  mail, the start page names this number) and the day after which the limit of new sellers is reset to their number
  of items (no reset; job `DELETE /backend/seller/limit`)
- **prices of the items**: optional minimum and maximum price (none; steps of 50 cent). Without them only the
  technical limits apply: 0,50 € (steps of 50 cent) to 327,50 € (the column `item.price` is a `SMALLINT`). The limits
  are checked when an item is created or changed; prices saved before stay, but when the seller changes such an item
  (also only another field) the price has to be adjusted. The item list marks such prices, the price fields step
  within the limits with the arrow keys
- **card payments with SumUp**: API key, merchant code, app id and affiliate key of the SumUp account (empty: no
  card payments, see [Card payments with SumUp](#card-payments-with-sumup-optional)); API key and affiliate key are
  hidden like passwords and masked in the log
- **access key**: the preshared secret of the job `DELETE /backend/seller/limit`, sent in the header `X-Job-Secret`
  (not in the path, which is written to the access logs; the cashpoints have their own secrets, page *Kassen*); a
  secret never saved is generated at once (40 hex digits), so the endpoint is never open. 8 to 128 characters:
  letters, digits and `. _ ~ -`. The page shows the call with the header, e.g.
  `curl -X DELETE -H 'X-Job-Secret: …' https://…/backend/seller/limit` for a cron job; the key is hidden like a password and can be shown, copied and generated anew (icon buttons with
  tooltip; replacing the key asks first, a new value takes effect when saved). The API never sends it to the
  frontend except to the admin; the log masks it.
- **SEPA credit transfer**: account holder, IBAN and optional BIC of the organizer and the remittance information of
  the payouts (see [SEPA credit transfer of the payouts](#sepa-credit-transfer-of-the-payouts))
- **settlement PDF**: organizer with address, title, notice below the items, VAT rate contained in the fees (default
  19: "inkl. 19 % MwSt." after both fees and a VAT column in the overview; 0: neither) and the date of the transfer (empty: without date) of the
  settlements (see [Settlement PDF](#settlement-pdf))

Items are protected by their state: only items not yet labeled can be changed or deleted.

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

- *Einstellgebühr* (`listing`): due for every item of a seller accepted at the handover (page *Annahme* of the
  cashpoint app), sold or not. A sold item counts as accepted anyway (a forgotten acceptance costs nothing); items
  not handed over or deselected at the acceptance cost nothing. The item list for the handover (PDF) shows the
  listing fee for the case that all items are accepted. Or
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

The admin can change the listing fees of a seller in percent of the rules (dialog *Verkäufer bearbeiten*, field
*Einstellgebühren*, 0 to 500 %, default 100 %; column `seller.listing_fee_percent`): e.g. 50 % halves the listing
fee of every item, rounded to full cent after the percent; the sale fees stay. The page *Verkäufer* shows a value
other than 100 % under *Eigenschaften* (*Gebühren: 50%*). It applies to the page *Abrechnung*, the item list (PDF),
the settlement report and the SEPA payouts.

### SEPA credit transfer of the payouts

On the page *Verkaufslog* the admin exports the payouts to the sellers as one SEPA credit transfer file
(*SEPA-Export (XML)*), which is uploaded in the online banking as a batch transfer:

- every seller gets the profit of the page *Abrechnung* (revenue + donations − fees), if it is positive and the
  seller has entered name and IBAN (page *Daten*); the dialog lists the transfers and the sellers without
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
  the seller (page *Daten*), items with
  price and status (sold, sold n times, returned, not handed over), revenue, donations, listing fees, sale fees and
  payout amount, and the sentence of the transfer with the IBAN – or why there is none

The page *Verkäufer* creates the settlement of one seller (icon next to the pencil). The amounts are the same as on
the page *Abrechnung* and in the SEPA export (`SettlementReportService`); the texts come from the settings. Endpoints
`GET /backend/sales/settlements/pdf` and `GET /backend/seller/{id}/settlement/pdf` (admin); the PDF is not stored.

### Excel list of the sellers

The button *Excel-Export (XLSX)* on the page *Verkaufslog* creates an Excel file (xlsx) with one row per seller with items:
seller number, first name, last name, address (one line, comma separated), mail, account holder (else first and
last name), IBAN, number of handed over items (as for the listing fee: handed over, or sold without acceptance),
number of sold items (every sale, an item sold more than once counts more than once), gross revenue (prices and
donations of the sales), sale fees, listing fees, payout amount (revenue − fees, negative if the fees are higher) and
the remittance information of the SEPA export. The amounts are the same as in the settlement PDF and the SEPA export.
Endpoint `GET /backend/sales/excel` (admin); the file is written without libraries (`XlsxWriter`, uncompressed ZIP,
no PHP extension needed) and not stored.

## Development

Starting the development environment, the run configurations and the local services are described in the
[overview](../README.md#development).

### Test data

```
docker compose exec app php scripts/dev-testdata.php
```

creates 8 sellers (mail `<name>@testdaten.example`, password `test1234`, e.g. `anna.schmidt@testdaten.example`) with
items in every state (created, labeled, handed over, sold), open limit requests, donations, multiple sales and a sales
log with special cases (already sold, unknown, invalid, donation denied). It can be run repeatedly: it replaces only its
own data (sellers `@testdaten.example`, sales reports from `192.0.2.10`); other sellers, fee rules and settings stay.
It runs only with `APP_ENV=dev` and the local database container (`host=db` in `DB_DSN`), never against production.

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

For production create `config.yaml` on the server in `backend/` (next to `index.php`) with all `need2configure` values.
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

After every autoload dump (`composer install`, `dump-autoload`, `propel:model`) `scripts/relative-autoload.php`
(`post-autoload-dump`) makes the paths of the classes of the application relative to `public/vendor`: Composer writes
them relative to the project root (`<vendor>/../../public/...`), but on the web server the directory `public/` is
`backend/` of the website.

### Database configuration

`backend/config/propel.xml.dist` reads the connection from the environment variables
`DB_DSN`, `DB_USER`, `DB_PASSWORD` and `DB_CONNECTION_CLASS`.
For development they are set in `compose.yaml`, no local `backend/config/propel.xml` is needed.

### SumUp test account

Testing can be done virtually.

Sign up for development test account: https://me.sumup.com/signup?signup_intent=developer

Create a virtual Solo: https://virtual-solo.sumup.com/

## Production

The build and the upload are described in [Production build & deployment](../README.md#production-build--deployment).

### Database in production

The deployment does not change the production database. A new database is set up once with the SQL generated
from `backend/config/schema.xml`: `backend/public/propel/sql/dev.sql` (after a deployment run also in
`build/prod/backend/public/propel/sql/`), e.g. with phpMyAdmin of the hoster. **It drops existing tables first**, so
it only belongs into an empty database. Afterwards:

1. log in as admin (`admin` in the server's `config.yaml`) and check the page *Einstellungen* (without saved
   settings the website is online and registering is not possible); define the fees on the page *Gebühren*
2. page *Kassen*: create a cashpoint per cash register and enter its secret in the cash register (or scan its QR
   code, see [cashpoint app](../cashpoint/README.md#setup-by-qr-code)); for card payments also the SumUp data on the
   page *Einstellungen* and the Solo terminals on the page *Kassen*
3. configure the scheduled job with the URL shown on the page *Einstellungen*

Later schema changes have to be applied by hand (`ALTER TABLE …`), directly after the deployment of the code that
needs them; `composer propel:diff` writes them into a Propel migration (`backend/public/propel/diff/`) from the
difference between `schema.xml` and the dev database.
