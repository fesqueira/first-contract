# First Contract: from Word files to a contract in 10 minutes

## The problem, and for whom

Renee needs a subcontract out today and will not learn new software. Marcus paid 10% retainage on a 5% deal because
an old contract was copied. Priya allows software to fill names and numbers, never AI rewriting legal text. Customer
Success loses customers who send nothing in week one, and onboarding takes a call and days of work.

So the contract comes first and the template is a byproduct, saved on the way, with no appointment with Customer
Success. One screen at a time, in plain words, so there is almost nothing to learn. Behind it, the back end is built for
a careful company: legal text locked, every value checked by code, no download until seven checks pass and Renee has
confirmed what differs from her previous contracts.

## How to use it, screen by screen

Run `composer run demo` and open http://127.0.0.1:8000.

```mermaid
flowchart LR
    A["1 · Your contracts"] -- files differ --> B["2 · Standard wording"]
    A -- files agree --> C
    B --> C["3 · This job"]
    C --> D["4 · Check the document"]
    D --> E["5 · Ready to send"]
    E -- a check fails --> C
    E -- 7 checks pass --> F["6 · Done: compare, confirm, download"]
    F -- change a value --> C
    F -- add to the template --> A
    classDef ai fill:#eef4ff,stroke:#5b7fd6
    class A,C ai
```

1. **Your contracts.** Drop two or more past subcontracts (.docx), or click "Use Northgate's sample files". What
   changes between them becomes a field, named from the catalog; the rest is locked as approved text and saved as a template.
2. **Standard wording.** Differing clauses side by side with source and date, the newest one preselected. "Include
   this clause" adds or removes a clause; "Flag for revision" asks the legal team; "Change the wording" reopens it.
3. **This job.** Paste the job notes and click "Fill the form from my notes", or type. A known project brings its
   details and the next subcontract number is suggested. Retainage stays empty: Renee sees what each file says (5% in
   the latest, 10% in the others) and decides. An effective date after the work starts or ends stops her here.
4. **Check the document.** The filled contract in its Word layout, values highlighted; clicking one jumps to its field.
5. **Ready to send.** Renee confirms each deviation, such as the retainage. Seven checks run (fields, amount in words,
   dates, legal text unchanged, deviations, no old values in header, footer or properties, file opens in Word); each
   problem is explained in plain words.
6. **Done.** The contract next to the previous ones: legal text unchanged, retainage first, then every value, each marked
   same or different from the most recent contract. Renee confirms or changes; only then can she download it. "Add this
   contract to the template" keeps the most recent contract current, with no new template to create, and can be undone.
   "Send for revision" emails the contract and the flagged clauses to the reviewers she ticks.

**The Bayside contract** in `output/` needed four things the brief does not give. Retainage is 5%, as in the most recent
contract (Palmetto); the effective date, June 22, 2026, is our assumption (three weeks before the start, as in
Palmetto); the number, SC-006, is the next one for the project; the project's number, address and owner come from Palmetto.

## Where AI works, and where it does not

| Step | Who does it |
| --- | --- |
| Find what changes between the files | Code |
| Name fields from the catalog; find values that never change; recognise the scope text | AI suggests; code checks the value is in every file and fits the type |
| Read the pasted job notes into the form | AI pre-fills; Renee edits and confirms every value |
| Amount in words, date formats and order, writing values, legal-text check, comparison with previous contracts | Code only |
| Retainage, subcontract number, wording, clauses, final confirmation, adding to the template | Renee; the legal team reviews |

The AI only suggests data (the blue screens above), and a person confirms it; it never writes contract text. Without a key, rules replace it.

## What we did not build, and why

- **Email automation on the Done screen:** sending the contract to the subcontractor and reviewers, following replies,
  reminding and recording approval. It needs a mail provider, contacts, reply and bounce handling, so with about six
  hours we refined the main flow instead. Today the revision email is real but written to the log (`MAIL_MAILER=log`).
- **Paths A, B and D:** one file repeats the retainage mistake; template setup first slows day one; AI drafting breaks Priya's rule.
- **Login, database, e-signature, legal-text editing, a clause library, mobile:** out of scope; data is plain files.

**Catalog:** added `contract_effective_date` (not the start date; the old one would stay) and `scope_retainage_percent` (never copied).

## Risks

- **Keyword search.** The AI reads the analysis rules picked by keyword search (BM25), not embeddings. It works well on
  short contracts like Northgate's; on long ones the same idea comes in many words, and keywords can miss the right rule.
  We chose it anyway: the same answer every time, so anyone can see why a rule was picked; offline, with no database or
  cost; and safe when it misses, because code drops any suggestion it cannot confirm. Embeddings come next for long contracts.
- **A wrong label that fits the type** passes code (screen 4 and Renee are the guard); testing used mainly the samples.

- **A contract added to the template before it is signed** can become the reference for the next one. Adding is Renee's
  choice, never automatic, and one click takes it out.

## How we would know it works

Time to download (10 minutes or less the first time); new customers with a contract in week one, without a call;
contracts with changed legal text (must stay zero); AI suggestions corrected per field (when keywords fall short).
