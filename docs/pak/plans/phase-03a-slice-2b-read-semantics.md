# Phase 03A Slice 2B — Historical Read Semantics

## 1. Status, purpose, and limited scope

Document status: ACCEPTED_TECHNICAL.

Manual approval date: 1 December 2026 (Asia/Jakarta).
Authority: project owner's manual approval declaration in this conversation.
This is a technical implementation clarification, not a business or
regulatory contract change. Approval authorizes documentation finalization
only, not implementation.

This addendum clarifies only:
- P03A-2B-T01: historical query transaction ownership;
- P03A-2B-T02: full-case corruption scope.

Scope:
- revisions(actor, case_id);
- find(actor, case_id, ledger_revision_id).

Pre-addendum technical baseline (not a claim about future Git HEAD):
- Branch: feature/pak-phase-03
- HEAD: d322d2d49ecd963aa716d916a0f80931a6eadbee
- Slice 1: ACCEPT
- Slice 2A: ACCEPT

This document does not authorize implementation, test execution,
database operations, deployment, or production activation.

## 2. Parent authority

Parent frozen contract:
[Phase 03A Credit Ledger](phase-03a-credit-ledger.md),
especially sections 6, 7, 10, 11, 14, 16, 20, and 21.

Phase 03 decisions:
[Phase 03 Decision Record](../phase-03-decisions.md).

These clarifications do not amend business or regulatory decisions
and do not reopen accepted Slice 1 or Slice 2A.

## 3. P03A-2B-T01 — Transaction-neutral historical query

Decision status: ACCEPTED_TECHNICAL.

Historical revisions() and find() are transaction-neutral.

They must not:
- begin, commit, or roll back a transaction;
- create transaction ownership or alter caller transaction bookkeeping;
- change isolation;
- acquire writer locks or use SELECT FOR UPDATE;
- invoke preparation, assessment, or writer coordinators.

All requested-case historical integrity evidence must be acquired
through one consistent non-locking SQL statement on the same connection.
The result must be fully materialized before validation and DTO mapping.

Accepted authorization may execute its own permission reads before
the historical statement. Those reads are not a substitute for any
historical integrity evidence.

The historical statement must include:
- exact requested case existence and internal person ownership evidence;
- every revision belonging to that case;
- every entry belonging to those revisions;
- same-case predecessor evidence;
- typed source existence, ownership, and required immutable source
  value/version/provenance projections;
- required referenced-record existence evidence without sensitive payloads.

Use LEFT JOIN semantics so empty history, missing children, and invalid
references remain distinguishable. Do not filter away unsupported
components or incomplete revisions.

find() must not restrict the historical dataset to the requested revision
before full-case validation. Do not use LIMIT, pagination, DISTINCT, or
aggregation to hide integrity-relevant rows.

Repeated parent rows caused by entry joins must be grouped by stable
persisted primary keys. Distinct entry IDs remain distinct entries.
Unexpected conflicting projections must fail; they must not be repaired.

No lazy-loaded relation or follow-up integrity query is allowed after
materialization. Models must not escape into response DTOs.

Caller-owned transactions remain owned by the caller. Results follow the
connection's existing visibility, including the caller's uncommitted
writes. No global latest-committed freshness guarantee is made.
Success and failure must leave caller transaction ownership unchanged.

Consistency and non-locking behavior must be verified in supported
SQLite configurations and the accepted MariaDB InnoDB/REPEATABLE READ
environment. This decision does not authorize dirty reads, unsupported
isolation, or automatic isolation repair.

## 4. P03A-2B-T02 — Full-case corruption scope

Decision status: ACCEPTED_TECHNICAL.

Both operations validate the complete requested-case historical chain
and all corresponding ledger entries before returning a successful DTO.

After exact-target existence checks, any corrupt revision or entry in
the requested case causes a sanitized integrity failure.

A valid older revision must not be returned while another revision or
entry in that same case fails integrity validation.

There is no partial-success history, silent filtering, automatic repair,
gap repair, or selection of MAX(revision_number) as a corruption workaround.

Corruption in an unrelated case must not block the requested case.
Do not expand validation by traversing foreign incoming references.

A valid case with no revisions has empty history.
Corrupt history must never be represented as empty.
A missing or foreign requested revision must never be replaced by latest.

## 5. Error precedence

Apply this precedence:
1. Authorization failure.
2. Malformed target identifier.
3. Missing requested case.
4. Missing or cross-case requested revision, for find() only.
5. Requested-case historical integrity failure.
6. Successful immutable DTO response.

For revisions(), step 4 does not apply.

Missing and cross-case revision responses must be indistinguishable.
Do not query a foreign case to disclose why the target is unavailable.

Validation must not silently coerce malformed identifiers.
Internal comparisons must preserve exact identifier values.

Database/infrastructure failures remain sanitized technical failures.
They must not be converted into empty history, missing targets,
UNASSESSABLE, or fabricated integrity diagnostics.

Error payloads must not include foreign record details, sensitive source
payloads, SQL, credentials, private paths, or exception traces.

## 6. Historical integrity requirements

Validate:
- same-case and canonical-person ownership;
- one initial revision numbered 1 with NULL predecessor and NULL reason;
- contiguous revision numbers and exact predecessor links;
- no self-reference, cycle, branch, disconnected root, or missing link;
- exactly one CONVERSION entry per revision;
- correct entry membership and typed source ownership;
- supported stored schema/contract/version fields;
- stored reason validity and byte capacity without rewriting it;
- canonical exact operands and TEXT capacity;
- valid saved coverage;
- equality of entry amount, coverage, and copied immutable provenance
  with the referenced saved source fields.

Assessment sequence/fingerprint stored on an entry are historical
acceptance metadata. Do not compare them to current review metadata
as a historical-read eligibility gate.

Do not require:
- case DRAFT status or finalized_at NULL;
- captured case version equal to current case version;
- current case rule/range equal to historical source context;
- current source PREVIEW/active state;
- absence of current supersession metadata;
- current authoritative freshness.

Historical reads do not rebuild conversion calculations, resolve current
dependencies, or certify posting/finalization eligibility.
They do not perform period-based independent contribution calculation.

Read validation must not invoke model saving hooks or normalize corrupt
persisted data into an accepted representation.

## 7. Authorization and privacy

Reuse PakLedgerAuthorization::authorizeRead().

Required bundle:
- active actor;
- pak.access;
- pak.case.view;
- pak.ledger.view;
- pak.conversion.view.

Do not require pak.ledger.calculate or the assessment permission bundle
for historical reads.

Do not add role-name bypasses or employee-portal ownership semantics.
Exact case/revision/source ownership checks remain mandatory.

Internal service response DTOs must be immutable and explicitly projected.
The whitelist below defines an internal service return contract; it does
not implement or authorize a public API, route, or endpoint.

Revision summary fields:
- id;
- pak_case_id;
- revision_number;
- predecessor_revision_id;
- created_at.

Revision detail adds:
- snapshot_schema_version;
- ledger_contract_version;
- one entry DTO.

Entry DTO fields:
- id;
- component_type;
- pak_conversion_run_id;
- source_revision_number;
- source_rule_set_id;
- exact numerator/denominator;
- coverage_start;
- coverage_end.

Historical created_at is represented as a scalar timestamp string in
`YYYY-MM-DD HH:MM:SS` form, preserving the value returned by the supported
database connection. Do not append `Z`, an offset, or an inferred timezone,
or claim an original timezone that is absent from persisted data.
Coverage dates are scalar `YYYY-MM-DD` strings. Do not return mutable
date objects or silently convert historical timestamps to a guessed zone.

Person identities, creator metadata, revision reason, validation
fingerprints, historical assessment tokens, and joined validation
columns remain internal in initial Slice 2B.

Do not expose full Eloquent models, employee/source snapshots, documents,
private paths, or current personnel attributes.

List ordering is revision_number DESC, id DESC after successful
integrity validation. Ordering must not conceal invalid history.

## 8. Zero-write and test obligations

Both operations must perform no application-data, schema, audit,
lifecycle, or version mutations.

Required SQLite and MariaDB tests:
- every missing read permission and invalid actor condition;
- revoked grants with preloaded actor relations;
- malformed/missing/cross-case target precedence;
- valid empty history versus corrupt history;
- exact historical targeting without retarget;
- full-case rejection when another revision is corrupt;
- unrelated-case corruption isolation;
- gap, root, predecessor, cycle, branch, and entry-cardinality failures;
- immutable exact-value and saved-provenance output;
- historical reads after case/source lifecycle changes;
- one historical integrity statement with no follow-up lazy queries;
- joined-row grouping without hiding additional entries;
- DTO whitelist and zero-query serialization;
- explicit historical timestamp representation without invented timezone;
- zero writes and no audit events;
- caller transaction preservation on success and failure;
- supported snapshot consistency and absence of explicit writer locks.

Constraint-protected corrupt states must be tested through pure validator
inputs where necessary. Do not disable foreign keys or uniqueness.

Use the accepted disposable database guards before destructive test
setup. MariaDB execution requires separate host ownership preflight,
harness integrity checks, and explicit authorization.
SQLite is not evidence of MariaDB behavior.

## 9. Out of scope

No prepare(), assess(), initial writer, rebuild writer, accumulation,
KP/KJ target calculation, finalization, correction workflow, UI, routes,
portal, production adapter, migration, or schema change.

D1 remains BLOCKED / DEFERRED.
Synthetic source identifiers, scraping, and unofficial endpoints remain
NOT ALLOWED.

OPEN_BUSINESS and OPEN_REGULATORY gates remain unchanged.
P03-OD-10 finalization remains GATED.
Production changes and activation remain NOT AUTHORIZED.

## 10. Risks and remaining gates

Full-case validation trades historical-read availability for explicit
integrity failure when any requested-case revision or entry is corrupt.

Materialization cost grows with history size. Do not silently truncate
history or introduce an arbitrary regulatory/value cap.

Caller transaction visibility may be older than external committed state
and may include caller-local incomplete work. This is not freshness
assessment and does not authorize publication of uncommitted results.

Completed gates:
1. COMPLETE — Manual approval of this technical addendum, including
   P03A-2B-T01 and P03A-2B-T02, on 1 December 2026 (Asia/Jakarta).

Remaining gates:
1. PENDING — Separate limited Slice 2B implementation authorization.
2. PENDING — Source review and approved SQLite/MariaDB verification.
3. PENDING — Slice 2B acceptance.

Approval of this document alone does not authorize code or database work.
