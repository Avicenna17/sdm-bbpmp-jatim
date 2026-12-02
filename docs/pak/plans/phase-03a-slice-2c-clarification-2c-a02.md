# SDM–PAK Phase 03A Slice 2C — Clarification 2C-A02: Bounded Reader Reuse in Derived Assessment

**Status:** APPROVED DESIGN CLARIFICATION — owner agreement recorded in chat on 3 December 2026; repository placement, commit, and implementation are separately authorized actions
**Date drafted:** 3 December 2026 (Asia/Jakarta)
**Approval baseline:** `feature/pak-phase-03` at `eee33ba8050573394de35ba6b229399404826452` (owner-provided evidence; verify before any repo action)

## 1. Authoritative context and narrow ambiguity

The parent ledger contract and frozen Slice 2C design remain authoritative and unchanged. Design Amendment 2C-A01, §2 rule 1, restricted `LedgerPreparationDependencies` to one authorized `prepare()` invocation in its Slice 2C.1 implementation scope. Slice 2C.2's frozen Candidate A requires coherent builder and conditional detailed orchestrator reads within the `assess()` service-owned snapshot. The 2C.1 PHP reader comment also says “One prepare-owned snapshot only.”

This clarification records approval of a narrow extension of permitted use for Slice 2C.2; it does **not** retrospectively alter the implemented behavior or acceptance of Slice 2C.1, and does not authorize changes to the accepted reader source.

## 2. Approved clarification decision

For **Slice 2C.2 only**, `LedgerDerivedAssessmentService::assess()` may instantiate a **fresh, request-local** `LedgerPreparationDependencies` once per assessment invocation, after the service has established its **own single top-level transaction** on the default Laravel connection and verified the required database isolation. The **same instance** is passed to the existing `ConversionAssessmentBuilder` and, only when the frozen Candidate A conditions permit, to the conditional detailed `ConversionOrchestrator`. All target, history, saved-source, and rebuild reads that require a coherent snapshot remain on that same default connection and snapshot.

A reader instance must **never** be shared across `prepare()` and `assess()`, across invocations, users, cases, transactions, requests, or application/container singleton state. The reader does **not** own a transaction, independently authorize access, replace `RuleResolver`, or change rule selection.

All rules in Amendment 2C-A01 §2 items 2–7 remain binding for both uses: exact lookup keys and rule-set ownership; bounded batch lookup; Eloquent Collection shape and duplicate witness semantics; failure-order parity; no locks or writes; no global cache; no semantic or fingerprint changes. A breach is an implementation **HOLD**.

The existing PHP comment describing the originally accepted 2C.1 use remains untouched in the proposed four-file source scope. This clarification makes the later 2C.2 permission explicit; any desired PHP comment update is a separate proposed change to an accepted file and requires its own exact-scope approval.

## 3. Candidate Slice 2C.2 source/test allowlist

Only these **four new files** are proposed for a subsequent, separately authorized implementation:

1. `app/Domain/Pak/DTOs/LedgerDerivedAssessmentRequest.php`
2. `app/Domain/Pak/DTOs/LedgerDerivedAssessmentResult.php`
3. `app/Domain/Pak/Services/LedgerDerivedAssessmentService.php`
4. `tests/Feature/Pak/LedgerDerivedAssessmentTest.php`

No existing 2C.1, Phase 02, or Slice 2B file; query, model, migration, permission, audit, route, UI, writer, `AGENTS.md`, test harness, or PHPUnit XML is authorized to change by this clarification. The parent, frozen design, and A01 documents must not be edited as part of this clarification.

## 4. Conditions for implementation readiness

- Preserve frozen request, result DTO, issue-code whitelist, authorization-before-target-lookup, exact revision and pinned source, full ledger chain integrity, three independent advisory booleans, and sanitized failure precedence.
- Reject caller Laravel/raw PDO transactions without modifying them; make no nested call to a public service owning another transaction. Own and clean up exactly one assessment transaction without optimistic claims after uncertain commit outcome.
- Validate source projection and comparison through the accepted evaluator/builder and conditional Candidate A; do not convert integrity or unknown technical errors into advisory results.
- Prove no domain DML, business locks, audit/event/review/first-use changes, cross-request cache, or source retargeting.
- Verify SQLite `:memory:` focused tests and relevant regression tests under strict safe guards.
- Plan a separately authorized disposable MariaDB 10.5 application acceptance with actual version/guard compatibility checked beforehand. The reported repository guard expects 10.5.10, whereas earlier external Slice 2C.1 evidence used 10.5.29; do not silently weaken an existing guard, edit XML, reuse the destroyed container ID, or treat those as the same acceptance setup.
- Measure rule-query and total-query counts and time for 1/6/12/24-month fixtures, including both validated history reads. Performance/parity concerns are assessed from evidence, not assumed.

If any required accepted source modification, shared helper extraction, test-harness change, or contract deviation emerges, **HOLD** and propose the exact additional allowlist for separate owner review.

## 5. Authorization boundaries

This text approves only the narrow reader-reuse design decision. Approval of this clarification, placement of a one-file Markdown document in the repository, local documentation commit, creation of four source/test files, database or PHPUnit execution, new MariaDB container creation, Git push/merge, and deployment are **separate actions**. No one action is implicitly approved by another.

**Recorded design decision (3 December 2026):** `APPROVED — 2C-A02 bounded reader reuse in assess() only, with all 2C-A01 safeguards retained`. This does not approve repository edits, source implementation, database tests, or deployment.
