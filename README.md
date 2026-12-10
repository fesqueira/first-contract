# First Contract

Laravel 13 backend with a Vue 3 frontend served through Vite (`@vitejs/plugin-vue`).

There is no login and no database: sessions and cache are stored in files under
`storage/framework/`, and the queue runs synchronously.

## Requirements

- PHP 8.3+ and Composer
- Node.js 20+ and npm

## Run it

One command, from a fresh clone:

```sh
composer run demo
```

It creates `.env` from `.env.example` (and the app key, once), installs the PHP and JS packages, builds
the front end and serves the app. Open http://127.0.0.1:8000 and click "Use Northgate's sample files".
To use another port: `SERVER_PORT=8001 composer run demo`.

There is no database and no login. Templates, checked contracts and the reviewers' emails are saved as files under
`storage/app/private`. The AI key is optional (see below): without it, every step still works.

For development, `composer dev` runs the Laravel server with the Vite dev server and hot reload.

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
| `app/Services/Job/` | Screen 3 and 4: the job form, reading the notes, checking each value, and the edits SuperDoc makes in the browser (`FillPlanBuilder`) |
| `app/Services/Ready/` | Screen 5: the seven "ready to send" checks run on the file the browser produced (`ReadinessReport`), including the legal-text integrity check, header and footer checks, and the file-details cleanup |
| `app/Services/Revision/` | Screen 6: the reviewers' emails (`storage/app/private/reviewers.txt`, one per line) and sending the contract for revision |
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

## Try it: example job notes

On screen 1, create a template from the three sample files ("Use Northgate's sample files"), then paste
one of these on screen 3 ("This job") and click "Fill the form from my notes". Reading notes needs the AI
key (see below); without it, type the values in the form.

**1. The brief's job, on a project the samples already have (Lakewood)**

```text
Bayside Concrete Co. for the Lakewood Elementary School Addition project. Scope: concrete foundations and slab on grade. Contract sum: $638,000. Start: July 13, 2026. Completion: November 20, 2026. Signer: Luis Ferreira, Owner. Address: 5100 Gandy Blvd, Tampa, FL 33611. License: CGC1533310.
```

Expect the project number, address and owner from the Palmetto contract ("Same project as…"), the
subcontract number NB-2026-047-SC-006 (next after SC-005, to confirm), and "Concrete Work" as a suggested
scope name to check. Try NB-2026-047-SC-005 as the subcontract number to see a used number refused, or
"late November" as the completion date to see an unreadable date explained.

**2. An informal email, on the other project the samples have (Riverside)**

```text
Hi Renee, we're going with Sunshine Glass & Glazing LLC for the windows and storefronts at Riverside Medical Office Building. They'll furnish and install all exterior windows, curtain wall and storefront entrances. Price is $286,400. They can start on August 3, 2026 and finish by 12/11/2026. Their office is 3300 W. Cypress St, Tampa, FL 33607, license CGC1528847. Contract will be signed by Diane Morales, Vice President. Thanks, Daniel
```

Expect the project details from the most recent Riverside contract (Gulfstream, March 9), the subcontract
number NB-2026-031-SC-023 (next after the highest one, SC-022), "12/11/2026" read as December 11, 2026,
and "Daniel" left out: the general contractor is not a field.

**3. A new project, in none of the samples**

```text
New job: Harbor View Clinic Renovation, project NB-2026-058, at 410 Bayshore Blvd, Tampa, FL 33606, owned by Harbor View Health Group. Subcontractor: Gulf Coast Roofing Inc., 7720 N. Nebraska Ave, Tampa, FL 33604, license CCC1331902. Scope: tear-off and replacement of the low-slope roof with a TPO membrane system. $154,900. Start September 14, 2026, complete October 30, 2026. Signer: Mark Ellison, President.
```

Expect every value from the notes, nothing taken from the samples, and no subcontract number suggested:
type one, for example NB-2026-058-SC-001.

In all three the retainage stays empty: the samples' values are shown (5% in the most recent, 10% in the
others) and Renee decides. The effective date starts as today.

## Sending for revision

On the last screen Renee registers the emails of the people who review contracts (once; they are kept in
`storage/app/private/reviewers.txt` for the next contracts), ticks one or more, and sends. The email attaches
the contract and names every clause she flagged, with the wording used and the other versions.

Out of the box `MAIL_MAILER=log`: nothing leaves the machine, and the email is written to
`storage/logs/laravel.log`. To deliver it, set the `MAIL_*` values in `.env` to a real SMTP server.

## AI (optional)

Field mapping uses OpenAI when `OPENAI_API_KEY` is set in `.env` (model `OPENAI_MODEL`, default `gpt-4o-mini`).
The conditions in `resources/analysis/conditions.md` that matter for the contracts are retrieved and sent with
them. Without a key, or when the AI fails, the same conditions are matched by rules. Either way every
suggestion is checked by code: the value must exist in every file and fit the catalog field's type.

## Tests

```sh
composer test
```
