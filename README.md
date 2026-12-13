# First Contract

Takes Northgate's past subcontracts (Word files) and turns them into a new subcontract, ready to send, in about ten
minutes, saving a reusable template along the way. The legal text is never touched: only the values change, and a
contract can be downloaded only after seven checks pass and Renee confirms how it compares with her previous ones. What it does and why: [PRODUCT.md](PRODUCT.md).

Laravel 13 (PHP) does the analysis and the checks; Vue 3 runs the six-screen flow; SuperDoc renders, fills and exports
the Word file in the browser.

| In this repository | |
| --- | --- |
| [PRODUCT.md](PRODUCT.md) | The problem, the flow, AI vs people, what was not built, risks and metrics |
| [`output/`](output/) | The Bayside Concrete contract the app produced (.docx, plus a PDF to read it quickly) |
| [`ai-history/`](ai-history/) | Every AI session used to build it, exported unedited |
| [`docs/`](docs/) | The three sample subcontracts from the brief |

## Try it online

https://firstcontract.simplificatech.pro runs the latest `main`. It asks for a user and a password, sent with the
submission: the app has no login of its own, and everyone who enters sees the same templates and contracts. Use the
sample files or made-up data there.

Every push to `main` runs the tests and then publishes the site with GitHub Actions
([deploy.yml](.github/workflows/deploy.yml)); if a test fails, nothing is published. Pull requests and the other
branches run the same tests ([ci.yml](.github/workflows/ci.yml)).

## Requirements

- PHP 8.3+ with the `zip`, `dom` and `mbstring` extensions, and Composer
- Node.js 20.19+ or 22.12+, and npm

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

**Front end** (`resources/js`, `@` in imports)

| Path | What it is |
| --- | --- |
| `App.vue`, `components/` | The page: step bar, screen heading, Back/Next footer |
| `screens/` | One component per screen: `ContractsScreen`, `WordingScreen`, `JobScreen`, `CheckScreen`, `ReadyScreen`, `DoneScreen` |
| `stores/wizard.js` | The flow's state (Pinia): current screen, template, job values, checks, reviewers, and every call to the back end |
| `fill.js` | Fills the contract in SuperDoc from the plan the back end sends: values, added and removed clauses, click-to-field |
| `api.js`, `format.js`, `diff.js` | HTTP helper, display formats, word-level differences between wordings |
| `resources/views/app.blade.php` | HTML shell that mounts Vue on `#app` |

**Back end** (`app/`)

| Path | What it is |
| --- | --- |
| `routes/web.php` | Every HTTP route (listed below); each one is an invokable controller in `app/Http/Controllers/Templates` or `Revision` |
| `app/Services/Docx/DocxReader.php` | Reads a .docx: paragraphs and runs of the body, every header and footer, with each run's position |
| `app/Services/Docx/Alignment/ParagraphAligner.php` | Lines up the paragraphs of several contracts and classifies each row (identical, values differ, wording differs, only in some) |
| `app/Services/Docx/Fields/FieldDetector.php` | Finds the values that change between the aligned contracts, locates each one down to the runs, and groups repeated values into fields |
| `app/Services/Mapping/FieldMapper.php` | Maps each field to a catalog code, finds the values that never change and the scope description: AI suggests, code verifies |
| `app/Services/Formats/` | Stores values by meaning (dates, cents, percentages), writes every spelling of them (capitals, MM/DD/YYYY, amount in words), reads each one back, and flags contradictions in the uploaded files. Code only, no AI |
| `app/Services/Templates/` | One named template per kind of contract, kept current by adding confirmed contracts to it (`TemplateSamples`): analyses the uploaded files (`ContractAnalyzer`), warns about a file that does not look like the others (`OddFileCheck`), and saves the template as JSON with copies of the files (`TemplateCreator`, `TemplateRepository`) |
| `app/Services/Deviations/` | Business terms the contracts disagree on (retainage): marked "needs a decision", most recent contract suggested, never copied without a decision |
| `app/Services/Wording/` | Clauses worded differently, added or removed between the contracts, each wording verbatim with its source; the most recent contract's wording is suggested |
| `app/Services/Job/` | Screens 3 and 4: the job form, reading the notes (`JobExtractor`, AI), the project and next subcontract number from earlier contracts, checking each value and the order of the dates (`DateOrder`, worded by `DateOrderMessages`), and the edits SuperDoc makes in the browser (`FillPlanBuilder`) |
| `app/Services/Ready/` | Screens 5 and 6: the comparison with the previous contracts (`ContractComparison`, on `ChangeReport`) and the seven "ready to send" checks run on the file the browser produced (`ReadinessReport`), including the legal-text integrity check, header and footer checks, and the file-details cleanup |
| `app/Services/Revision/` | Screen 6: the reviewers' emails (`storage/app/private/reviewers.txt`, one per line) and sending the contract for revision |
| `resources/analysis/` | `catalog.json` (merge fields the platform knows) and `conditions.md` (the analysis conditions the mapper reads) |
| `app/Services/Contracts/SampleContracts.php` | The sample contracts in `resources/contracts/` |

## HTTP routes

All JSON except the downloads. No login: the app runs on one machine for one company.

| Method and path | What it does | Screen |
| --- | --- | --- |
| `GET /` | The Vue app | all |
| `GET /templates`, `POST /templates` | List templates; create one from uploaded files or the samples | 1 |
| `GET`, `PATCH`, `DELETE /templates/{id}` | Show, rename or delete a template | 1 |
| `GET /templates/{id}/files/{document}` | Download one of the files a template was made from | 1 |
| `DELETE /templates/{id}/files/{document}` | Take out a contract that was added to the template | 1, 6 |
| `POST /templates/{id}/standard` | Save the wording choices, revision flags and decisions as the standard; also "Mark as reviewed" | 6 |
| `GET /templates/{id}/form` | The job form, with values reused from earlier contracts | 3 |
| `POST /templates/{id}/extract` | Read pasted job notes into form values (AI) | 3 |
| `POST /templates/{id}/check` | Check the job values | 3 |
| `POST /templates/{id}/fill` | The fill plan SuperDoc applies in the browser | 4 |
| `POST /templates/{id}/ready` | Run the seven checks on the exported file; returns a token and the comparison with the previous contracts | 5 |
| `POST /ready/{token}/confirm` | Renee confirms the comparison; download, sending and adding open | 6 |
| `POST /ready/{token}/add-to-template` | Add the confirmed contract to the template's contracts | 6 |
| `GET /ready/{token}/download` | Download the checked contract (refused unless it is ready and confirmed) | 6 |
| `POST /ready/{token}/send` | Email the contract to the selected reviewers | 6 |
| `GET`, `POST`, `DELETE /reviewers` | List, add or remove a reviewer's email | 6 |
| `GET /contracts`, `/contracts/{file}`, `/contracts/{file}/structure` | The sample files, and one sample's paragraphs and runs | — |
| `POST /exports` | Local only (`APP_ENV=local`): keeps a browser export in `storage/app/private/exports` for inspection | — |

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
others) and Renee decides. The effective date starts as today; when the work starts earlier than that, it is left
empty for Renee to fill in, because a contract cannot take effect after the work starts. For the brief's job, type a
date up to July 13, 2026, for example June 22, 2026.

## Sending for revision

On the last screen Renee registers the emails of the people who review contracts (once; they are kept in
`storage/app/private/reviewers.txt` for the next contracts), ticks one or more, and sends. The email attaches
the contract and names every clause she flagged, with the wording used and the other versions.

Out of the box `MAIL_MAILER=log`: nothing leaves the machine, and the email is written to
`storage/logs/laravel.log`. To deliver it, set the `MAIL_*` values in `.env` to a real SMTP server.

## AI (optional)

With `OPENAI_API_KEY` set in `.env` (model `OPENAI_MODEL`, default `gpt-4o-mini`), the AI does two things, and only
suggests:

- **Mapping fields** (screen 1): names each field from the catalog, finds the values that never change and the scope
  description. The conditions in `resources/analysis/conditions.md` that matter are picked by keyword search (BM25)
  and sent with the fields. Code checks every suggestion: the value must exist in every file and fit the field's type.
- **Reading job notes** (screen 3): pre-fills the form; every value is shown, can be edited, and is checked by code.

The AI never writes contract text: amounts in words, date formats and the document itself are written by code.
Without a key, or when the AI fails, the conditions are matched by rules and the job values are typed in the form.

## Tests

```sh
composer test                   # the Pest suite, without the live AI tests (no key needed)
php artisan test --group=live   # the real AI test (needs OPENAI_API_KEY)
```
