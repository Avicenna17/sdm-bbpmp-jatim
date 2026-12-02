# SDM–PAK Phase 03A — Slice 2C: Posting Preparation & Derived Ledger Assessment

**Document status:** **FROZEN TECHNICAL DESIGN v1.0 — OWNER APPROVED FOR DESIGN FREEZE / IMPLEMENTATION NOT AUTHORIZED**  
**Tanggal Design Freeze:** 2 Desember 2026 (Asia/Jakarta)  
**Manual decision:** Project owner menyatakan setuju atas rekomendasi manual Design Freeze v0.4 pada percakapan 2 Desember 2026. Approval hanya untuk pembekuan kontrak desain dan persiapan dokumentasi lokal; tidak mengotorisasi coding, test destruktif, Git commit/push/merge, atau deployment.  
**Repository baseline terakhir dilaporkan dan diuji pengguna:** `feature/pak-phase-03` @ `1986369dfe1aeb74a23606a4de50a05dfc80c45b`; clean at last reported checkpoint. Not reverified live in this document.  
**Parent authority:** `docs/pak/plans/phase-03a-credit-ledger.md`, especially §§5–9, 11, 13–14, 16, 18, 20–22. Parent overrides this addendum on any discrepancy.  
**Inputs reviewed:** Slice 2C DRAFT v0.3, archived parent technical contract, archived ten-file Phase 02 source-review package, and relevant persisted-model/test evidence described in v0.3. This review does not run new tests or access the user's repository/database.  
**Purpose:** Membekukan kontrak perencanaan Slice 2C tanpa menyatakan implementasi/acceptance runtime telah berhasil. **Dokumen ini dibuat di luar repository; status lokal/Git baru berubah bila project owner secara sadar menyalinnya ke repository.**

## 1. Decision record and classification

| Decision | Owner-approved direction | Frozen design contract | Runtime gate (not yet PASS) |
|---|---|---|---|
| **2C-D01** | Source/model mapping supported by evidence | Existing case/run/period schema is authoritative; no schema edits | Design supported; runtime tests pending |
| **2C-D02** | Candidate A preferred conditionally | Reuse accepted `ConversionAssessmentBuilder`, then conditional authoritative `ConversionOrchestrator` rebuild within **one owned snapshot** | Determinism/equality/query-cost must be proven |
| **2C-D03** | Safe, distinct failures | Fix request/transaction/auth/target/integrity/eligibility order in §7 | Review and acceptance tests |
| **2C-D04** | Strict readonly typed DTOs | Exact fields/types and privacy boundary in §5 | Review and serialization tests |
| **2C-D05** | Advisory flags only | Rules, canonical semantic tuple, no-op in §6 | Stale/empty/no-op tests |
| **2C-D06** | Owned RR read snapshot | Default connection, no caller transaction, read-only, no locks, cleanup in §8 | SQLite + disposable MariaDB tests |
| **2C-D07** | Corrupt source fails closed | Separate persisted-source corruption from recognized lifecycle/freshness ineligibility in §4 | Tamper/error taxonomy tests |

**Decision state:** Design contract **FROZEN by manual owner approval**. Runtime requirements remain **UNIMPLEMENTED / UNTESTED FOR SLICE 2C**. Any conflict with the frozen parent or accepted executable tests triggers a documented HOLD and a separately authorized design amendment; never silently weaken a gate.

## 2. Scope, invariants, and authoritative sources

### 2.1 In scope

- Read-only `prepare(actor, {pak_case_id, source_run_id})` for one exact saved conversion run and complete validated ledger history.
- Read-only `assess(actor, {pak_case_id, ledger_revision_id})` for one exact pinned historical ledger revision, with its pinned source (never a new source).
- Current source lifecycle/freshness/structural assessment and immutable domain DTOs.
- Bounded derived issue codes, transaction/isolation/authorization/privacy tests.

### 2.2 Frozen parent boundaries carried forward

- Ledger revision remains immutable, case-owned and versioned; current leaf is not proof of eligibility.
- Runtime contribution type is **CONVERSION only**; exactly one entry per successful ledger revision, sourced from one saved run's *exact total*, never per-period independent credits.
- A complete **saved requested range** may be a valid full-month subset of the case period; it must not be misrepresented as full-case finalization coverage.
- Exact rational pair uses `LedgerExactValue`/accepted Brick Math semantics; never float, rounded display, or SQL `SUM` over TEXT operands.
- `UNCHANGED` is comparison evidence, **not** approval. Historical readable does not imply currently eligible or usable.
- No implied opening/cutoff, Integrasi/BASIC source, target KP/KJ, administrative eligibility, full finalization readiness or PAK establishment.
- D1 adapter remains BLOCKED/DEFERRED; relevant OPEN_BUSINESS and OPEN_REGULATORY gates remain unchanged.

### 2.3 Source reuse

`PakCase`, `PakConversionRun`, `PakConversionPeriod`, `PakLedgerAuthorization`, `LedgerQuery`, `LedgerHistoryIntegrity`, `ConversionAssessmentBuilder`, `ConversionOrchestrator`, `ConversionPreviewDependencies`, `ConversionManifestBuilder`, `ConversionSaveability`'s accepted semantics and existing exact-value helpers are reused without modifying Phase 02 code by default. `ConversionSaveability::statusFor()` and model `saving` guards **cannot replace** read-time persisted validation.

## 3. Service API and transaction-neutral work

These are the **frozen proposed service/API names** for the future implementation, not claims that the files exist; code creation still requires a separate explicit implementation authorization.

| Candidate | Domain entry point | Role |
|---|---|---|
| `LedgerPostingPreparationService` | `prepare(User $actor, LedgerPostingPreparationRequest $request): LedgerPostingPreparationResult` | Coherent read of exact source and full ledger case history; advisory readiness |
| `LedgerDerivedAssessmentService` | `assess(User $actor, LedgerDerivedAssessmentRequest $request): LedgerDerivedAssessmentResult` | Read of pinned ledger revision and derived source usability |
| `LedgerSourceIntegrityEvaluator` | Internal transaction-neutral validator | Validate exact persisted source/run/period against allowed projection; no transactions or writes |
| Existing `ConversionAssessmentBuilder` | Internal `build(...)` | Accepted comparison, assessment sequence/fingerprint, recognized `UNASSESSABLE` distinction |
| Existing `ConversionOrchestrator` | Internal `build(...)` | Full authoritative preview/line projections for comparable candidate |

**Candidate A:** Within the service's **single owned transaction** and single coherent reader/snapshot, call builder once. For a structurally valid, lifecycle-compatible and comparable `UNCHANGED` candidate only, invoke orchestrator once more to obtain complete detailed projection and compare saved run/period fields. Never call public `ConversionAssessmentService::assess()` or `ConversionService::preview()` as nested participants; those own their own top-level transactions. Never run the second detailed build after recognized `UNASSESSABLE`, `CHANGED`, or known ineligible lifecycle states just to manufacture a result. Do not infer detail equality from fingerprint alone.

**Failure gate:** If double-build outputs disagree, unsupported errors appear, or performance/query growth is unacceptable on measured fixtures, report HOLD; propose Candidate B as a **separate approved change** to accepted Phase 02 internals. Do not silently refactor them in 2C.

## 4. Saved-source validation and derived diagnostic policy

### 4.1 Distinct categories

1. **Expected, valid ineligibility:** valid `REQUIRES_REVIEW`, historical `SUPERSEDED`, recognized not-active conditions, accepted `CHANGED` or recognized `UNASSESSABLE`, non-DRAFT/finalized case, non-leaf revision, or semantic no-op. Return only substantiated safe codes under §4.3.
2. **Persisted integrity failure:** malformed/contradictory saved run, period, snapshot, amount, provenance or case chain, including a corrupt `PREVIEW` run. Reject via sanitized integrity boundary. Do **not** convert corruption to `UNASSESSABLE` or to advisory false.
3. **Technical/infrastructure failure:** unexpected PDO/DB/serialization/runtime error or unexpected domain exception. Propagate sanitized failure, do not invent a business condition, and do not auto-retry.

A legitimate diagnostic `REQUIRES_REVIEW` run may have a NULL exact total. This is **not by itself** persisted corruption; it is ineligible. `PREVIEW` must satisfy complete eligibility-shape requirements and any malformed persisted data fail closed. A historically superseded source remains pinned in the ledger; do not retarget to its successor.

### 4.2 Persisted validation requirements

- Exact same-case/person/rule ownership; supported saved revision and predecessor identity; preserve source selection without using MAX/current run as replacement.
- State/status/active/supersession combination must be logically consistent; status-specific validation distinguishes legitimate lifecycle changes from contradictory persisted state.
- Supported version/rounding fields; canonical snapshot/manifest JSON, expected group keys including `versions`; supported lowercase 64-hex stored fingerprints.
- On eligible `PREVIEW`: `original_issues=[]`, non-null canonical exact saved total, valid full-month saved requested range within allowed case range, nonempty saved periods, contiguous line numbers and exact month coverage with no overlap/gaps.
- Each eligible period has valid evidence, exact positive-denominator canonical pair, required typed source/rule/position identities, compatible FK ownership, supported factor/coefficient, period trace/snapshots, and empty original issues.
- Exact sum of saved period rationals equals saved run total, and every supported saved run/period projection must match the authoritative rebuilt preview, ordering, fingerprint and trace shape. No partial subtotal, no float or formatted decimal comparison.
- Recognized Phase 02 assessment failure codes may yield `UNASSESSABLE` only when accepted builder explicitly classifies them; unknown exceptions escape.
- Corrupt ledger *anywhere in the requested case* rejects preparation/assessment even if the requested/pinned revision itself seems valid. Unrelated case corruption is isolated.

### 4.3 Bounded derived `issue_codes` whitelist (FROZEN DESIGN)

Only these **Slice 2C derived** codes may appear in result arrays. These codes are frozen for the proposed Slice 2C contract, **not** claims that they already exist in Phase 02 executable source.

| Code | Applicable | Condition |
|---|---|---|
| `CASE_NOT_DRAFT` | prepare, assess | Observed case status not `DRAFT` |
| `CASE_FINALIZED` | prepare, assess | Observed `finalized_at` non-NULL |
| `SOURCE_REQUIRES_REVIEW` | prepare, assess | Valid exact saved run has lifecycle `REQUIRES_REVIEW` |
| `SOURCE_SUPERSEDED` | prepare, assess | Valid exact saved run has lifecycle `SUPERSEDED` |
| `SOURCE_NOT_ACTIVE` | prepare, assess | Exact run not current-active under a **valid, supported** lifecycle state; contradictory persisted metadata throws integrity failure instead |
| `SOURCE_CHANGED` | prepare, assess | Accepted builder reports `CHANGED` |
| `SOURCE_UNASSESSABLE` | prepare, assess | Accepted builder recognizes supported non-comparable condition; not a catch-all |
| `NOT_LATEST_REVISION` | assess only | Valid pinned revision is not the validated chain leaf |
| `SEMANTIC_NOOP` | prepare only | Valid eligible candidate and valid nonempty chain have identical canonical tuple to predecessor leaf |

Rules: deterministic order = lexicographically sorted, unique; **no raw Phase 02 issue codes or failure message forwarding**; include only independently evidenced conditions. No `NOT_LATEST_REVISION` on prepare and no `SEMANTIC_NOOP` on assess. Malformed IDs, missing/foreign resources, missing permissions, corrupt run/period/ledger, unknown failures or unsafe metadata do not become these codes. Candidate amount/coverage/tuple are nullable on source ineligibility, never replaced with `0/1` to imply success.

## 5. Strict immutable DTO contract (FROZEN DESIGN)

### 5.1 Strict request DTOs

- `LedgerPostingPreparationRequest`: exactly `pak_case_id: int` and `source_run_id: int`.
- `LedgerDerivedAssessmentRequest`: exactly `pak_case_id: int` and `ledger_revision_id: int`.
- `final readonly`; `::from(array)` accepts exact key set, strict native positive integers only; rejects missing/extra keys, strings such as `"1"`, booleans, floats, zero, negatives and values outside native integer range. Reject before target query.

### 5.2 Preparation result

All results `final readonly`, with explicit constructor fields (not arbitrary model serialization):

| Field(s) | PHP type | Contract |
|---|---|---|
| `pak_case_id`, `observed_case_lock_version` | `int` | Case version **0 is valid** |
| `observed_case_status` | `string` | Accepted case lifecycle value |
| `case_is_finalized` | `bool` | Derived from stored `finalized_at` |
| `source_run_id`, `source_revision_number` | `int` | Exact pinned saved run version |
| `source_status`, `source_comparison` | `string` | Known lifecycle/comparison values |
| `source_is_current_active` | `bool` | Verified current-active state; distinct from freshness |
| `source_assessment_sequence` | `int` | May be 0 |
| `source_assessment_fingerprint` | `string` | Valid lowercase 64-hex; observation evidence only |
| `ledger_leaf_id` | `?int` | `NULL` only after verified empty chain |
| `ledger_leaf_revision_number` | `int` | 0 only after verified empty chain |
| `candidate_amount` | `?LedgerExactValue` | Exact pair or NULL if ineligible |
| `coverage_start`, `coverage_end` | `?string` | ISO date (`YYYY-MM-DD`); same nullability as candidate |
| `candidate_semantic_tuple` | `?array` | Exact named canonical tuple in §5.4; NULL when not complete/eligible |
| `allowed_initial`, `allowed_rebuild` | `bool` | Advisory only |
| `issue_codes` | `array` (`list<string>`) | Sorted, unique, §4.3 whitelist |

### 5.3 Assessment result

| Field(s) | PHP type | Contract |
|---|---|---|
| `pak_case_id`, `ledger_revision_id`, `ledger_revision_number` | `int` | Exact requested target |
| `ledger_leaf_id`, `ledger_leaf_revision_number` | `int` | Verified nonempty chain leaf |
| `observed_case_lock_version` | `int` | Case version 0 valid |
| `observed_case_status` | `string` | Current observed case state |
| `case_is_finalized` | `bool` | Current finalized marker |
| `source_run_id`, `source_revision_number` | `int` | Exact saved source pinned by entry |
| `source_status`, `source_comparison` | `string` | Known values |
| `source_is_current_active` | `bool` | Distinct from freshness |
| `source_assessment_sequence` | `int` | Current observed sequence |
| `source_assessment_fingerprint` | `string` | Current assessment evidence |
| `is_latest_revision`, `source_eligible_now`, `usable_for_current_draft` | `bool` | Independent derivations |
| `issue_codes` | `array` (`list<string>`) | §4.3 whitelist |

All field values must be validated/derived from trusted reads. The `source_assessment_fingerprint` is **not** a replay credential and must not be used as an authorization token. Do not embed ORM models, private source/position/rule snapshots, full manifests, raw assessment JSON, person name/NIP, upload paths, SQL or exception traces.

### 5.4 Exact `candidate_semantic_tuple`

Parent §9 mandates an available candidate semantic tuple when complete. This **trusted domain result** retains exactly these keys in this order:

```text
component_type = 'CONVERSION'                 : string
pak_case_id                                 : int
person_id                                   : int
pak_conversion_run_id                       : int
source_revision_number                      : int
source_rule_set_id                          : int
source_dependency_fingerprint               : string (lowercase SHA-256)
source_snapshot_fingerprint                 : string (lowercase SHA-256)
source_snapshot_schema_version              : int
source_calculation_contract_version         : int
source_rounding_profile                     : string
source_rounding_version                     : int
coverage_start                              : string (YYYY-MM-DD)
coverage_end                                : string (YYYY-MM-DD)
amount_numerator                            : string (canonical integer)
amount_denominator                          : string (canonical positive integer)
```

No actor, reason, timestamp, case version, review sequence/token, ledger IDs or new synthetic hash. The tuple and fingerprints are **internal authorized data**, not a blanket authorization to expose them in HTTP/Filament/public serialization. Any UI/API presenter needs a separately reviewed redacted projection. It cannot assume `json_encode($dto)` is privacy-safe; explicitly test serialization boundaries.

## 6. Advisory flags and semantics (FROZEN DESIGN)

| Flag | Exactly when true |
|---|---|
| `is_latest_revision` | Exact pinned ledger revision is the leaf of a complete validated chain |
| `source_eligible_now` | Valid source is current-active PREVIEW, complete/exact/provenance-valid, and accepted comparison `UNCHANGED`; detailed projection equality is proven |
| `usable_for_current_draft` | `is_latest_revision && source_eligible_now && case DRAFT && finalized_at NULL` |
| `allowed_initial` | Prepare only: case DRAFT/nonfinalized; source eligible; **verified empty** valid ledger chain |
| `allowed_rebuild` | Prepare only: case DRAFT/nonfinalized; source eligible; verified **nonempty** chain; canonical candidate tuple differs from leaf tuple |

`allowed_initial`, `allowed_rebuild` and all observed values are **advisory** from a transient snapshot. They do not authorize initial writer/rebuild without fresh locked revalidation and expected preconditions. A same-amount **different source revision/provenance** is not automatically a no-op. Same canonical tuple is a no-op even if actor/reason/time differ. Neither assessment nor prepare changes case/version, review sequence, audit or source history.

## 7. Error precedence and safe outward boundary (FROZEN DESIGN)

The **design-frozen deterministic order**, designed to follow the Phase 02 assessment outer-transaction precedent and protect target privacy, is:

1. Construct strict request DTO (`::from`), then check outer Laravel `transactionLevel()` **and** raw PDO `inTransaction()` before any target lookup. Transaction guard has priority over authorization/target lookup once request shape is valid. If future focused/regression tests demonstrate conflicting accepted normative precedence, **HOLD implementation** and request an explicit documented amendment; do not silently change accepted Phase 02 semantics.
2. Authorize with `PakLedgerAuthorization::authorizeAssessment(actor)` (complete required conversion permissions), before case/run/ledger-specific reads. Revoked/inactive actor denied.
3. Recheck top-level transaction state after permission DB reads, then enforce supported default-connection snapshot isolation.
4. Begin exactly one owned read transaction and resolve exact case-scoped target. Missing and cross-case target use **identical** safe outward validation/error boundary; no retarget or private existence disclosure.
5. Validate full ledger history for this case. Verified empty allowed only for prepare; corruption in same case fails regardless of requested revision.
6. Validate persisted source by lifecycle-aware integrity rules; use accepted Phase 02 assessment for comparison. Recognized `UNASSESSABLE` and `CHANGED` remain distinct from corruption. For eligible comparable `UNCHANGED` candidate, perform Candidate A detailed rebuild and compare complete persisted projection.
7. Derive bounded issues and immutable DTO without side effects; close owned transaction. Unknown errors sanitized and not turned into business codes.

**Frozen intended outward boundary aligned with accepted readers:** malformed request uses `ValidationException` with the safe key `request` (as existing `ConversionAssessmentRequest::from()` does). Unauthorized/inactive actor returns 403 before target disclosure. Missing case or missing/foreign exact run/revision returns one sanitized **404** per target operation, consistent with existing `LedgerQuery` missing/foreign boundary (`LEDGER_TARGET_NOT_FOUND`); neither existence nor raw target ID appears in message. Use the shared safe message `LEDGER_TARGET_NOT_FOUND` for missing/foreign exact targets; focused tests must assert 404 equality and non-disclosure, without changing existing `LedgerQuery` behavior. Integrity corruption and infrastructure failure use distinct sanitized exceptions, **not** 404 and not issue codes. Check accepted test expectations at implementation acceptance; any normative discrepancy is an implementation HOLD requiring an explicit design amendment, never a Phase 02/Slice 2B behavior change.

Integrity and infrastructure boundary messages must be sanitized; avoid raw DB statements, exception stack, private hashes/snapshots or guessed safe issue codes. Do not catch every `ValidationException`, `ConversionRuleException` or PDO exception and reinterpret it as `UNASSESSABLE`.

## 8. Transaction and failure cleanup (FROZEN DESIGN)

- All target and source reads use the same **default Laravel connection** within one owned top-level read transaction and coherent snapshot. No nested public assessment/preview service, no caller transaction, no `FOR UPDATE`, `LOCK IN SHARE MODE`, advisory/table/global lock, or isolation downgrade.
- SQLite `:memory:` has its own supported test semantics; it is **not proof of MariaDB RR**. On MariaDB/MySQL, enforce `REPEATABLE READ` via `@@session.transaction_isolation` with fallback to `@@session.tx_isolation` **only** on unknown-variable driver error `1193` (as existing Phase 02 service does).
- Authorization and strict input checks happen before the service-owned transaction. Recheck transaction guard after authorization; refuse existing Laravel and raw PDO transactions without commit/rollback of caller.
- Handle owned transaction success, exception, begin failure, and commit failure without claiming certain rollback if commit outcome is uncertain. Single attempt, no automatic retry. Track ownership to avoid touching caller transaction.
- Success and expected failures must perform zero domain writes, zero audit/event/review/first-use mutation, zero business locks. Verify `transactionLevel()==0` and PDO not in transaction after a service-owned completion when possible. Technical failures produce safe error boundary, not empty/misleading history.

## 9. Implementation delivery boundaries — NOT AUTHORIZED

Exact **candidate new-file allowlist** for separate implementation authorization (these files are NOT created by this freeze):

```text
app/Domain/Pak/DTOs/LedgerPostingPreparationRequest.php
app/Domain/Pak/DTOs/LedgerPostingPreparationResult.php
app/Domain/Pak/DTOs/LedgerDerivedAssessmentRequest.php
app/Domain/Pak/DTOs/LedgerDerivedAssessmentResult.php
app/Domain/Pak/Services/LedgerPostingPreparationService.php
app/Domain/Pak/Services/LedgerDerivedAssessmentService.php
app/Domain/Pak/Rules/LedgerSourceIntegrityEvaluator.php
tests/Feature/Pak/LedgerPostingPreparationTest.php
tests/Feature/Pak/LedgerDerivedAssessmentTest.php
```

If an internal helper must be consolidated or moved, propose the exact alternative file allowlist **before** code changes. Do not modify existing Phase 02 classes merely to make Candidate A pass. Do not edit migrations, model schema, permission seeders, routes, UI, writer/coordinator, audit emitters, manifest generation, existing Phase 02 calculation semantics or unrelated tests. Any MariaDB XML suite change is a separate exact-change authorization, not implicitly included in the nine-file candidate list.

Suggested implementation gates **after design freeze and separate explicit authorization**:

- **2C.1 — Preparation:** strict request/result, coherent historical read, safe issue taxonomy, exact source integrity, advisory flags/no-op; focused tests.
- **2C.2 — Derived assessment:** exact pinned ledger revision, historical/latest/source/draft distinctions; focused tests and shared regression.
- Both deliveries require scoped SQLite testing and guarded disposable MariaDB 10.5 testing; no deployment as part of implementation acceptance.

## 10. Acceptance matrix — future executable evidence, not current PASS

| Gate | Required proof |
|---|---|
| Baseline/scope | Exact branch/HEAD, clean tree at start; approved file allowlist; no unreviewed tracked modifications |
| Request/auth | Native positive ints, unknown keys, inactive/revoked individual grants, no leaks for missing/foreign targets |
| History/source | Entire case chain, empty-vs-corrupt, unrelated-case isolation, pinned exact source/revision, recognized statuses |
| Persisted tampering | Invalid PREVIEW total/period/fingerprint/JSON/version, missing/gapped/overlapping periods, incorrect person/rule/source, bad exact period sum, contradictory lifecycle flags |
| Projection equality | Canonical saved run + each persisted period equal authoritative rebuilt preview under one snapshot; deterministic double-build outputs |
| Candidate A cost | Capture reproducible query count and elapsed duration on representative fixtures; prove no per-month/per-period N+1; reviewer explicitly assesses observed overhead before acceptance. No arbitrary numeric budget is asserted before measurement |
| Freshness/diagnostics | `UNCHANGED`, `CHANGED`, recognized `UNASSESSABLE`, review/superseded; unexpected exceptions must not be reclassified |
| Advisory/no-op | Valid empty vs nonempty chain; stale advisory; identical tuple; different source/provenance with same exact amount |
| Transaction safety | Outer Laravel/PDO transaction rejected with caller preserved; isolation mismatch; begin/commit/exceptions cleaned; no writes/locks/events |
| Regression | Phase 02 assessment/saveability/initial/replacement, Slice 2B ledger query, actor/privacy, and related contract tests unchanged |
| Database gates | Focused SQLite :memory: plus **verified disposable** MariaDB 10.5; report exact version, test totals, assertions and skipped critical tests (must be zero). No live/production DB |

## 11. Design freeze decision, evidence boundaries, and next authorization

The owner agreed to the design direction and manual freeze review. These **design-level decisions** are now accepted; the test proofs are future implementation-acceptance gates, not completed results:

- [x] D02 Candidate A conditional double-build with a future measured performance/equality gate.
- [x] D03 strict request → outer transaction → authorization precedence and safe request/404 boundary fixed; any later incompatibility requires an explicit design amendment.
- [x] D04 exact result DTO whitelist; internal semantic tuple and privacy-safe presentation separation.
- [x] D05 advisory booleans, full-case history validity, no-op tuple semantics.
- [x] D06 top-level supported RR snapshot, exception cleanup and no writer locks.
- [x] D07 valid diagnostic vs persisted corruption vs infrastructure failure; exact §4.3 issue whitelist.
- [x] Exact nine-file candidate allowlist and two-step implementation/test matrix agreed for planning, not authorization.
- [x] Parent remains authoritative; D1/OPEN_BUSINESS/OPEN_REGULATORY unaffected.

**Manual owner verdict:** `ACCEPTED_TECHNICAL / DESIGN FROZEN — SLICE 2C`. Evidence is the owner's explicit agreement to the preceding v0.4 freeze recommendation in the conversation on 2 December 2026. This is an **approval of the design contract only**, not a claim that tests passed or that any repository file was modified.

**Not authorized by this freeze:** source implementation, migration/schema/seeder/config changes, database tests or operations, Git staging/commit/push/merge, or deployment. Documentation placement and any local commit have separately reviewable scopes; the next step is a **single-document local placement + diff verification**, without staging or commit. Implementation 2C.1 and later 2C.2 require **new explicit authorization**, exact baseline/scope guards, and runtime acceptance proof.

**Reopen conditions:** material conflict with accepted Phase 02 / Slice 2B behavior; Candidate A measurement or deterministic equality fails; newly discovered integrity/privacy leak; unsupported isolation/transaction cleanup; parent-contract conflict. On any trigger: HOLD implementation, record evidence, propose a bounded additive amendment and obtain manual approval before proceeding. Do not silently amend frozen business semantics or use undocumented fallbacks. D1 remains BLOCKED / DEFERRED.
