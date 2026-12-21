# Frontend

[← Overview](../README.md) · [Backend](../backend/README.md) · [Cashpoint app](../cashpoint/README.md)

The frontend (`frontend/`) is the user interface of the website: a Vue 3 single page application written in
TypeScript, built with Vite, styled with Bootstrap 5. It only talks to the [backend](../backend/README.md) via the
JSON REST API; in production both are delivered from the same web server and directory (see
[Architecture](../README.md#architecture)). The functions behind the pages (seller profile, settings, fees, SEPA
export, settlement PDF, ...) are described in the [backend README](../backend/README.md#functions).

| File / directory          | Content                                                                        |
|---------------------------|--------------------------------------------------------------------------------|
| `src/api.ts`, `types.ts`  | all calls of the REST API and their data structures                            |
| `src/router.ts`           | pages (hash URLs like `#/items`) and which role (guest / seller / admin) may see them |
| `src/session.ts`          | logged in role and the frontend settings (`GET /backend/configuration/context`) |
| `src/views/`              | pages; `src/components/` dialogs                                               |
| `src/cashpointSetupCode.ts` | QR code of the page *Kassen* for the setup of the cashpoint app (see [Setup by QR code](../cashpoint/README.md#setup-by-qr-code)) |
| `public/`                 | static files (images, PDF templates), referenced relatively (`img/...`)         |
| `public/.htaccess`        | `.htaccess` of the root of the website, also for `backend/` and `cashpoint/`: `index.html`, MIME type of WebAssembly, security headers, caching (`index.html` always asked for, hashed `assets/` kept a year), compression; no rewriting (the backend has its own `.htaccess` in addition) |

## Development

Starting the development environment and the local services are described in the
[overview](../README.md#development).

The container `frontend` runs the Vite dev server on http://localhost:5173 with hot reload: changes in
`frontend/src` show up in the browser immediately. It forwards `/backend` (REST API, API docs, generated PDFs) to
the `app` container, so the browser only sees one origin with the same paths as in production. On the first start it installs the npm
packages into `frontend/node_modules` (also used by IntelliJ for code completion), which takes a while.

```
docker compose logs -f frontend                                                    # dev server log
docker compose run --rm --no-deps frontend npm run build                           # type check + build into frontend/dist
docker compose run --rm --no-deps frontend npm test                                # unit tests (Vitest, src/**/*.test.ts)
docker compose run --rm --no-deps frontend npm install <package>                   # add a package
```

Build time variables:

- `VITE_API_BASE_URL`: base URL of the REST API (default: same origin and directory). The backend would then
  additionally need CORS headers and a `SameSite=None` session cookie.
- `VITE_BACKEND_PUBLIC_URL`: address of the backend for the browser, used in the QR code of the cashpoint app on the
  page *Kassen* (default: the directory of the REST API, in production the address of the website). The dev server
  only proxies the API, so `compose.yaml` sets it to `http://localhost:8080`.

The production build is part of the deployment, see
[Production build & deployment](../README.md#production-build--deployment).
