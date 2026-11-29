# Phase 03A — Credit Ledger Foundation: Technical Contract

## 1. Status, authority, dan batas otorisasi

**Tanggal:** 29 November 2026 (Asia/Jakarta).

**Document status: REVIEWED / ACCEPTED — TECHNICAL CONTRACT FROZEN.**

Project owner telah memberikan manual approval atas 03A-TD-01 sampai 03A-TD-10. Final manual review memberikan PASS WITH ONE MINOR CONTRACT REVISION: composite uniqueness entry pada section 10. Revisi tersebut telah dicatat; technical contract kini REVIEWED / ACCEPTED dan FROZEN, termasuk request/precondition shapes, semantic no-op tuple, permission names/grants, audit serta single-attempt/transaction/locking contract. Seluruh open business/regulatory dependencies tetap berlaku. Acceptance ini bukan implementation authorization.

| Area | Status |
|---|---|
| Phase 03 Decision Gate | CLOSED / ACCEPTED |
| Phase 03A technical decisions 03A-TD-01–10 | APPROVED / ACCEPTED_TECHNICAL |
| Penyusunan technical contract ini | AUTHORIZED |
| Review/freeze technical contract ini | COMPLETE |
| Phase 03A implementation | NOT YET AUTHORIZED |
| Phase 03 overall implementation | NOT YET AUTHORIZED |
| Target production activation | OPEN_REGULATORY |
| Production activation/changes | NOT AUTHORIZED |
| Next gate | SEPARATE PHASE 03A IMPLEMENTATION AUTHORIZATION |

Tidak ada migration, model, enum, DTO, service, policy, seeder, UI, test implementation, config, database change atau deployment yang diotorisasi oleh dokumen ini. Nama class/table/interface adalah kontrak rancangan, bukan artefak executable yang telah tersedia. Review/freeze dokumen ini COMPLETE; implementasi tetap memerlukan authorization terpisah.

## 2. Repository baseline dan evidence

| Item | Baseline |
|---|---|
| Branch | `feature/pak-phase-03` |
| HEAD | `3ed7b88979fcfdd82e9cedb2ac24af538d5ad6b5` |
| Commit | `docs: record Phase 03 architecture decisions` |
| Working tree sebelum tugas dokumentasi | Clean |
| Accepted decision record | [phase-03-decisions.md](../phase-03-decisions.md) |
| Compatibility target | MariaDB 10.5 production; verifikasi mendatang harus melaporkan exact server version |

Evidence utama:

- [PRD PAK](../prd-pak.md), [business rules](../business-rules.md), [database design](../database-pak.md), [workflow](../workflow-pak.md), [test specifications](../test-cases.md), [decisions](../decisions.md).
- [Phase 02 umbrella](phase-02-skp-conversion.md), [02B rule/calculator](phase-02b-rule-calculator.md), [02C contract](phase-02c-resolution-conversion-runs.md), [02D presentation](phase-02d-ui-evidence-audit-presentation.md), [D2 private evidence](phase-02d2-private-evidence-design.md), [02E gates](phase-02e-regression-mysql-uat.md).
- [PakConversionRun](../../../app/Models/PakConversionRun.php), [PakConversionPeriod](../../../app/Models/PakConversionPeriod.php), [run migration](../../../database/migrations/2026_10_26_000100_create_pak_conversion_runs.php), [period migration](../../../database/migrations/2026_10_26_000200_create_pak_conversion_periods.php).
- [ConversionService](../../../app/Domain/Pak/Services/ConversionService.php), [ConversionSaveDependencies](../../../app/Domain/Pak/Services/ConversionSaveDependencies.php), [ConversionReviewDependencies](../../../app/Domain/Pak/Services/ConversionReviewDependencies.php), [ConversionAssessmentService](../../../app/Domain/Pak/Services/ConversionAssessmentService.php), [ConversionAssessmentBuilder](../../../app/Domain/Pak/Services/ConversionAssessmentBuilder.php).
- [ConversionPersistenceValues](../../../app/Domain/Pak/Rules/ConversionPersistenceValues.php), [ConversionSaveability](../../../app/Domain/Pak/Rules/ConversionSaveability.php), [SharedMasterLocks](../../../app/Domain/Pak/Services/SharedMasterLocks.php), [PersonLocks](../../../app/Support/Database/PersonLocks.php), [PakAuditService](../../../app/Domain/Pak/Services/PakAuditService.php), [PakPermissionSeeder](../../../database/seeders/PakPermissionSeeder.php).

Database design lama belum merupakan ledger schema executable. Migrations tetap schema source of truth. Test specifications dan test plans di dokumen ini bukan klaim executable tests tersedia/lulus.

## 3. Accepted technical decisions

| ID | Status | Contract anchor |
|---|---|---|
| 03A-TD-01 | ACCEPTED_TECHNICAL | Satu exact saved run total = satu contribution; periods hanya trace |
| 03A-TD-02 | ACCEPTED_TECHNICAL | Dedicated immutable ledger revision container milik PakCase |
| 03A-TD-03 | ACCEPTED_TECHNICAL | Runtime CONVERSION saja; Integrasi/BASIC extension-only |
| 03A-TD-04 | ACCEPTED_TECHNICAL | Typed authoritative source FK + immutable exact numerator/denominator |
| 03A-TD-05 | ACCEPTED_TECHNICAL | Initial creation dan explicit draft rebuild; predecessor immutable |
| 03A-TD-06 | ACCEPTED_TECHNICAL | Current/stale derived dari authoritative assessment, bukan permanent fresh flag |
| 03A-TD-07 | ACCEPTED_TECHNICAL | Scoped DB uniqueness; semantic no-op rebuild rejected; no unsupported global uniqueness |
| 03A-TD-08 | ACCEPTED_TECHNICAL | Ledger revision/preconditions sendiri; case version hanya precondition; tidak dinaikkan oleh ledger |
| 03A-TD-09 | ACCEPTED_TECHNICAL | Explicit server-side view/calculate authorization; names/grants frozen pada section 16 |
| 03A-TD-10 | ACCEPTED_TECHNICAL | Dedicated coordinator, existing lock order, single authoritative mutation attempt |

Source authority tetap P03-OD-02: hanya active complete/exact/fresh PREVIEW. BR-AKUM-003/004, BR-KONV-003/004, BR-AUDIT-002/003 dan P03-OD-01/11/12/13/14 mendasari integrity/retention boundaries. Technical choices tidak mengesahkan rule bisnis baru.

## 4. Scope dan non-goals 03A

### In scope setelah implementation authorization terpisah

- Immutable ledger revision container dan conversion contribution.
- Read exact revision/history; source eligibility/freshness assessment read-only.
- Initial ledger creation dan explicit successor rebuild pada DRAFT/non-finalized case.
- Exact values, source references, version chain, scoped constraints, authorization, audit dan concurrency verification.
- Extension contract tertulis untuk Integrasi/BASIC, tanpa runtime posting keduanya.

### Out of scope

- Opening selection, cutoff, old/new classification, historical containment/reuse business policy.
- Integrasi/BASIC source persistence/writer/verification runtime, placeholder source, manual amount bypass atau arbitrary polymorphic source fallback.
- Akumulasi authoritative, target resolution/reference date/values, final determination atau finalization.
- Final PAK correction workflow; negative reversals/manual adjustments; administrative balance cycle.
- Administrative KP/KJ, Ukom, SK/TMT, perubahan pangkat/jenjang; Phase 04 unchanged.
- UI/routes/endpoints, employee portal, document generator, export, deployment dan production changes pada scope 03A contract ini.

Ledger posting berarti menerima contribution snapshot ke revision, bukan persetujuan PAK atau penciptaan saldo aktif person.

## 5. Preserved Phase 02 contracts

1. Satu active conversion run per case; banyak immutable periods per run.
2. PREVIEW, REQUIRES_REVIEW dan SUPERSEDED tidak ditambah status FINAL oleh ledger.
3. REQUIRES_REVIEW tidak dikonsumsi numerik; UNCHANGED tidak membersihkannya atau menjadi approval.
4. Conversion initial-save/replacement/review behavior, revision chain dan retry/idempotency tidak diubah.
5. Review sequence dapat berubah tanpa case version increment. Case version saja bukan freshness proof.
6. Explicit case rule set dan first_used_at tetap; ledger tidak menulis/memperbaiki marker.
7. Public preview/assessment memiliki owned top-level transaction; tidak dipanggil di dalam transaksi ledger.
8. Original requested range, exact results, original issues, manifests, traces dan periods tidak dimutasi ledger.
9. Phase 02 fingerprints bukan source identity atau replay keys. Ledger tidak mengganti canonical source identity dengan hash.
10. OD-03 full-month/partial diagnostic dan OD-04 historical selection tetap; tidak ada period extension atau implicit normalization.

## 6. Contribution granularity dan coverage

Runtime setiap ledger revision berisi **tepat satu CONVERSION entry** dari satu exact PakConversionRun. Tidak ada zero-entry successful revision. Container belum berarti kumpulan seluruh komponen PAK sudah lengkap; penambahan jenis komponen masa depan memerlukan kontrak/migration baru yang additive dan approved.

Amount = exact saved run total. Period rows tetap direferensikan melalui run sebagai calculation trace; tidak disalin menjadi independent numeric entries. Tidak ada period picking/subset amount/prorata ledger.

Coverage yang diverifikasi 03A adalah complete coverage untuk **saved requested range** run, contained dalam current explicit case range, sesuai Phase 02. Requested range dibaca dari run; client tidak mengirim range baru. Subset bulan penuh yang sah dapat diposting sebagai contribution draft; ini tidak menyatakan seluruh case range telah lengkap untuk final PAK. Historical coverage applicability/full-case finalization proof tetap P03-OD-03 OPEN_BUSINESS.

Partial-day diagnostic, missing line, overlap, incomplete total, atau period/raw-total inconsistency tidak diterima. Effective date, requested coverage, source document date dan posting timestamp tidak disamakan. Untuk CONVERSION tidak dibuat effective_date rekaan dari period_end.

## 7. Ownership dan version model

Nama container usulan: `PakLedgerRevision` / `pak_ledger_revisions`. Entry: `PakCreditEntry` / `pak_credit_entries`.

| Identity/version | Semantik |
|---|---|
| PakCase.id | Pemilik ledger |
| PakCase.person_id | Canonical person; bukan DUK snapshot identity |
| PakCase.lock_version | Request/concurrency precondition, bukan ledger revision |
| PakConversionRun.id + revision_number | Exact source revision |
| PakLedgerRevision.id + revision_number | Versi immutable contribution set per case |
| Future accumulation version | Versi hasil akumulasi; kelak menunjuk exact ledger revision |

Revision pertama = 1, predecessor NULL, revision_reason NULL. Successor = predecessor revision + 1; predecessor latest exact revision dalam case yang sama, tanpa successor existing. Tidak ada branching/gap repair atau memilih MAX sebagai winner ketika chain corrupt.

Latest ledger revision hanya berarti leaf terbaru dari chain valid, **bukan** fresh/eligible. Tidak ada persisted active/fresh status pada parent atau entry. Future accumulation wajib pin exact ledger revision; tidak menjumlah semua revisions atau otomatis retarget ke latest.

Tidak ada FK forward ke accumulation yang belum tersedia. Internal DB IDs mengidentifikasi record aplikasi, bukan synthetic identifier pengganti identity sumber SKP.

## 8. Authoritative source contract

### CONVERSION runtime

- Typed non-null FK ke `pak_conversion_runs.id`.
- Run.pak_case_id dan run.person_id harus sama dengan ledger case/person.
- Source revision_number, pak_rule_set_id, dependency_fingerprint, snapshot_fingerprint dan version metadata disnapshot sebagai provenance; FK tetap authority identity.
- Pada write: status PREVIEW, active_case_id sama dengan case, supersession metadata kosong, exact total lengkap, original issues kosong, periods lengkap/konsisten, authoritative freshness UNCHANGED.
- Nilai entry dan coverage diturunkan server-side dari run dan diverifikasi terhadap authoritative rebuild; client tidak menentukan operands.
- Unknown/corrupt/inconsistent source state ditolak, bukan zero/repair/review-saveable ledger.

### Integrasi/BASIC extension-only

Future source contract memerlukan exact immutable source record/revision, canonical person, exact amount, effective/source metadata yang sah dan verification provenance. Selection/cutoff/containment/minimum evidence tetap OPEN_BUSINESS.

03A tidak membuat source tables, phantom rows, generic source_type/source_id, manual amount input, placeholder IDs atau fallback untuk keduanya. Request component type selain CONVERSION ditolak; physical entry schema hanya mempunyai conversion FK. Extension masa depan harus membawa typed source relations dan tests sendiri, bukan memakai metadata untuk menyelundupkan source baru.

Generic PakCaseEvidence tetap supporting evidence. Referensi attachment atau checksum tidak membuktikan nilai atau stable source identity.

## 9. Exact-value dan semantic no-op contract

Entry menyimpan immutable numerator/denominator sebagai TEXT integer strings, simplified canonical rational. Runtime CONVERSION mengikuti accepted source domain: numerator nonnegative, denominator positive, zero canonical 0/1. NULL pair, leading-zero/noncanonical values, exponent notation, binary float, denominator zero/negative, atau unreduced pair ditolak. Tidak memperluas domain ini menjadi kebijakan negative correction masa depan.

Accepted value harus persis sama dengan saved run total; persisted period exact sum dan authoritative rebuilt total/line evidence harus konsisten. Gunakan Brick Math/existing exact semantics. Jangan memakai SQL SUM atas string, machine display atau formatted decimal. Tidak menambah rounded amount column sebagai authority. Rounding profile/version sumber dipertahankan; display tetap presentation-only.

### Semantic comparison untuk rebuild

Frozen canonical contribution tuple:

```text
component_type
pak_case_id, person_id
pak_conversion_run_id, source_revision_number, source_rule_set_id
source_dependency_fingerprint, source_snapshot_fingerprint
source_snapshot_schema_version, source_calculation_contract_version
source_rounding_profile, source_rounding_version
coverage_start, coverage_end
amount_numerator, amount_denominator
```

Rebuild ditolak sebagai semantic no-op bila tuple candidate identik dengan entry predecessor. Actor/time, reason, ledger IDs/revision number, case lock version, review sequence, source assessment token dan read timestamp tidak termasuk tuple. Reason-only atau metadata-only rebuild tidak membuat successor.

Source successor berbeda merupakan provenance change meskipun amount sama; setelah seluruh gate lolos, perubahan itu bukan no-op. Comparison tidak mengesahkan business trigger replacement source; ledger hanya menerima source revision yang sudah ada dan eligible.

Tidak perlu persisted semantic hash sebagai identity/unique key. Canonical tuple comparison cukup untuk initial contract; jika hash digunakan internal, bukan source identifier atau replay key.

## 10. Exact schema contract

Schema contract berikut ACCEPTED dengan minor revision composite uniqueness pada pak_credit_entries; bukan migration yang dijalankan. Semua FK delete RESTRICT; tidak cascade-delete history. Timestamp ditulis server. Tidak memakai soft-delete untuk ledger history.

### `pak_ledger_revisions`

| Column | Type/nullability | Contract |
|---|---|---|
| id | BIGINT PK | Internal identity |
| pak_case_id | BIGINT NOT NULL FK | Case owner |
| person_id | BIGINT NOT NULL FK people | Must equal case.person_id |
| revision_number | UNSIGNED INTEGER NOT NULL | Positive per-case ledger revision |
| predecessor_revision_id | BIGINT NULL self FK | Same-case direct predecessor; NULL initial only |
| revision_reason | TEXT NULL | Nonblank trimmed successor reason; NULL initial |
| captured_case_lock_version | UNSIGNED INTEGER NOT NULL | Observed version, no case increment |
| snapshot_schema_version | SMALLINT UNSIGNED NOT NULL | Ledger schema v1 |
| ledger_contract_version | SMALLINT UNSIGNED NOT NULL | Ledger contract v1 |
| created_by | BIGINT NOT NULL FK users | Actor |
| created_at | TIMESTAMP NOT NULL | Server time |

Unique `(pak_case_id, revision_number)` dan unique nullable `predecessor_revision_id`. Explicit indexes pada person dan actor FK serta case-history access. Tidak ada updated_at, status, active_case_id, finalized_at, total/opening/new fields atau mutable freshness marker.

### `pak_credit_entries`

| Column | Type/nullability | Contract |
|---|---|---|
| id | BIGINT PK | Entry identity |
| pak_ledger_revision_id | BIGINT NOT NULL FK | Immutable membership |
| component_type | VARCHAR(30) NOT NULL | CONVERSION only in v1 |
| pak_conversion_run_id | BIGINT NOT NULL FK | Typed exact source |
| source_revision_number | UNSIGNED INTEGER NOT NULL | Copied source version |
| source_rule_set_id | BIGINT NOT NULL FK pak_rule_sets | Copied source rule identity |
| source_dependency_fingerprint | CHAR(64) NOT NULL | Copied immutable source fingerprint |
| source_snapshot_fingerprint | CHAR(64) NOT NULL | Copied immutable source fingerprint |
| source_snapshot_schema_version | SMALLINT UNSIGNED NOT NULL | Copied source metadata |
| source_calculation_contract_version | SMALLINT UNSIGNED NOT NULL | Copied source metadata |
| source_rounding_profile | VARCHAR(50) NOT NULL | Copied source metadata |
| source_rounding_version | SMALLINT UNSIGNED NOT NULL | Copied source metadata |
| amount_numerator | TEXT NOT NULL | Canonical exact accepted value |
| amount_denominator | TEXT NOT NULL | Canonical exact accepted value |
| coverage_start, coverage_end | DATE NOT NULL | Exact saved requested range |
| source_assessment_sequence | BIGINT UNSIGNED NOT NULL | Observed review-local sequence within existing PHP integer contract, not source revision |
| source_assessment_fingerprint | CHAR(64) NOT NULL | Server assessment at acceptance, not perpetual freshness |

Creation provenance diwarisi dari parent; tidak perlu duplicate actor/time/person/case columns pada entry. **UNIQUE (pak_ledger_revision_id, component_type)** mencegah duplicate CONVERSION component dalam revision tanpa membatasi parent secara permanen menjadi satu entry untuk seluruh future component types. Source FK di-index tetapi **tidak global unique**. Runtime Phase 03A tetap menolak component_type selain CONVERSION; successful revision tetap tepat satu CONVERSION entry. Integrasi/BASIC tetap extension-only / NOT YET AUTHORIZED. Future multi-component support memerlukan kontrak dan typed source constraints tersendiri; tidak ada generic source fallback atau polymorphic source bypass.

### Enforcement boundary

DB menjamin PK/FK existence/retention, not-null dan scoped uniqueness. Service/model validation menjamin same-case/person ownership, contiguous chain, correct initial/successor reason, type CONVERSION, exact/source equality, non-null supported versions, coverage dan lifecycle eligibility. Transaksi service menjamin tepat satu CONVERSION child pada successful creation; composite unique menjamin maksimal satu entry per component_type dalam revision, bukan maksimal satu child untuk seluruh component types.

Generic model update/delete ditolak seperti immutable Phase 02 snapshots; bukan klaim perlindungan terhadap unrestricted raw SQL. Raw-constraint tests hanya mengklaim DB guarantees yang nyata. Tidak ada trigger/global/advisory lock baru, FK ke hypothetical source, atau perubahan existing source tables untuk implementasi schema ini.

## 11. Read, preparation dan assessment interfaces

Nama berikut proposed conceptual interfaces; tidak ada DTO/service dibuat oleh tugas ini.

### Ledger query

- `revisions(actor, case_id)`: list metadata chain setelah case authorization.
- `find(actor, case_id, ledger_revision_id)`: exact revision + entry; mismatch/missing menghasilkan safe boundary error, tidak retarget.
- Historical read diperbolehkan pada case non-DRAFT sesuai read permission; tidak menulis status/event atau menyatakan eligible.

### Posting preparation

`prepare(actor, {pak_case_id, source_run_id})` membaca satu coherent snapshot, exact source dan current ledger chain, lalu menghasilkan:

- case ID/current lock version;
- exact source ID/revision/status, source assessment sequence/fingerprint dan comparison;
- current ledger leaf ID/revision atau NULL/0 bila benar-benar belum ada history;
- nullable candidate exact value/coverage bila source gate gagal, dengan bounded issue codes;
- candidate semantic tuple bila lengkap;
- allowed initial/rebuild indication sebagai informasi snapshot, bukan authorization token abadi.

Preparation bukan auto-select latest source dan tidak menulis first_used_at, review, ledger, case version atau audit. Caller wajib reprepare jika precondition stale. Unknown/infrastructure failure escape sebagai sanitized failure, bukan fabricated business diagnostic.

### Ledger assessment

`assess(actor, {pak_case_id, ledger_revision_id})` menilai exact pinned source, tanpa retarget. Output memisahkan:

- `is_latest_revision`: dari valid ledger chain;
- source comparison UNCHANGED/CHANGED/UNASSESSABLE dan source active/status;
- `source_eligible_now`: derived active PREVIEW + complete/exact + freshness;
- `usable_for_current_draft`: latest revision AND source eligible AND case DRAFT/non-finalized;
- safe issue codes dan observed source/case/ledger versions.

Current eligibility tidak merepresentasikan administrative eligibility atau full-case finalization readiness. Historical non-latest entry dapat tetap bernilai valid secara historis walaupun tidak usable current. Technical/infrastructure errors bukan otomatis UNASSESSABLE; gunakan existing accepted distinction.

Semua preparation/assessment memakai owned top-level read transaction dan supported REPEATABLE READ semantics seperti Phase 02. Caller outer Laravel/PDO transaction ditolak tanpa rollback milik caller. Plain historical query tidak perlu writer locks.

## 12. Exact write request contracts

Frozen key set strict: unknown/missing fields ditolak; native integers (bukan numeric strings/bools), IDs positif, versions/sequences >= 0, hashes string 64 lowercase hex. Tidak menerima amount, type override, actor/time, status, selected dependencies, source snapshots, dates atau JSON authority dari client.

### Initial creation

Exact request fields:

```text
pak_case_id
source_run_id
expected_case_lock_version
expected_source_assessment_sequence
expected_source_assessment_fingerprint
expected_ledger_revision_id       # must be NULL
expected_ledger_revision_number   # must be integer 0
```

ANY existing ledger revision history menolak initial create; tidak return existing success, allocate next revision atau repair chain. Initial success selalu revision 1 dan satu entry.

### Explicit draft rebuild

Exact request fields:

```text
pak_case_id
source_run_id
expected_case_lock_version
expected_source_assessment_sequence
expected_source_assessment_fingerprint
expected_predecessor_revision_id
expected_predecessor_revision_number
revision_reason
```

Predecessor ID/revision positif, exact latest same-case leaf; revision_reason native string trimmed nonblank, disimpan sebagai alasan dan tidak mengotorisasi bypass. Tidak memasukkan data pribadi/dokumen ke reason. Overflow revision/sequence ditolak, tidak wrap/reset.

Case precondition dan source assessment dibandingkan terhadap authoritative locked rebuild. Existing source assessment fingerprint sudah mengikat exact identity/status/case version/sequence/current fingerprints; explicit case/sequence fields tetap diperiksa untuk konflik yang jelas. Persisted source fingerprints/operands selalu server-generated/copied from verified source, bukan expected client values.

Tidak ada expected desired status, automatic predecessor selection, range rewrite, replay key, optional preconditions atau retarget source. Duplicate/stale response tidak dianggap sukses.

## 13. Eligibility dan operation algorithm

Shared semantics harus memakai accepted conversion orchestration/assessment logic tanpa menduplikasi SKP/history/rule business algorithms.

### Successful write requirements

1. Authorized active actor dan owned root transaction.
2. Exact case DRAFT, finalized_at NULL, expected case version match.
3. Case person/rule identity valid; first_used_at existing consistent, tidak direpair.
4. Exact source same-case/person, active PREVIEW, no supersession metadata, complete source/coverage, supported immutable metadata.
5. Locked authoritative assessment completed UNCHANGED; expected sequence/fingerprint match. CHANGED/UNASSESSABLE menolak posting, tanpa auto-review/replace.
6. Persisted run total, period set, operands/issues/coverage dan relevant immutable evidence cocok dengan authoritative rebuilt output. Bandingkan accepted Phase 02 projections; malformed/corrupt values tidak dipersist ke ledger. No rounded-line summation.
7. Ledger chain valid; initial requires no history, rebuild requires exact latest leaf dan no existing direct successor.
8. Candidate tuple berbeda dari predecessor untuk rebuild; semantic no-op ditolak.
9. Insert parent + exactly one entry + exactly one bounded audit event; commit atomik.

Ledger tidak memanggil public ConversionService.preview/ConversionAssessmentService.assess di dalam write transaction. Gunakan dedicated transaction-neutral participant yang menyediakan coherent locked reader untuk existing builders. Tidak memakai fake ConversionReviewRequest/ConversionReplaceRequest atau initial-save coordinator dengan guard yang salah.

Tidak ada mutation terhadap PakCase.lock_version/updated_at, conversion run lifecycle/review/periods, SKP, history, masters atau first_used_at. Integrity error tidak diperbaiki otomatis. Ledger revision adalah satu-satunya version yang bertambah pada successful rebuild.

## 14. Lock ordering dan transaction ownership

### Write hierarchy

```text
authorize + strict request validation
-> scalar dependency discovery outside owned root transaction
-> Case FOR UPDATE
-> Person FOR UPDATE
-> explicit RuleSet + children shared locks
-> shared masters in existing order
-> exact ConversionRun lock
-> PerformanceEvaluation rows ordered by PK
-> EmployeePositionHistory rows ordered by PK
-> ledger revisions ordered by PK, then entries ordered by PK
-> authoritative checks / inserts / audit / commit
```

Shared master order tetap FunctionalPositionLevel -> FunctionalPosition -> FunctionalLevel -> FunctionalCategory, IDs ascending. Source run memakai FOR UPDATE untuk konsistensi lifecycle boundary; existing Case lock juga menserialisasi compliant review/replacement writers. Periods immutable; read set dan consistency validation tidak memperoleh earlier dependency locks secara terlambat.

Case lock menserialisasi alokasi ledger revision dan missing-first-row race, bukan mengandalkan gap lock dari nullable predecessor. Person lock mengoordinasi SKP/history writers serta annual insertion. Scalar discovery hanya IDs; current values direload. Mapping-plan drift ditolak tanpa late mapping lock.

Ledger tidak memperoleh ReportingPeriod lock karena memakai persisted case context; case refresh DUK mengikuti existing Case -> ReportingPeriod -> Person order. Jangan mengambil ReportingPeriod setelah Person. Tidak ada multi-case writes; future cross-case operation memerlukan protocol terpisah.

Semua initial/rebuild/assessment/write paths harus menolak outer transaction sesuai ownership contract. Default connection digunakan konsisten. Tidak ada global/table/advisory lock atau isolation downgrade. Future Integrasi/BASIC source writers harus mempunyai approved Person/source coordination sebelum runtime activation; 03A tidak mengarang lock protocol untuk source yang belum ada.

## 15. Single-attempt, rollback dan failure semantics

Setiap initial/rebuild business mutation adalah **satu authoritative attempt**. Tidak ada automatic deadlock retry, uniqueness retry, replay, idempotent-success, return-existing success atau retry wrapper yang memakai kebijakan SKP/ConversionService.

- Stale precondition, duplicate, semantic no-op, integrity atau authorization failure: zero committed ledger/entry/audit writes.
- SQL/deadlock/lock-timeout/audit failure: rollback owned transaction dan fail; jangan mengemas infrastructure error sebagai source business issue.
- Cleanup mengembalikan Laravel transaction bookkeeping dan PDO ke state yang benar. Jangan rollback transaksi milik caller.
- Commit exception dengan outcome tidak pasti: laporkan failure/uncertainty secara aman, jangan blind retry atau mengklaim rollback pasti. Read-only reconciliation dapat memeriksa state committed, tetapi tidak mengubah duplicate menjadi success replay.
- Retry setelah proven rollback membutuhkan kontrak teknis dan approval terpisah; tidak tersedia pada initial 03A contract.

Error taxonomy usulan, final spelling dibekukan bersama dokumen ini: invalid request; invalid exact target; case precondition conflict; ledger precondition conflict; source precondition conflict; source not eligible; source integrity failure; ledger integrity failure; duplicate initial/successor; semantic no-op; sanitized technical failure/uncertain outcome. Response tidak menyertakan foreign person evidence, SQL, credentials, file path atau exception trace.

## 16. Authorization dan permission grant contract

**Frozen permission names:** `pak.ledger.view`, `pak.ledger.calculate`.

| Operation | Required bundle |
|---|---|
| Historical ledger list/find | Active actor + pak.access + pak.case.view + pak.ledger.view + pak.conversion.view |
| Prepare/assess authoritative conversion eligibility | Read bundle + complete existing ConversionService::PERMISSIONS |
| Initial/rebuild | Prepare/assess bundle + pak.ledger.calculate |

Existing complete bundle saat baseline: pak.conversion.calculate, pak.conversion.view, pak.case.view, pak.case.update, pak.skp.view, pak.employee.view, pak.rule-set.view. Read-only assessment memerlukan bundle ini karena mengikuti existing conversion source-assessment boundary, bukan karena ledger.calculate otomatis diberikan. No permission bypass via internal builder.

Frozen baseline grant matrix:

| Role/principal | Explicit baseline grants |
|---|---|
| Admin PAK | pak.ledger.view + pak.ledger.calculate melalui explicit Phase 03A seed grant |
| Super Admin | Dua permission baru, mengikuti existing explicit pak.* grant behavior |
| Admin SDM / Internal Viewer / Pegawai | Tidak ada automatic ledger grants |
| Custom roles/users | Hanya effective explicit grants; tidak diinfer dari nama role |

Registrasi/grants additive, tidak sync/delete custom permissions atau mengubah existing Phase 02 permission bundle. Bila grant seeder dirun ulang, dua explicit baseline role grants di atas dipulihkan sebagaimana pola Phase 02 dan accepted grant contract. Grant tersebut merupakan explicit baseline assignments yang disetujui owner, bukan automatic authorization berdasarkan nama role; runtime tetap memakai effective permissions. Tidak menjalankan seeder production. Perubahan grant policy memerlukan keputusan terpisah.

Service dan query menegakkan ownership/action permission; policy sebagai boundary tambahan untuk future caller, bukan navigation-only. Aktor sama boleh view/calculate; tidak mewajibkan two-person maker-checker. Tidak mendaftarkan finalize/correction permission sebagai action aktif 03A. Future manage historical sources/finalize/correction tetap capability terpisah sesuai P03-OD-14.

## 17. Audit contract

Reuse pak_events/PakAuditService. Subject baru `PakLedgerRevision` ditambahkan secara bounded ke allowlist saat implementation kelak; tidak mengganti audit architecture. Event names dan bounded aggregate audit contract berikut ACCEPTED / FROZEN.

| Operation | Event |
|---|---|
| Initial success | PAK_LEDGER_REVISION_CREATED |
| Explicit rebuild success | PAK_LEDGER_REVISION_REBUILT |

Tepat satu event per successful operation, subject successor/current created ledger revision, pak_case_id explicit. Tidak ada per-entry duplicate event atau CONVERSION_RUN_SAVED/REPLACED event dari ledger.

Frozen exact bounded payload:

- Initial: `after` berisi case_id, ledger_revision_id, revision_number, source_run_id, source_revision_number, component_type=CONVERSION, entry_count=1.
- Rebuild: `before` berisi predecessor ledger_revision_id/revision_number/source_run_id; `after` sama seperti initial; `reason` alasan rebuild; `supersedes_id` predecessor ledger revision ID (revision-chain relation, bukan mutation predecessor).
- Actor/time disimpan di existing audit columns. Tidak ada full operands/manifests/snapshots/employee data, NIP, uploaded content, filename/checksum/private path, SQL atau traces.

Audit insertion failure rollback parent/entry. Read/list/prepare/assess tidak menulis event. Existing safe presentation harus tidak membocorkan payload baru; rendering fallback regression wajib, tanpa membangun ledger UI pada 03A.

## 18. Derived state dan race outcomes

Persisted historical assessment token hanya bukti state saat entry diterima. Current assessment selalu direbuild; tidak memberi ledger permanent fresh flag.

| Race/order | Required outcome |
|---|---|
| Dua initial posting, case sama | Satu success, lainnya explicit existing-ledger/stale rejection; satu revision/entry/event |
| Dua rebuild dari predecessor sama | Satu successor; loser stale/duplicate, tidak branching |
| Replacement dulu | Old run bukan active PREVIEW; posting target lama ditolak tanpa retarget |
| Ledger posting dulu, replacement kemudian | Ledger historis tetap; source eligibility current berubah; tidak auto-rebuild |
| Review PREVIEW->REQUIRES_REVIEW dulu | Posting ditolak, walaupun case lock_version tidak berubah |
| Ledger posting dulu, review kemudian | Historical ledger immutable; current assessment tidak eligible |
| SKP correction/annual arrival/history change dulu | Rebuild source assessment mendeteksi perubahan; posting ditolak bila tidak fresh |
| Posting dulu, dependency change kemudian | Accepted snapshot tetap; later read/use wajib derived assessment |
| Case refresh dulu | Expected case version/context conflict; zero ledger writes |
| Ledger posting dulu, case refresh kemudian | Refresh existing semantics tetap; ledger tidak increment case version untuk memblokir refresh |
| Shared-master/mapping change | Locked assessment consistent atau explicit conflict; tidak late-lock/partial ledger |

Latest ledger revision tidak selalu usable. Source eligibility UNCHANGED pada historical non-latest revision tidak menjadikannya leaf current. Finalized case read tidak membuka write; perubahan case status/finalized_at dapat memengaruhi conversion assessment karena case context masuk fingerprint, bukan alasan mengubah historical amount.

## 19. MariaDB 10.5 dan migration safety gate

Future migrations additive; tidak mengedit historical migrations/source tables untuk memasang ledger. Preserve rollback pada disposable environment; jangan drop historical production data sebagai deployment recovery. Tidak ada backfill otomatis existing conversion runs menjadi ledger.

- Typed BIGINT FKs, RESTRICT deletion, short explicit index/constraint names; foreign columns ter-index.
- Unique nullable predecessor mengizinkan multiple NULL untuk initial revisions lintas case; `(case, revision_number)` dan Case serialization mencegah duplicate initial pada case yang sama.
- Tidak memakai partial indexes, JSON-expression uniqueness, TEXT operands sebagai index atau hash sebagai global source identity.
- No DECIMAL truncation/float conversion untuk rational. Panjang TEXT dan runtime bounds divalidasi tanpa memperkenalkan regulatory limit buatan.
- Model guards tidak cukup untuk raw DB constraints; test masing-masing enforcement boundary secara jujur.
- Existing harness mengunci MariaDB 10.5.11 pada beberapa suites. Hasil tersebut bukan bukti exact production patch version lain. Laporkan identity server actual, isolation, collation dan FK behavior.
- Legacy schema hardening sudah ada pada baseline; historical 10.5.10 failure tidak dianggap current failure tanpa verifikasi.

Fresh schema, upgrade dari baseline Phase 02/decision commit, retention existing data, FK/unique failures, dan rollback hanya diuji pada disposable database. Tidak menjalankan tests yang memakai migrate:fresh pada development/shared/production database.

## 20. Future test dan acceptance matrix

Belum ada tests baru dibuat/dijalankan. Seluruh butir berikut planned executable acceptance setelah authorization.

### Persistence, requests dan semantics

- Schema columns/nullability/FKs/indexes dan raw composite unique `(pak_ledger_revision_id, component_type)`/RESTRICT guarantees; service-only invariants diuji terpisah. Runtime selain CONVERSION ditolak dan successful revision tepat satu CONVERSION child.
- Strict request missing/unknown/native types, hash shape, expected versions, wrong case/person/source dan absent exact IDs.
- Initial revision 1; any history blocks initial; successor latest/same-case/contiguous/unique, reason mandatory; corrupt chain rejected tanpa repair.
- Immutable parent/entry update/delete; exactly one entry per committed revision; no period entries; no case version/updated_at atau source mutation.
- Exact rational round-trip: 25/6, 125/6, total 75/1, 0/1; invalid denominator, noncanonical pair, NULL, float/display input rejected.
- Source exact total/period set/evidence mismatch rejected; no selective valid-period subtotal untuk diagnostic run.
- PREVIEW + complete + fresh accepted; REQUIRES_REVIEW, SUPERSEDED, incomplete, CHANGED/UNASSESSABLE atau unsupported metadata rejected.
- Subset full-month contribution tidak diklaim full-case finalization coverage; partial-day diagnostic tidak dikonsumsi.
- No-op same contribution rejected walaupun reason/time/ledger metadata berbeda; new eligible source revision dengan amount sama dapat menjadi provenance-changing successor.
- Integrasi/BASIC/unsupported type/manual amount requests rejected; no placeholders/fallback sources.
- Query historical exact revision tidak retarget, zero writes; latest vs source eligibility vs current-draft usability terpisah.
- Authorization matrix setiap permission missing, inactive actor, direct service/query bypass, custom grants, Admin SDM isolation dan accepted seed repeat behavior.
- Audit exact payload/event cardinality, privacy, rollback after parent/entry/audit fault; existing presenter fallback aman.
- Single-attempt pada deadlock, timeout, uniqueness/audit/domain error; uncertain commit tidak replay; outer transaction dan cleanup safety diuji.

### Required real concurrency matrix

| Race | Evidence minimum |
|---|---|
| Same-case duplicate initial | Independent workers; actual Case wait; one winner/entry/event |
| Same-predecessor rebuild | Unique successor, loser explicit; predecessor byte-equivalent |
| Replacement vs ledger create/rebuild | Kedua writer orders; exact old target tidak retarget |
| Review vs ledger posting | Kedua orders; source sequence/status conflict tanpa bergantung case increment |
| SKP correction vs ledger posting | Kedua orders; authoritative Person serialization |
| Annual insertion vs posting | Candidate-set drift walaupun selected quarterly row tidak berubah |
| Position history change vs posting | Verified source context drift; no fabricated numeric source |
| Case refresh vs posting | Period/rule refresh separately, both orders |
| Shared master/mapping drift | Existing order preserved; no late locks |

Independent process/PDO identities, actual observed lock waits, committed end-state dan audit count wajib. SQLite atau timing-only sleep bukan race proof. Tidak membuat runtime sleep/test hooks pada production service. Future Integrasi/BASIC source-revision races tidak diklaim covered oleh conversion races; menjadi prerequisite activation extension kelak.

### Regression dan fixtures

Pertahankan existing ConversionGoldenTest/Calculator/Saveability/InitialSave/Replacement/Assessment/Review/Schema tests, coordination races, PakCase refresh, rule first-use/copy, permissions, private evidence dan SDM import/publication/workspace/public dashboard regressions yang relevan.

Golden Nurmaulida tetap numeric 75/1 dengan display lines 4,167 dan 20,833. Documentary orchestration menggunakan fixture terpisah yang jelas test-only; jangan menciptakan factual SK/history/level Nurmaulida. 03A tidak mengklaim golden cumulative 175 atau integrasi 202,5 sudah implemented karena accumulation berada pada 03B.

### Definition of acceptance 03A

Initial/rebuild/query/assessment memenuhi semua contracts; exact/source/ownership invariants, atomic audit, immutability, source staleness dan required races terbukti; full scoped regression/MariaDB gates lulus; tidak ada unsupported historical source/target/finalization/Phase 04 behavior. Skipped required gate bukan PASS. Production readiness/activation tidak disimpulkan dari development tests.

## 21. Proposed file impact dan delivery slices

Ini daftar implementasi mendatang untuk reviewer, bukan izin membuat files sekarang.

**New candidates:** dua additive migrations untuk ledger revisions/credit entries; PakLedgerRevision/PakCreditEntry; strict ledger request/result DTOs; ledger query/assessment/initial/rebuild services; dedicated dependency coordinator; ledger authorization/policies; focused tests dan disposable race harness extensions. Enum hanya bila diperlukan setelah contract freeze; tidak menambah source types yang belum supported.

**Bounded existing impact:** PakCase relation; PakAuditService subject allowlist; PakPermissionSeeder dua permission/grants; policy registration bila diperlukan; safe audit presenter compatibility bila existing fallback memerlukannya. Tidak mengubah conversion business semantics, saved snapshots, retry, manifests, rule first-use, routes/UI atau SDM schema. Shared changes membutuhkan regression tests.

Suggested slices setelah freeze dan implementation authorization:

1. Persistence/value/request contract + schema/model validation tests.
2. Query/preparation/derived assessment + authorization tests.
3. Initial writer/coordinator + atomic audit/failure tests.
4. Explicit draft rebuild + no-op/predecessor tests.
5. Required independent MariaDB races, schema upgrade/rollback dan full relevant regression.

Authorization/audit/testing hadir pada tiap slice, bukan ditunda seluruhnya. Slice closure tidak mengaktifkan production atau Phase 03B otomatis.

## 22. Preserved open dependencies dan remaining gates

| Dependency | Status/boundary |
|---|---|
| P03-OD-06 | OPEN_BUSINESS: opening/cutoff/old-new/containment/reuse belum dipilih |
| P03-OD-08 | OPEN_BUSINESS: target reference date/personnel source belum dipilih |
| P03-OD-03/04/15 | OPEN_BUSINESS dependencies tetap; coverage historis/Integrasi/source verification tidak diselesaikan 03A |
| Integrasi/BASIC authoritative runtime | NOT YET AUTHORIZED; extension-only |
| Target production | OPEN_REGULATORY; tidak ada target numbers/formulas diaktifkan |
| P03-OD-10 finalization | GATED; architecture acceptance bukan implementation approval |
| D1 production workbook adapter | BLOCKED / DEFERRED |
| Synthetic stable identifier | NOT ALLOWED |
| Scraping/unofficial endpoints | NOT ALLOWED |
| Administrative KP/KJ/Ukom/SK/TMT/balance lifecycle | OUT OF SCOPE Phase 03; Phase 04 unchanged |
| Production changes/migration/seeder/deployment | NOT AUTHORIZED |

D1 hanya dapat dibuka kembali dengan official export yang membawa stable identifier, official supported API yang memenuhi source contract, atau formal approved identity-architecture change. Tidak ada identity workaround dari ledger IDs/hashes.

**Remaining gates:**

1. **COMPLETE:** Manual review technical contract; composite uniqueness revision dicatat, exactly-one-CONVERSION runtime tetap, request/preconditions/no-op/permissions/audit/locking contracts diterima.
2. **COMPLETE:** Owner acceptance/freeze — REVIEWED / ACCEPTED — TECHNICAL CONTRACT FROZEN.
3. **NEXT — SEPARATE PHASE 03A IMPLEMENTATION AUTHORIZATION:** Authorization terpisah untuk scope/slices konkret. Technical contract acceptance tidak melewati gate ini; Phase 03A dan Phase 03 overall implementation tetap NOT YET AUTHORIZED.
4. Future implementation verification/acceptance sesuai section 20; tidak dikerjakan pada tugas dokumentasi.
5. Business/regulatory gates tetap untuk later phases; production approval terpisah dan belum tersedia.

## 23. Decision provenance dan current checkpoint

| Checkpoint | Status | Authority/consequence |
|---|---|---|
| Phase 03 decision record pada baseline commit | REVIEWED / ACCEPTED | Authoritative Phase 03 decisions dengan open dependencies |
| Manual PHASE 03A CREDIT LEDGER TECHNICAL DECISION APPROVAL | 03A-TD-01–10 ACCEPTED_TECHNICAL | Owner mengotorisasi penyusunan/review file ini, bukan coding |
| Technical contract ini, 29 November 2026 | DRAFT FOR REVIEW | Merinci proposal executable contracts untuk owner/reviewer; belum frozen |
| Final manual pre-freeze review dan documentation-state patch | REVIEWED / ACCEPTED — TECHNICAL CONTRACT FROZEN | PASS WITH ONE MINOR CONTRACT REVISION telah diterapkan: UNIQUE (pak_ledger_revision_id, component_type). Review/freeze COMPLETE; next gate separate Phase 03A implementation authorization. Preserved gates unchanged. |

Tanggal pencatatan bukan klaim tanggal regulatory approval atau implementation acceptance. Tidak mengarang commit/date approval historis yang tidak tersedia. Perubahan kontrak berikutnya harus mempertahankan provenance dan approval boundary.

**Current checkpoint:**

| Area | Status |
|---|---|
| Technical decisions 03A-TD-01–10 | ACCEPTED_TECHNICAL |
| Document status | REVIEWED / ACCEPTED — TECHNICAL CONTRACT FROZEN |
| Review/freeze technical contract | COMPLETE |
| Phase 03A implementation | NOT YET AUTHORIZED |
| Phase 03 overall implementation | NOT YET AUTHORIZED |
| Target production | OPEN_REGULATORY |
| Production activation | NOT AUTHORIZED |
| Next gate | SEPARATE PHASE 03A IMPLEMENTATION AUTHORIZATION |
