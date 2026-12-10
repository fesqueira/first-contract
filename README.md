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
| `app/Services/Docx/Alignment/ParagraphAligner.php` | Lines up the paragraphs of several contracts and classifies each row (identical, values differ, wording differs, only in some) |
| `app/Services/Docx/Fields/FieldDetector.php` | Finds the values that change between the aligned contracts, locates each one down to the runs, and groups repeated values into fields |
| `app/Services/Mapping/FieldMapper.php` | Maps each field to a catalog code, finds the values that never change and the scope description: AI suggests, code verifies |
| `app/Services/Formats/` | Stores values by meaning (dates, cents, percentages), writes every spelling of them (capitals, MM/DD/YYYY, amount in words), reads each one back, and flags contradictions in the uploaded files. Code only, no AI |
| `app/Services/Templates/` | One named template per kind of contract: analyses the uploaded files (`ContractAnalyzer`), warns about a file that does not look like the others (`OddFileCheck`), and saves the template as JSON with copies of the files (`TemplateCreator`, `TemplateRepository`) |
| `app/Services/Deviations/` | Business terms the contracts disagree on (retainage): marked "needs a decision", most recent contract suggested, never copied without a decision |
| `app/Services/Wording/` | Clauses worded differently between the contracts, each wording verbatim with its source; the most recent contract's wording is suggested |
| `resources/analysis/` | `catalog.json` (merge fields the platform knows) and `conditions.md` (the analysis conditions the mapper reads) |
| `app/Services/Contracts/SampleContracts.php` | The sample contracts in `resources/contracts/` |
| `GET /contracts/{file}/structure` | A sample's paragraphs and runs as JSON |

## Inspect a .docx

```sh
php artisan docx:read subcontract-gulfstream-mechanical.docx          # paragraphs of body, headers, footers
php artisan docx:read subcontract-gulfstream-mechanical.docx --runs   # plus every run with its offsets
php artisan docx:read /path/to/any.docx --json                        # the full result
php artisan docx:align                                                # align all samples, row by row
php artisan docx:align a.docx b.docx --only=wording_differs           # chosen files, one status
php artisan docx:fields                                               # fields of all samples, with every place they appear
php artisan docx:map                                                  # catalog code for every field (AI if a key is set)
php artisan docx:map --rules -v                                       # rule-based fallback, with the reason for each code
php artisan docx:analyze                                              # families, formats, contradictions, wording, values that need a decision
php artisan test --group=live                                         # the real AI test (needs OPENAI_API_KEY, costs a fraction of a cent)
```

## AI (optional)

Field mapping uses OpenAI when `OPENAI_API_KEY` is set in `.env` (model `OPENAI_MODEL`, default `gpt-4o-mini`).
The conditions in `resources/analysis/conditions.md` that matter for the contracts are retrieved and sent with
them. Without a key, or when the AI fails, the same conditions are matched by rules. Either way every
suggestion is checked by code: the value must exist in every file and fit the catalog field's type.

## Tests

```sh
composer test
```
