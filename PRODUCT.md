# First contract in 10 minutes

## Changes to the catalog

The catalog (`resources/analysis/catalog.json`) has two new merge fields. Every other field is unchanged.

| Code | Label | Type | Why |
| --- | --- | --- | --- |
| `contract_effective_date` | Effective Date | date | All three contracts define an "Effective Date" in the opening paragraph and sign "as of the Effective Date". It is not the start date (March 9 vs April 20 in the Gulfstream contract), so no existing field can hold it. Without a field, the old date would stay in the new contract. |
| `scope_retainage_percent` | Retainage | percent | Retainage differs between the files (10%, 5%, 10%). This is the mistake Marcus described: a copied contract kept 10% when the deal was 5%. As a field, the value is never inherited: Renee confirms it for each subcontract before the contract can be sent. |

The retainage needed a new type, `percent`. It is written in words and figures ("ten percent (10%)"), and code checks that both parts agree.

The signature dates (`03/09/2026`) are not a new field. They are the effective date written as MM/DD/YYYY, so code fills them from `contract_effective_date`.
