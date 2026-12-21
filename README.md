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
| Cashpoint app | `cashpoint/` | Vue 3, TypeScript, Vite, Bootstrap 5, Capacitor (Android) | cash register: sells items, offline mode |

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
result formats and errors). Every call sends the secret of a cashpoint in the header `X-Cashpoint-Secret` (admin page
*Kassen*: one cashpoint per cash register, the secret is generated when it is created); a call with a missing or
invalid secret is answered with HTTP status 403. A header and not the path: the path is written to the access logs of
the web server. The sales are stored with the cashpoint (sales log).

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

### Cashpoint app

The cash register is an app of its own (`cashpoint/`, see *Cashpoint app (development)*): a web application that runs
in every browser (the website delivers it at `https://<website>/kasse/`, with its address filled in, see *Production
build & deployment*), as Android app (Capacitor, APK) and as Windows program (Electron, EXE; see *Packages of the
cashpoint app*). It is set up with the address of
the website and the secret of its cashpoint (page *Kassen*), downloads all items and sellers and keeps them on the
device (IndexedDB), together with its own sales and acceptances (page *Verlauf*: sums of cash and card, result of
each sale and acceptance).

- **Selling**: scan or type the code of the label (`I211`, the prefix letter is optional), donation per item if the
  item accepts one, then *Bar* (amount to charge and change) or *Karte* (SumUp Solo of the cashpoint, see *Card
  payments with SumUp*; only online). A barcode scanner that types like a keyboard works in the code field.
- **Scanning with the camera** (button *Scannen* on the pages *Verkauf* and *Annahme*): the camera reads the barcode
  (Code 39) of the labels, or a QR code with the same text, continuously; each label counts once while it stays in
  front of the camera (beep and vibration). At the acceptance a scanned label opens its seller. The decoder (ZXing as
  WebAssembly, `zxing-wasm`) is part of the app, the same in the browser and on Android, and works offline. The
  camera needs a secure origin: the Android app, `https://` or `localhost` in the browser.
- **Acceptance** (page *Annahme*, when the sellers hand over their items): choose the seller from the list (search
  by name or number); the page lists all items of the seller with the sum of their prices. The open items (not yet
  accepted, not sold) are all selected; items the seller did not bring are deselected, then *Spiele annehmen*
  (`confirm/transfer` of the selected items). Only accepted items cost a listing fee (see *Fees*). Items without
  label according to the website are marked.
- **Search** (page *Suche*): all items of the device, searched by seller (number or name), item number or code,
  title, publisher or price, sortable by column, with their status (sales and acceptances queued offline count);
  the seller number shows the name as tooltip. *Aktualisieren* downloads the data again (online only).
- **Online** every sale goes directly to the website (`confirm/sold` with `client_sale_id`); the answer tells which
  items were sold, items not sold are listed and not charged. The data is downloaded again every 3 minutes and when an
  unknown code is scanned.
- **Offline mode**: if the website can not be reached (also during a sale), the app switches to the offline mode by
  itself. Cash sales are then checked with the data on the device (an item sold offline counts as sold) and queued.
  Every 15 seconds the app asks the website; as soon as it answers, the queued sales are sent (with `client_sale_id`
  and `sold_at`) and the app is online again. Items sold meanwhile at another cashpoint are shown as conflict in the
  history. The offline mode can also be switched on by hand (page *Einstellungen*), e.g. on a very slow connection.
- **Card payment**: the app starts the payment, shows "Bitte am Terminal bezahlen" and asks for the status every
  2 seconds until it is decided; it can be cancelled. If the connection breaks during a payment, the app keeps asking
  (the result must not get lost) and does not switch to cash.
- Acceptances use the same online / offline mode: offline they are queued and sent later (with `transfered_at`).
- Switching to another website or cashpoint and deleting the data of the device are refused while sales or
  acceptances are queued.

**Setup by QR code**: on the page *Kassen* the button with the QR icon of a cashpoint shows a QR code with JSON,
`{"type":"sell-hive-cashpoint","url":"<address of the backend>","secret":"<secret of the cashpoint>"}`, the address of
the backend (directory of the REST API) also shown below the QR code: in production the address of the website; the
dev server of the frontend proxies the API, so compose.yaml gives it `VITE_BACKEND_PUBLIC_URL`
(`http://localhost:8080`). On the page
*Einstellungen* of the app, *QR-Code scannen* reads it and fills in address and secret (values already entered are
replaced without asking); *Verbinden* connects as usual. The QR code contains the secret: show it only to the cash
registers.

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
  of items (no reset; job `DELETE /backend/seller/limit`)
- **prices of the items**: optional minimum and maximum price (none; steps of 50 cent). Without them only the
  technical limits apply: 0,50 € (steps of 50 cent) to 327,50 € (the column `item.price` is a `SMALLINT`). The limits
  are checked when an item is created or changed; prices saved before stay, but when the seller changes such an item
  (also only another field) the price has to be adjusted. The item list marks such prices, the price fields step
  within the limits with the arrow keys
- **card payments with SumUp**: API key, merchant code, app id and affiliate key of the SumUp account (empty: no
  card payments, see *Card payments with SumUp*); API key and affiliate key are hidden like passwords and masked in
  the log
- **access key**: the preshared secret of the job `DELETE /backend/seller/limit`, sent in the header `X-Job-Secret`
  (not in the path, which is written to the access logs; the cashpoints have their own secrets, page *Kassen*); a
  secret never saved is generated at once (40 hex digits), so the endpoint is never open. 8 to 128 characters:
  letters, digits and `. _ ~ -`. The page shows the call with the header, e.g.
  `curl -X DELETE -H 'X-Job-Secret: …' https://…/backend/seller/limit` for a cron job; the key is hidden like a password and can be shown, copied and generated anew (icon buttons with
  tooltip; replacing the key asks first, a new value takes effect when saved). The API never sends it to the
  frontend except to the admin; the log masks it.
- **SEPA credit transfer**: account holder, IBAN and optional BIC of the organizer and the remittance information of
  the payouts (see below)
- **settlement PDF**: organizer with address, title, notice below the items, VAT rate contained in the fees (default
  19: "inkl. 19 % MwSt." after both fees and a VAT column in the overview; 0: neither) and the date of the transfer (empty: without date) of the
  settlements (see below)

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
| Cashpoint app | http://localhost:5174 (address of the website: `http://localhost:8080`, secret: page *Kassen*) |
| Cashpoint API | header `X-Cashpoint-Secret` with the secret of a cashpoint (page *Kassen*), e.g. `GET /backend/cashpoint/export/sellers` |

Ports can be changed with the environment variables `FRONTEND_PORT`, `CASHPOINT_PORT`, `APP_PORT`, `DB_PORT`,
`MAILPIT_PORT` and `PMA_PORT`.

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

### Cashpoint app (development)

The cashpoint app (`cashpoint/`, see *Cashpoint app*) is a Vue 3 application in TypeScript like the frontend, built
with Vite; Capacitor packs the build (`dist/`) into an Android app (`cashpoint/android/`, an Android Studio project),
Electron into a Windows program (`cashpoint/desktop/`).

| File / directory               | Content                                                                         |
|--------------------------------|---------------------------------------------------------------------------------|
| `src/api.ts`, `types.ts`       | calls of the cashpoint endpoints; unreachable website (network, timeout, 502–504) vs. error answers |
| `src/register.ts`              | the cashpoint: connection, online / offline mode, queue of the offline sales and acceptances, sync |
| `src/store.ts`                 | storage on the device (IndexedDB): items, sellers, sales, acceptances            |
| `src/cart.ts`                  | codes, rules of the cart and the acceptance (already sold / accepted), totals    |
| `src/scanner.ts`, `src/components/CodeScanner.vue` | camera scanner of the labels (Code 39, QR)          |
| `src/setupCode.ts`             | QR code of the page *Kassen* for the setup (address and secret as JSON)         |
| `src/views/`                   | *Annahme*, *Suche*, *Verkauf* (selling, card payment), *Verlauf*, *Einstellungen* |
| `capacitor.config.ts`          | app id (`org.sellhive.cashpoint`) and name of the Android app                    |
| `desktop/main.cjs`             | Windows program: window, scheme `app://` for the web app, camera permission      |

The container `cashpoint` runs the Vite dev server on http://localhost:5174. It has no proxy: the app calls the
website at the address entered in the app, e.g. `http://localhost:8080` (the `app` container), exactly like the
Android app (CORS, see *Cashpoint Connection*). For a test with a real cashpoint, create one on the page *Kassen*.

```
docker compose logs -f cashpoint                                                   # dev server log
docker compose run --rm --no-deps cashpoint npm test                               # unit tests (Vitest)
docker compose run --rm --no-deps cashpoint npm run build                          # type check + build into cashpoint/dist
docker compose run --rm --no-deps cashpoint npx cap sync android                   # copy the build into the Android project
```

The APK and the EXE are built by the run configuration **Package: Cashpoint App** (see *Packages of the cashpoint
app*). For debugging on a device, open `cashpoint/android` in Android Studio after `npm run build` and
`npx cap sync android` (both above). The apps load nothing from the internet except the website: all of it is in the
APK / EXE.

- the website must be reachable over **HTTPS** from the Android app (Android blocks plain HTTP by default, and the
  WebView of Capacitor runs on `https://localhost`); for a test on a device against the dev environment use a tunnel
  with HTTPS or the browser of the device (http://<computer>:5174 works there, but only with the IP address: the Vite
  dev server refuses other host names); the camera scanner does not work there (no secure origin)
- Capacitor and its Android project are updated together (`npm install @capacitor/core@latest …` and
  `npx cap migrate`), not by Dependabot

#### Packages of the cashpoint app

The run configuration **Package: Cashpoint App** (`scripts/package-cashpoint.ps1`, also without IntelliJ; `-SkipApk` /
`-SkipExe` to build only one) builds both packages in Docker, nothing else needs to be installed:

1. web app (`npm run build`) and `npx cap sync android` (container `cashpoint`)
2. **APK** and **AAB**: Gradle `assembleRelease bundleRelease` (container `cashpoint-android`, JDK and Android SDK,
   `docker/android`); the APK to install directly, the AAB (Android App Bundle) for the Google Play Console
3. **EXE**: the web app copied into `cashpoint/desktop/app`, Electron and electron-builder (container
   `cashpoint-desktop`, image `electronuserland/builder:wine`): a one-click installer for the user (no admin rights),
   with a start menu entry

Result: `cashpoint/release/sell-hive-kasse-<version>.apk`, `.aab` and `.exe` (not versioned), version `1.0.<number of
commits>` (Android needs a higher version code for an update). The first run takes a while (Android SDK, Gradle and
Electron are kept in Docker volumes for the next runs). The packages are distributed by hand (they are not uploaded
by the deployment).

- **signing key of the APK**: created on the first run in `cashpoint/signing/` (`release.jks` and
  `keystore.properties` with alias and password; not versioned). **Keep a backup**: Android installs an update only
  if it is signed with the same key, otherwise the app has to be uninstalled first, which deletes its offline data
- **Google Play**: upload the AAB in the Play Console (new apps only as AAB, not APK). Use *Play App Signing*:
  Google signs the app for the devices, the key in `cashpoint/signing/` is the *upload key* (if it is lost, the
  upload key can be reset in the Play Console). Every upload needs a higher version code: commit before packaging
  (a second package of the same commit has the same version and is refused). For the cash registers of the
  organizer the track *Interner Test* is enough (up to 100 testers by e-mail address, almost no review); a public
  release needs the store listing, a privacy policy URL (the app uses the camera), the data safety form and the
  content rating, for a new personal developer account also a closed test (12 testers, 14 days)
- the EXE is not signed: Windows SmartScreen warns on the first start (*Weitere Informationen › Trotzdem
  ausführen*)
- the Windows program serves the web app from its own secure scheme `app://kasse/` (not `file://`): offline storage
  and camera work as in the browser; the website must be reachable over HTTPS (or `http://localhost`)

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
5. **Build the cashpoint app** (web version only) with `npm ci` and `npm run build` (container `cashpoint-build`,
   address of the website filled in) and copy it into `build/prod/backend/public/kasse`: the cash registers can use
   it in the browser at `https://<website>/kasse/`. APK and EXE are not built or uploaded here (*Package: Cashpoint
   App*)
6. **Upload** `build/prod/backend/public` via FTPS (`FTP_SSL=false`: plain FTP) with `lftp` (container `ftp-upload`)

Upload rules:

- only new and changed files are uploaded, **nothing is deleted** on the server; files that are not needed anymore
  stay there (e.g. old `assets/*.js` of earlier frontend builds) and can be deleted by hand
- never uploaded and never touched on the server: `config.yaml`, `config.dev.yaml`, `pdf/`, `twigcache/`,
  `propel/sql/`, `propel/diff/`
- the server needs its own `config.yaml` with the production values (see *Application configuration*)

After each run (also the dry run) the complete production build is available in `build/prod/backend/public`,
e.g. to check it or to upload it manually.

### Database in production

The deployment does not change the production database. A new database is set up once with the SQL generated
from `backend/config/schema.xml`: `backend/public/propel/sql/dev.sql` (after a deployment run also in
`build/prod/backend/public/propel/sql/`), e.g. with phpMyAdmin of the hoster. **It drops existing tables first**, so
it only belongs into an empty database. Afterwards:

1. log in as admin (`admin` in the server's `config.yaml`) and check the page *Einstellungen* (without saved
   settings the website is online and registering is not possible); define the fees on the page *Gebühren*
2. page *Kassen*: create a cashpoint per cash register and enter its secret in the cash register; for card payments
   also the SumUp data on the page *Einstellungen* and the Solo terminals on the page *Kassen*
3. configure the scheduled job with the URL shown on the page *Einstellungen*

Later schema changes have to be applied by hand (`ALTER TABLE …`), directly after the deployment of the code that
needs them; `composer propel:diff` writes them into a Propel migration (`backend/public/propel/diff/`) from the
difference between `schema.xml` and the dev database.

### SumUp

Testing can be done virtually.

Sign up for development test account: https://me.sumup.com/signup?signup_intent=developer

Craete a virtual Solo: https://virtual-solo.sumup.com/
