# First contract in 10 minutes

## Changes to the catalog

The catalog (`resources/analysis/catalog.json`) has two new merge fields. Every other field is unchanged.

| Code | Label | Type | Why |
| --- | --- | --- | --- |
| `contract_effective_date` | Effective Date | date | All three contracts define an "Effective Date" in the opening paragraph and sign "as of the Effective Date". It is not the start date (March 9 vs April 20 in the Gulfstream contract), so no existing field can hold it. Without a field, the old date would stay in the new contract. |
| `scope_retainage_percent` | Retainage | percent | Retainage differs between the files (10%, 5%, 10%). This is the mistake Marcus described: a copied contract kept 10% when the deal was 5%. As a field, the value is never inherited: Renee confirms it for each subcontract before the contract can be sent. |

The retainage needed a new type, `percent`. It is written in words and figures ("ten percent (10%)"), and code checks that both parts agree.

The signature dates (`03/09/2026`) are not a new field. They are the effective date written as MM/DD/YYYY, so code fills them from `contract_effective_date`.

Every field also has a `role`, which decides what happens to its value in a new contract:

| Role | Fields | In a new contract |
| --- | --- | --- |
| company | General contractor name, address, signer, license | Kept: it is Northgate's own data |
| party | Subcontractor name, address, license, signer | Entered for each contract |
| project | Project name, number, address, owner | Reused when the job is on a project used before |
| job | Amount, dates, scope, subcontract number | Entered for each contract |
| term | Retainage | Never copied. When the files disagree, Renee decides, with the most recent contract's value suggested |

Variation alone cannot tell a business term from a per-contract value: the subcontractor's name and the retainage both change between files. Only the role can.
