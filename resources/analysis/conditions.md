# Analysis conditions

The knowledge base of the field mapper (T13). Each `##` section is one condition. The AI step
receives the conditions retrieved for its candidates; the rule-based fallback matches the cues
literally.

- `Code:` the catalog code the condition is about (none for general rules).
- `Cues:` how contracts usually introduce the value, separated by `|`. `{value}` is the value,
  `…` allows any words in between. Words are compared without case or punctuation. The text
  before a value includes the article heading, the table's column header and row label, and the
  label in front of the value ("Name:").

## Who the values describe
Values that are the same in every file describe the company that uploaded them: the buying company
(the general contractor, codes starting with buying_company_). Values that change from file to file
describe the subcontractor, the project or the job, never the buying company. A project value can be
the same in two files and different in the third: two subcontracts on the same project.

## Exact text only
Return every value exactly as it is written in the contract, character for character. Never correct,
complete, reformat or translate a value. If a value is not written in the contract, do not return it.

## When no code fits
When no catalog code describes a value, return no code (null). A person maps it, or the catalog is
extended. A wrong code is worse than no code.

## Capitals and other spellings
The same value can appear in capitals (the signature block) or in another format (a date written
out and as MM/DD/YYYY, an amount in words and in figures). Those are spellings of one value; each
spelling is mapped on its own and converted by code, never by AI.

## Signature block dates
A date written next to a signature (Date: 03/09/2026) is the date that party signed. It is not the
start date, the completion date or the date the subcontract must be signed by.

## Legal text is never a field
Amounts, periods and places that belong to the approved legal text are not fields even when they look
like values: insurance limits ($1,000,000 per occurrence), notice periods (seven (7) calendar days),
payment terms (within ten (10) days), the governing law state and venue county. They are the same in
every file because counsel approved them.

## Scope description
Code: scope_description
Cues: scope of work … {value}
The paragraph that describes the work this subcontractor performs (systems, materials, drawings
references). It changes completely from one contract to the next and is written as prose, not as a
name or number. It is per-contract content, not a reworded legal clause. A clause whose obligations,
rights or legal terms change is a wording difference for counsel, never a scope description.

## General Contractor Name
Code: buying_company_name
Cues: by and between {value} | contractor {value} | notices to contractor shall be sent to … {value}
Legal name of the company issuing the subcontract (the buyer). Usually appears in the opening paragraph
with "(“Contractor”)", in the signature block under CONTRACTOR, and in the header.

## General Contractor Office Address
Code: buying_company_issuing_office_address
Cues: with offices at {value} | contractor … address {value}
Full address of the buyer's issuing office, often after "a Florida corporation with offices at".

## General Contractor Signer Name
Code: buying_company_default_signer_name
Cues: contractor … name {value} | notices to contractor shall be sent to {value}
Person who signs for the buyer: the Name line under CONTRACTOR in the signature block.

## General Contractor Signer Title
Code: buying_company_default_signer_title
Cues: contractor … title {value}
Job title of the buyer's signer: the Title line under CONTRACTOR in the signature block.

## General Contractor License
Code: buying_company_license
Cues: contractor license {value} | contractor license no {value} | contractor license number {value}
Buyer's contractor license number.

## Subcontractor Name
Code: selling_company_name
Cues: contractor and {value} | subcontractor {value} | {value} subcontractor
Legal name of the subcontractor (the seller): in the opening paragraph before "(“Subcontractor”)",
in the notices clause, in capitals under SUBCONTRACTOR in the signature block, and in the footer.

## Subcontractor DBA
Code: selling_company_dba
Cues: doing business as {value} | d b a {value} | dba {value}
Trade name the subcontractor does business as.

## Subcontractor Address
Code: selling_company_issuing_office_address
Cues: with offices at {value} | subcontractor … address {value}
Full address of the seller's office: after the subcontractor's name in the opening paragraph and in
the notices clause.

## Subcontractor License Number
Code: selling_company_license_number
Cues: subcontractor license {value} | subcontractor license no {value} | subcontractor license number {value} | license no {value}
Seller's contractor license number, often in the project information table.

## Subcontractor Tax ID
Code: selling_company_tin
Cues: tax id {value} | tin {value} | ein {value} | taxpayer identification number {value}
Seller's taxpayer identification number.

## Subcontractor Signer Name
Code: selling_company_default_signer_name
Cues: subcontractor … name {value} | notices to subcontractor shall be sent to {value}
Person who signs for the seller: the Name line under SUBCONTRACTOR and the notices addressee.

## Subcontractor Signer Title
Code: selling_company_default_signer_title
Cues: subcontractor … title {value}
Job title of the seller's signer: the Title line under SUBCONTRACTOR in the signature block.

## Project Name
Code: project_name
Cues: project {value} | project name {value} | project known as {value}
Name of the construction project: in the project table, in the scope clause ("the project known as")
and in the header.

## Project Number
Code: project_number
Cues: project number {value} | project no {value}
Buyer's internal project number. The subcontract number often starts with it.

## Project Address
Code: project_location_address
Cues: project location {value} | project address {value} | located at {value}
Full address of the job site.

## Project Owner
Code: project_owner_name
Cues: owner {value} | owned by {value} | {value} owner
Company or entity that owns the project, defined as "(“Owner”)".

## Start Date
Code: project_estimated_start_date
Cues: commence the work on {value} | start date {value} | commencement date {value}
Date the work starts.

## Completion Date
Code: project_estimated_end_date
Cues: substantial completion … no later than {value} | completion date {value}
Date the work must be substantially complete.

## Scope Name
Code: scope_name
Cues: subcontract agreement {value} | scope {value} | trade {value}
Short name of the trade or scope (HVAC Work, Electrical Work), usually right under the title.

## Subcontract Number
Code: scope_contract_number
Cues: subcontract no {value} | subcontract number {value}
Number of this subcontract, in the header and in the project table.

## Contract Amount
Code: scope_amount
Cues: {value} the contract sum | contract sum {value} | contract amount {value}
Contract sum in figures ($956,200.00), right after the amount in words.

## Contract Amount in Words
Code: scope_amount_in_words
Cues: the sum of {value}
Contract sum written out in words (Nine Hundred Fifty-Six Thousand Two Hundred and 00/100 Dollars).

## Effective Date
Code: contract_effective_date
Cues: entered into as of {value} | made as of {value} | dated as of {value} | {value} the effective date | effective date {value}
Date the subcontract takes effect, defined in the opening paragraph as "(the “Effective Date”)". It is not
the start date of the work. The signature dates may repeat it in another format (MM/DD/YYYY).

## Retainage
Code: scope_retainage_percent
Cues: retainage of {value} | retainage {value} | retention of {value} | less {value} retainage
Share of each progress payment held back until the work is complete, written in words and figures
("ten percent (10%)"). It is agreed for each subcontract and must never be inherited from an old contract.

## Scope Due Date
Code: scope_due_date
Cues: signed by {value} | returned by {value} | due date {value}
Date the subcontract must be signed by.
