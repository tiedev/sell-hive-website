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
| [Backend](backend/README.md)   | `backend/`  | PHP 8.3, Slim 4, Propel, MariaDB             | REST API (`/backend/...`), API docs (`/api`), PDFs   |
| [Cashpoint app](cashpoint/README.md) | `cashpoint/` | Vue 3, TypeScript, Vite, Bootstrap 5, Capacitor (Android) | cash register: sells items, offline mode |

The frontend only talks to the backend via the JSON REST API. In production both are delivered from the same
web server and directory (same origin): the frontend as static files (`index.html`, `assets/`, `img/`, `data/`),
everything else goes to `index.php` (see `backend/public/.htaccess`). Same origin means the PHP session cookie works without
CORS or cross-site cookie settings, and nothing else has to be hosted. PHP is not involved in delivering the frontend.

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
| REST API      | http://localhost:8080 (API docs: http://localhost:8080/api)                    |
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
4. **Build the frontend** with `npm ci` and `npm run build` (container `frontend-build`) and copy
   `build/prod/frontend/dist` into `build/prod/backend/public`, next to `index.php`
5. **Build the cashpoint app** (web version only) with `npm ci` and `npm run build` (container `cashpoint-build`,
   address of the website filled in) and copy it into `build/prod/backend/public/kasse`: the cash registers can use
   it in the browser at `https://<website>/kasse/`. APK and EXE are not built or uploaded here
   ([Package: Cashpoint App](cashpoint/README.md#packages))
6. **Upload** `build/prod/backend/public` via FTPS (`FTP_SSL=false`: plain FTP) with `lftp` (container `ftp-upload`)

Upload rules:

- only new and changed files are uploaded, **nothing is deleted** on the server; files that are not needed anymore
  stay there (e.g. old `assets/*.js` of earlier frontend builds) and can be deleted by hand
- never uploaded and never touched on the server: `config.yaml`, `config.dev.yaml`, `pdf/`, `twigcache/`,
  `propel/sql/`, `propel/diff/`
- the server needs its own `config.yaml` with the production values (see
  [Application configuration](backend/README.md#application-configuration))

After each run (also the dry run) the complete production build is available in `build/prod/backend/public`,
e.g. to check it or to upload it manually.

The deployment does not change the production database: setting it up and schema changes are described in
[Database in production](backend/README.md#database-in-production).
