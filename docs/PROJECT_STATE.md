# Management Hub project state

## MySQL service for CI (2026-12-16)

The validation job pulls the official MySQL 8.0 image from Amazon ECR Public.
This changes only the test image source after Docker Hub returned HTTP 429.
The ECR manifest matched the digest of the previous successful validation.
The database settings, tests and production release checks are unchanged.

## Public Garcia room catalogue (2026-12-16)

Prepared for both languages. The public catalogue opens on available rooms.
Availability buttons select a new set and clear the optional bathroom filter.
Selecting the active bathroom type again clears that filter. Each of the 15
rooms has one card, including a compact entry for rooms without a gallery.
Keep availability in the static cards and embedded room data consistent in
both editions. The UI tests check the initial display and filter combinations.

Read the [full project state through 17 November](PROJECT_STATE_through_20261117.md) together with the updates below. It includes outstanding work, operational decisions and the previous release history.

## Paper invoices — reconciling a TOConline batch (2026-11-18)

A single reply can report purchases by issuer, files archived by attachment name
and refusals in separate sections. The Hub reconciles signed evidence against the
actual email and keeps a per-document outcome. A complete, uniquely attributable
supplier group can be confirmed together. Missing or conflicting results leave
the affected documents available for review. See [the invoice flow](invoices-multiplatform.md#reviewing-a-toconline-batch).
The manager can compare all PDFs in a submitted group and explicitly resolve a
missing result. Historical reconciliation reads retained replies; it does not
submit another copy. The exact run diagnostic includes the basis for a recorded
confirmation and the number of recorded attempts per document.

Release status: prepared. Verify the integrated commit, deployed version and verified functional result separately.

## Fiscal QR review

The existing receipt worker rechecks preserved single-page PDFs. A one-time recovery targets two approved sets of historical reviews. Verify delivery through the signed response ledger after deployment.

Due QR rereads take priority over moving ready siblings within the same retry priority. This lets the existing attachment and hourly limits apply to grouped messages. Future retries remain independent.

## TOConline read-only reply trace (2027-01-01)

Use the protected WHM EmailTrack and cPanel mailbox inspection for receipt
diagnosis. The time-limited audit retains separate response classifications
and compares parsed fields with independent markers under ephemeral keyed
tags. Only the sealed report is logged. Its temporary private key stays off
the repository and runner. Once the bounded interval becomes stale, the
workflow uses its existing aggregate inspection. Neither path queues replies,
changes mail flags or writes to receipts. Timing alone never proves acceptance.

The WHM audit separates transport, listing and message failures. It limits
message reads to the audit interval, seals partial findings and reports
incomplete scans as failures. No credentials or raw mail enter the report.

## TOConline supplier and preparation replies (2027-01-02)

Supplier parsing and matching now share the same nine-digit syntax, including
prefix 3. Buyer settings are unchanged. Reply projection v4 rechecks retained
messages through existing DKIM, recipient, time and identity checks without
sending PDFs. An individually identified archived purchase in preparation is
pending final confirmation, outside the error count and manual resend choices.
Unidentified supplier rows remain subject to batch review. A later authenticated
definitive result can still resolve the purchase.

### Historical refusal audit

The temporary TOConline diagnostic reads one fixed historical hour via WHM. It isolates wrong-recipient sections and seals structured evidence only. No raw mail is logged. It expires on 2027-01-03 at 12:00 UTC. No delivery, reconciliation or invoice state changes are performed by this audit.

## Paper receipt verification

Unambiguous provider refusals appear individually. The buyer check now uses independent Drive OCR when a Gemini-only purchase would automatically pass. Rebuild the local source map with Graphify 0.9.130 and tree-sitter-php on PATH using `python3 tools/invoice_graph.py`. Query with `graphify explain verifyPrintedBuyer --graph graphify-out/invoices/graph.json`.
