# sell-hive website

Sell Hive was developed to improve the cash point on board game flea market of Bremer Spieletage.
Multiple sellers are able to add their items (in our case board games) on this website.
On an event (in our case Bremer Spieletage) every seller can bring in their items.
All items can paid on a single cash point with an electronic register.

## Documentation

This file describes the project as a whole: architecture, local development environment and deployment. The parts
have their own README:

| Part                                     | Content                                                                                   |
|------------------------------------------|-------------------------------------------------------------------------------------------|
| [Backend](backend/README.md)             | REST API, cashpoint connection, card payments with SumUp, functions of the website (seller profile, settings, fees, SEPA, settlement PDF, ...), backend development (logs, mails, Xdebug, configuration, composer scripts), database in production |
| [Frontend](frontend/README.md)           | structure and development of the user interface                                            |
| [Cashpoint app](cashpoint/README.md)     | functions of the cash register app, its development and its packages (APK, AAB, EXE)       |

## Architecture

| Part     | Directory   | Technology                                   | Purpose                                              |
|----------|-------------|----------------------------------------------|------------------------------------------------------|
| [Frontend](frontend/README.md) | `frontend/` | Vue 3, TypeScript, Vite, Bootstrap 5         | user interface (single page application)             |
| [Backend](backend/README.md)   | `backend/`  | PHP 8.3, Slim 4, Propel, MariaDB             | REST API (`/backend/...`), API docs (`/backend/api`), PDFs |
| [Cashpoint app](cashpoint/README.md) | `cashpoint/` | Vue 3, TypeScript, Vite, Bootstrap 5, Capacitor (Android) | cash register: sells items, offline mode |

The frontend only talks to the backend via the JSON REST API. In production all parts are delivered from the same
web server and directory of the website (same origin):

| Path on the web server | Content                                                                                    |
|------------------------|--------------------------------------------------------------------------------------------|
| `/`                    | frontend as static files (`index.html`, `assets/`, `img/`, `data/`), no PHP involved        |
| `/backend/`            | backend: REST API (`/backend/...`), API docs (`/backend/api`), generated PDFs (`/backend/pdf/...`); everything that is no file goes to `backend/index.php` (see `backend/public/.htaccess`) |
| `/cashpoint/`          | web version of the [cashpoint app](cashpoint/README.md)                                     |

Same origin means the PHP session cookie works without CORS or cross-site cookie settings, and nothing else has to be
hosted. The development environment has the same paths: the `app` container serves `backend/public` as `/backend/`
(http://localhost:8080/backend/...), the dev server of the frontend forwards `/backend` to it.

The backend (`backend/`) is a Composer project of its own; Docker configuration (`compose.yaml`, `docker/`) and the
scripts for development and deployment (`scripts/`, `.run/`) stay in the project root.

## Development

Only [Docker](https://www.docker.com/products/docker-desktop/) is required. PHP, Composer, Apache,
MariaDB and Node.js run in containers (see `compose.yaml` and `docker/php/Dockerfile`).

Details of the parts: [backend](backend/README.md#development) (test data, logs, mails, Xdebug, configuration,
composer scripts), [frontend](frontend/README.md#development), [cashpoint app](cashpoint/README.md#development).

### Start (one click in IntelliJ)

The run configurations in `.run/` are picked up by IntelliJ automatically (run configuration dropdown, top right):

| Run configuration | What it does                                                                                     |
|-------------------|--------------------------------------------------------------------------------------------------|
| **Local: Start**  | starts Docker Desktop if needed, starts the containers (incl. the frontend dev server), installs dependencies, generates the propel config/model, initializes the database on first start (only if it has no tables) and opens Website, API docs, Mailpit and phpMyAdmin in the browser |
| **Local: Build**  | runs `composer build` (install, propel config/sql/model, unit tests) in the `app` container (started without database if needed), the frontend build (type check + vite build) and syncs `vendor` for IntelliJ; shows success / failure by exit code |
| **Local: Logs**   | follows the application logs live                                                                |
| **Local: Stop**   | stops the containers (data is kept)                                                              |
| **Package: Cashpoint App** | builds APK, AAB and EXE of the cashpoint app (see [Packages](cashpoint/README.md#packages)) |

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

Test data for the dev database: see [Test data](backend/README.md#test-data).

### Local services

| Service       | Access                                                                         |
|---------------|--------------------------------------------------------------------------------|
| Website       | http://localhost:5173 (admin login: mail `admin`, password `admin`)            |
| REST API      | http://localhost:8080/backend/... (API docs: http://localhost:8080/backend/api)  |
| Mails         | http://localhost:8025 (Mailpit catches all outgoing mails)                     |
| phpMyAdmin    | http://localhost:8081 (logged in automatically as root)                        |
| Database      | `localhost:3306`, database/user/password `sellhive`, root password `root`      |
| Cashpoint app | http://localhost:5174 (address of the website: `http://localhost:8080`, secret: page *Kassen*) |
| Cashpoint API | header `X-Cashpoint-Secret` with the secret of a cashpoint (page *Kassen*), e.g. `GET /backend/cashpoint/export/sellers` |

Ports can be changed with the environment variables `FRONTEND_PORT`, `CASHPOINT_PORT`, `APP_PORT`, `DB_PORT`,
`MAILPIT_PORT` and `PMA_PORT`.

## Production build & deployment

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
4. **Build the frontend** with `npm ci` and `npm run build` (container `frontend-build`)
5. **Build the cashpoint app** (web version only) with `npm ci` and `npm run build` (container `cashpoint-build`,
   address of the website filled in): the cash registers can use it in the browser at `https://<website>/cashpoint/`.
   APK and EXE are not built or uploaded here ([Package: Cashpoint App](cashpoint/README.md#packages))
6. **Assemble** the website in `build/prod/web`: the frontend (`build/prod/frontend/dist`) in the root, the backend
   (`build/prod/backend/public`) in `backend/`, the cashpoint app (`build/prod/cashpoint/dist`) in `cashpoint/`
7. **Upload** `build/prod/web` via FTPS (`FTP_SSL=false`: plain FTP) with `lftp` (container `ftp-upload`)

Upload rules:

- only new and changed files are uploaded, **nothing is deleted** on the server; files that are not needed anymore
  stay there (e.g. old `assets/*.js` of earlier frontend builds) and can be deleted by hand
- never uploaded and never touched on the server: `backend/config.yaml`, `backend/config.dev.yaml`, `backend/pdf/`,
  `backend/twigcache/`, `backend/propel/sql/`, `backend/propel/diff/`
- the server needs its own `backend/config.yaml` with the production values (see
  [Application configuration](backend/README.md#application-configuration))

After each run (also the dry run) the complete production build is available in `build/prod/web`,
e.g. to check it or to upload it manually.

### Moving an installation to the structure with `backend/` and `cashpoint/`

Up to December 2026 the backend was in the root of the website, next to the frontend, and the cashpoint app in
`kasse/`. As the deployment deletes nothing on the server, an existing installation is moved once by hand (FTP client
or file manager of the hoster):

1. **before** the first upload with the new structure: create the directory `backend/` and copy `config.yaml` from the
   root into it (without it the new backend refuses to start)
2. deploy (*Prod: Deploy*)
3. **right after** the upload: move the directory `pdf/` with the generated PDFs into `backend/pdf/` (otherwise the
   PDFs listed so far are not found) and delete the old backend files in the root – the new `.htaccess` of the root no
   longer protects them, so they would be reachable directly: `index.php`, `config.php`, `config.dist.yaml`,
   `config.dev.yaml` (if there), the directories `controller/`, `entity/`, `propel/`, `response/` (if there), `service/`, `templates/`,
   `vendor/`, `twigcache/` and `config.yaml`
4. delete `kasse/`; cash registers that use the browser version open `https://<website>/cashpoint/` from now on
   (same origin, so their setup and offline data stay)
5. the scheduled job (`DELETE /backend/seller/limit`) and the cashpoints keep their addresses: the paths of the REST
   API did not change; only the API documentation moved to `/backend/api`

The deployment does not change the production database: setting it up and schema changes are described in
[Database in production](backend/README.md#database-in-production).
