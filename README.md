# sell-hive website

Sell Hive was developed to improve the cash point on board game flea market of Bremer Spieletage.
Multiple sellers are able to add their items (in our case board games) on this website.
On an event (in our case Bremer Spieletage) every seller can bring in their items.
All items can paid on a single cash point with an electronic register.

## Service Description

### Cashpoint Connection

{secret} is a preshared secret which must be set for every call to cashpoint connection service.

#### Export all sellers

Call (GET):
```
<base url>/cashpoint/export/sellers/{secret}
```

Result:
```
[
{
	"id" : <seller id>,
	"barcode_id" : "<prefix><seller id>,
	"name" : "<seller name>"
},
{
	"id" : <seller id>,
	"barcode_id" : "<prefix><seller id>",
	"name" : "<seller name>"
}
...
]
```

#### Export all items

Call (GET):
```
<base url>/cashpoint/export/items/{secret}
```

Result:
```
[
{
	"id" : <item id>,
	"barcode_id" : "<prefix><item id>",
	"seller" : <seller id>,
	"name" : "<item name>",
	"price" : <item price in cent>,
	"boxed_as_new" : <true or false>,
	"comment" : "<item comment>",
	"labeled" : <true or false>,
	"transfered" : <true or false>,
	"sold" : <true or false>,
	"state" : "<created or labeled or transfered or sold>"
},
{
	"id" : <item id>,
	"barcode_id" : "<prefix><item id>",
	"seller" : <seller id>,
	"name" : "<item name>",
	"price" : <item price in cent>,
	"boxed_as_new" : <true or false>,
	"comment" : "<item comment>",
	"labeled" : <true or false>,
	"transfered" : <true or false>,
	"sold" : <true or false>,
	"state" : "<created or labeled or transfered or sold>"
}
...
]
```

#### Confirm that items arrived on flea market

Call (POST):
```
<base url>/cashpoint/confirm/transfer/{secret}
```

POST data:
```
{
	"item_ids" : [<item id 1>, <item id 2>, ..., <item id n>]
}
```

Result:<br>
HTTP Status 200 without data

#### Confirm that items are sold

Call (POST):
```
<base url>/cashpoint/confirm/sold/{secret}
```

POST data:
```
{
	"item_ids" : [<item id 1>, <item id 2>, ..., <item id n>]
}
```

Result:<br>
HTTP Status 200 without data

## Development

Only [Docker](https://www.docker.com/products/docker-desktop/) is required. PHP, Composer, Apache
and MariaDB run in containers (see `compose.yaml` and `docker/php/Dockerfile`).

### First start

```
docker compose up -d                       # web server on http://localhost:8080, MariaDB on localhost:3306
docker compose exec app composer build     # install dependencies, generate propel config/model, run tests
docker compose exec app composer db:init   # create tables in the (empty) dev database - drops existing tables!
```

That's it, the website runs on http://localhost:8080.

| Service       | Access                                                                         |
|---------------|--------------------------------------------------------------------------------|
| Website       | http://localhost:8080 (admin login: mail `admin`, password `admin`)            |
| Mails         | http://localhost:8025 (Mailpit catches all outgoing mails)                     |
| Database      | `localhost:3306`, database/user/password `sellhive`, root password `root`      |
| Cashpoint API | secret `dev`, e.g. http://localhost:8080/backend/cashpoint/export/sellers/dev  |

Ports can be changed with the environment variables `APP_PORT`, `DB_PORT` and `MAILPIT_PORT`.

### Application configuration

The configuration is merged from these files in `public/`:

1. `config.dist.yaml` – defaults (versioned); secrets are `need2configure`, the app refuses to start until they are set
2. `config.dev.yaml` – local development values (versioned), **only loaded if `APP_ENV=dev`**, which `compose.yaml` sets
3. `config.yaml` – local overrides / production values (not versioned)

For production create `public/config.yaml` on the server with all `need2configure` values.
`config.dev.yaml` is ignored there because `APP_ENV` is not set.

### Composer scripts

All build steps are composer scripts (`composer.json`), run them with `docker compose exec app composer <script>`:

| Script           | Description                                                          |
|------------------|----------------------------------------------------------------------|
| `build`          | `composer install`, propel config/sql/model, unit tests              |
| `build:prod`     | `composer install --no-dev`, propel config/sql/model                 |
| `test`           | PHPUnit tests in `tests/`                                            |
| `propel:config`  | generate `public/propel/config.php` (+ `loadDatabase.php`)           |
| `propel:sql`     | generate SQL from `config/schema.xml` into `public/propel/sql`       |
| `propel:model`   | clean and regenerate the propel model classes                        |
| `propel:diff`    | generate a migration diff (schema.xml vs. database)                  |
| `propel:migrate` | apply generated migrations                                           |
| `db:init`        | create all tables from `schema.xml` (drops existing tables!)         |

`composer list` shows all of them with descriptions.

### Database configuration

`config/propel.xml.dist` reads the connection from the environment variables
`DB_DSN`, `DB_USER`, `DB_PASSWORD` and `DB_CONNECTION_CLASS`.
For development they are set in `compose.yaml`, no local `config/propel.xml` is needed.

### Production build

Copy `.env.prod.dist` to `.env.prod` (not versioned) and enter the production database credentials. Then:

```
docker compose --env-file .env.prod run --rm --no-deps app composer build:prod
```

The content of `public/` can be deployed afterwards. Note: `public/vendor` no longer contains the dev
dependencies (PHPUnit) – run `composer build` again to continue developing.
If a value contains `$`, put it in single quotes in `.env.prod`.
