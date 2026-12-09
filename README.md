# First Contract

Laravel 13 backend with a Vue 3 frontend served through Vite (`@vitejs/plugin-vue`).

There is no login and no database: sessions and cache are stored in files under
`storage/framework/`, and the queue runs synchronously.

## Requirements

- PHP 8.3+ and Composer
- Node.js 20+ and npm

## Run it

```sh
composer setup   # install PHP and JS deps, create .env, generate the app key, build assets
composer dev     # Laravel server + Vite dev server with hot reload
```

Open http://localhost:8000.

## Where things are

| Path | What it is |
| --- | --- |
| `routes/web.php` | Serves the Vue app at `/` |
| `resources/views/app.blade.php` | HTML shell that mounts Vue on `#app` |
| `resources/js/app.js` | Vue entry point |
| `resources/js/App.vue` | Root component |
| `vite.config.js` | Vite with the Laravel, Vue and Tailwind plugins (`@` = `resources/js`) |
| `app/Services/Docx/DocxReader.php` | Reads a .docx: paragraphs and runs of the body, every header and footer, with each run's position |
| `app/Services/Contracts/SampleContracts.php` | The sample contracts in `resources/contracts/` |
| `GET /contracts/{file}/structure` | A sample's paragraphs and runs as JSON |

## Inspect a .docx

```sh
php artisan docx:read subcontract-gulfstream-mechanical.docx          # paragraphs of body, headers, footers
php artisan docx:read subcontract-gulfstream-mechanical.docx --runs   # plus every run with its offsets
php artisan docx:read /path/to/any.docx --json                        # the full result
```

## Tests

```sh
composer test
```
