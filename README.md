# First Contract

Northgate's operations manager starts every subcontract from a copy of the last one, edited by hand in Word. This
prototype takes her past contracts and gives her a new one, ready to send, in about ten minutes. A reusable template is
saved along the way.

- **The legal text is never touched.** Only the values change, and every paragraph is compared with the approved text.
- **Nothing is copied without being seen.** A value the past contracts disagree on, such as retainage, is always her decision.
- **No download until it is right.** Seven checks run on the Word file itself, then she confirms how it compares with her
  previous contracts.

Why it was built this way, what was left out and the risks: [PRODUCT.md](PRODUCT.md).

## Run it

You need PHP 8.3+ (with the `zip`, `dom` and `mbstring` extensions), Composer, Node.js 20.19+ or 22.12+, and npm.

```sh
composer run demo
```

Open http://127.0.0.1:8000. The command creates `.env`, installs the packages, builds the front end and serves the app.
For another port: `SERVER_PORT=8001 composer run demo`.

There is no database, no login and no key to set up. Without an AI key every step still works; the job's values are
typed instead of read from notes ([AI](#ai-optional)).

**Online:** https://firstcontract.simplificatech.pro runs the latest `main`. The user and password come with the
submission. Everyone who enters shares the same templates and contracts, so please use the sample files or made-up data.

## Make the Bayside contract

1. **Your contracts.** Click "Use Northgate's sample files", then Next. Screen 2 is skipped: the three samples use the
   same wording.
2. **This job.** Paste the notes below and click "Fill the form from my notes".

   ```text
   Bayside Concrete Co. for the Lakewood Elementary School Addition project. Scope: concrete foundations and slab on grade. Contract sum: $638,000. Start: July 13, 2026. Completion: November 20, 2026. Signer: Luis Ferreira, Owner. Address: 5100 Gandy Blvd, Tampa, FL 33611. License: CGC1533310.
   ```

   The project's number, address and owner come from the Palmetto contract, on the same project. Check the two
   suggestions: the scope name and the next subcontract number, NB-2026-047-SC-006.
3. **Decide what the notes do not say.** Retainage: 5% in the most recent contract, 10% in the other two. Effective
   date: up to July 13, 2026, the day the work starts; we used June 22, 2026.
4. **Check the document.** The filled contract in its Word layout. Click a highlighted value to change it.
5. **Ready to send.** Confirm the retainage and see the seven checks pass.
6. **Done.** Compare with the previous contracts, confirm, and download. "Add this contract to the template" makes it one
   of the contracts the next one is compared with.

The result is in [`output/`](output/), as .docx and PDF.

**Worth trying:** 10% retainage (marked "Different" on the last screen), NB-2026-047-SC-005 as the number (already used),
"late November" as the completion date, or an effective date after the start of the work.

<details>
<summary><strong>Two more jobs to paste</strong></summary>

**An informal email, on the samples' other project (Riverside)**

```text
Hi Renee, we're going with Sunshine Glass & Glazing LLC for the windows and storefronts at Riverside Medical Office Building. They'll furnish and install all exterior windows, curtain wall and storefront entrances. Price is $286,400. They can start on August 3, 2026 and finish by 12/11/2026. Their office is 3300 W. Cypress St, Tampa, FL 33607, license CGC1528847. Contract will be signed by Diane Morales, Vice President. Thanks, Daniel
```

Expect the project details from the most recent Riverside contract (Gulfstream, March 9), the number NB-2026-031-SC-023,
"12/11/2026" read as December 11, 2026, and "Daniel" left out: the general contractor is not a field.

**A new project, in none of the samples**

```text
New job: Harbor View Clinic Renovation, project NB-2026-058, at 410 Bayshore Blvd, Tampa, FL 33606, owned by Harbor View Health Group. Subcontractor: Gulf Coast Roofing Inc., 7720 N. Nebraska Ave, Tampa, FL 33604, license CCC1331902. Scope: tear-off and replacement of the low-slope roof with a TPO membrane system. $154,900. Start September 14, 2026, complete October 30, 2026. Signer: Mark Ellison, President.
```

Expect every value from the notes, nothing from the samples, and no number suggested: type one, for example
NB-2026-058-SC-001.

In every job, retainage starts empty. The effective date starts as today, or empty when the work starts before today.

</details>

## How it works

Laravel 13 reads, compares and checks the Word files. Vue 3 runs the six screens. SuperDoc shows, fills and exports the
contract in the browser.

```mermaid
flowchart LR
    A[Past contracts] --> B[Line up the paragraphs]
    B --> C[Find and name the values that change]
    C --> D[(Template)]
    D --> E[Values for this job]
    E --> F[SuperDoc fills the Word file]
    F --> G[Seven checks on that file]
    G --> H[Compare, confirm, download]
    H -. add to the template .-> D
```

In the back end each class has one job. The main folders in `app/Services`:

| Folder | What it does |
| --- | --- |
| `Docx/` | Reads a .docx down to its runs, lines up the paragraphs of several contracts and finds the values that change |
| `Mapping/` | Names each value from the catalog: the AI suggests, code verifies |
| `Formats/` | Stores values by meaning, writes every spelling of them (capitals, 07/13/2026, amount in words) and compares them with earlier contracts |
| `Deviations/`, `Wording/` | Find the business terms and the clauses the contracts disagree on |
| `Templates/` | Creates, saves and updates templates, including adding a confirmed contract (`TemplateSamples`) |
| `Job/` | The job form, reading the notes, checking each value and the order of the dates, and the edits SuperDoc makes |
| `Ready/` | The seven checks (`ReadinessReport`) and the comparison with the previous contracts (`ContractComparison`) |
| `Revision/` | The reviewers' emails, and sending the contract to them |

The front end is in `resources/js`: one component per screen in `screens/`, the state of the flow in
`stores/wizard.js`, and the SuperDoc edits in `fill.js`. The merge fields and the rules for recognising them are in
`resources/analysis/`. Templates, contracts and reviewers are plain files in `storage/app/private`.

<details>
<summary><strong>HTTP routes</strong></summary>

JSON, except the downloads. Each route is an invokable controller, listed in [routes/web.php](routes/web.php).

| Route | What it does | Screen |
| --- | --- | --- |
| `GET /` | The app | all |
| `GET`, `POST /templates` | List templates; create one from uploaded files or the samples | 1 |
| `GET`, `PATCH`, `DELETE /templates/{id}` | Show, rename or delete a template | 1 |
| `GET /templates/{id}/files/{document}` | One of the contracts a template is made from | 4 |
| `DELETE /templates/{id}/files/{document}` | Take out a contract that was added later | 1, 6 |
| `GET /templates/{id}/form` | The job form | 3 |
| `POST /templates/{id}/extract` | Read the notes into values (AI) | 3 |
| `POST /templates/{id}/check` | Check the values | 3 |
| `POST /templates/{id}/fill` | The edits SuperDoc makes | 4 |
| `POST /templates/{id}/ready` | Run the seven checks on the file; returns a token and the comparison | 5 |
| `POST /ready/{token}/confirm` | Confirm the compared contract | 6 |
| `GET /ready/{token}/download` | Download it, once ready and confirmed | 6 |
| `POST /ready/{token}/add-to-template` | Add it to the template | 6 |
| `POST /ready/{token}/send` | Email it to the reviewers | 6 |
| `POST /templates/{id}/standard` | Keep the wording choices, flags and decisions | 6 |
| `GET`, `POST`, `DELETE /reviewers` | The reviewers' emails | 6 |
| `GET /contracts`, `/contracts/{file}`, `/contracts/{file}/structure` | The sample files, and what is read from one | |
| `POST /exports` | Local only: keep a file exported by the browser, to inspect it | |

</details>

<details>
<summary><strong>Inspect a .docx from the command line</strong></summary>

Without file names, every command but `docx:read` uses the three samples.

```sh
php artisan docx:read subcontract-gulfstream-mechanical.docx   # paragraphs of body, header and footer (--runs, --json)
php artisan docx:align                                         # the contracts lined up, row by row
php artisan docx:fields                                        # the values that change, and every place they appear
php artisan docx:map --rules -v                                # the catalog code of each value, and why (without --rules: AI, if a key is set)
php artisan docx:analyze                                       # the whole analysis behind a template
```

</details>

## AI (optional)

Set `OPENAI_API_KEY` in `.env` (the model is `gpt-4o-mini`, or `OPENAI_MODEL`). The AI only suggests, in two places:

- **Naming the values** when a template is created. Code checks that each value is in every file and fits the field's type.
  Without a key, rules do it.
- **Reading the job notes** into the form. A value that is not in the notes is dropped; only
  the scope name may be a suggestion, which Renee has to check. Without a key, the form is typed.

It never writes contract text: amounts in words, dates and the document itself are written by code.

## Email

"Send for revision" emails the contract and the clauses Renee flagged to the reviewers she registered. By default nothing
leaves the machine: the email is written to `storage/logs/laravel.log`. To deliver it, set the `MAIL_*` values in `.env`.

## Tests and deploy

```sh
composer test                   # the whole suite, no key needed
php artisan test --group=live   # one test with the real AI (needs the key)
```

GitHub Actions runs the suite on every branch and pull request ([ci.yml](.github/workflows/ci.yml)). On `main` it then
publishes the site ([deploy.yml](.github/workflows/deploy.yml)); if a test fails, nothing is published.

For development with hot reload: `composer dev`.

## Also in this repository

- [PRODUCT.md](PRODUCT.md): the problem, the flow, AI and people, what was not built, risks and metrics
- [`output/`](output/): the Bayside Concrete contract the app produced
- [`ai-history/`](ai-history/): the AI sessions used to build this, exported unedited
- [`docs/`](docs/): the three sample subcontracts from the brief
