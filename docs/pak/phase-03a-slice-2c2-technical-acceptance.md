# Phase 03A Slice 2C.2 — Scoped Technical Acceptance Record

**Acceptance date:** 2026-12-03 (Asia/Jakarta).

**Decision:** GO — scoped technical acceptance for Phase 03A Slice 2C.2.

**Authority:** project owner menyatakan acceptance decision dan mengotorisasi pencatatan satu dokumen ini dalam percakapan. Tidak mencatat identitas personal approver yang tidak diberikan.

**Production readiness / activation:** NOT AUTHORIZED.

## 1. Purpose and exact scope

Mencatat acceptance lokal **Ledger Derived Assessment**, termasuk corrective exception terbatas pada shared dependency reader untuk portabilitas MariaDB 10.5.10. Scope meliputi strict request, immutable 19-field result, exact pinned ledger revision/source, full-case historical integrity, authorization, Candidate A assessment, tiga advisory booleans independen, dan owned read snapshot tanpa domain writes.

Dokumen ini bukan perubahan frozen business/regulatory contract, bukan acceptance seluruh Phase 03A/Phase 03, dan bukan izin writer, finalization, UI, routes, source adapter, atau deployment.

Dasar authoritative:

- [Parent Credit Ledger contract](plans/phase-03a-credit-ledger.md), terutama exact source/value, read operations, MariaDB gate, acceptance, dan preserved boundaries; parent tetap authoritative.
- [Frozen Slice 2C design](plans/phase-03a-slice-2c-preparation-assessment.md), terutama §3–8 dan §10: Candidate A, failure taxonomy, DTOs, transactions, dan acceptance matrix.
- [Amendment 2C-A01](plans/phase-03a-slice-2c-amendment-2c-a01.md), terutama §2 dan §4: bounded lookup, parity, biaya, dan regression.
- [Clarification 2C-A02](plans/phase-03a-slice-2c-clarification-2c-a02.md): fresh reader per assess-owned snapshot, shared hanya dalam invocation tersebut.
- [Phase 03 decision record](phase-03-decisions.md): open business/regulatory dependencies tetap berlaku.

Klasifikasi bukti yang digunakan di seluruh record:

| Label | Arti |
|---|---|
| USER_RUNTIME | Hasil completed runtime logs yang dilaporkan pengguna dalam percakapan; tidak dijalankan ulang oleh Codex pada tugas dokumentasi ini |
| SOURCE_REVIEW | Temuan yang dikonfirmasi melalui inspeksi source, test source, Git state, dan hashes pada working tree saat pencatatan |
| REVIEW_CONCLUSION | Kesimpulan final read-only Codex coverage/performance review, berdasarkan source dan USER_RUNTIME; bukan klaim runtime independen |

Tidak ada saved log path atau JUnit artifact path yang diberikan untuk record ini. Record tidak menyatakan temporary JUnit output masih tersedia dan tidak mengarang lokasi artefak.

## 2. Source and Git baseline

**SOURCE_REVIEW:** repository `C:\laragon\www\sdm-bbpmp-jatim`; branch `feature/pak-phase-03`; HEAD `9fe8442e9eb05819ef585428a8e9ee8488b8556c`.

Baseline sebelum pembuatan dokumen: satu modified tracked file, empat untracked files, staging kosong. HEAD adalah **pre-acceptance-document Git baseline**, bukan commit yang telah memuat kelima perubahan atau dokumen ini.

| Source/test path | Git state pada baseline | SHA256 |
|---|---|---|
| `app/Domain/Pak/Services/LedgerPreparationDependencies.php` | Modified tracked | `6630f2f048faed95b170d0bc37e168406e3931540c5c557f4db06082eae435b3` |
| `app/Domain/Pak/DTOs/LedgerDerivedAssessmentRequest.php` | Untracked | `3de0832686af5f25a47f9fa362d37329838e5f622d9db1a49e4fbaa39ac23ce1` |
| `app/Domain/Pak/DTOs/LedgerDerivedAssessmentResult.php` | Untracked | `58b505a77ee5d79626484ede6e7aedd9b50e18aac2684268df336bddd39fb14f` |
| `app/Domain/Pak/Services/LedgerDerivedAssessmentService.php` | Untracked | `94c7be34b51206f3b7b8afe4e9cce2f709ee22f829343d5e4c22cd713afa0b56` |
| `tests/Feature/Pak/LedgerDerivedAssessmentTest.php` | Untracked | `58037afeacdbd311050290d5e9446579e4c04836a4b2d6dac1a2ba9da6cc4542` |

Hashes di atas diverifikasi sesuai exact baseline yang diberikan owner. Acceptance melekat pada source set ini. Parent/frozen documents, Phase 02 components, schema, models, PHPUnit XML, dan database safety guards tidak diubah oleh corrective source scope maupun pencatatan ini.

## 3. Original SQL compatibility problem

**USER_RUNTIME:** percobaan focused MariaDB 10.5.10 sebelum koreksi melaporkan 63 tests, 414 assertions, 20 errors, 2 failures, PHPUnit exit code 2. Primary error adalah SQLSTATE `42000`, vendor error `1140`, mixing GROUP columns without GROUP BY, pada window query shared reader dengan `ONLY_FULL_GROUP_BY` aktif.

**SOURCE_REVIEW:** query lama memakai `ROW_NUMBER() OVER (PARTITION BY requested.lookup_slot ORDER BY child.id)` dan memilih rank maksimal dua. SQL failure terjadi ketika builder menjalankan orchestrator pertama. Sanitized `LEDGER_ASSESSMENT_TECHNICAL_FAILURE` merupakan technical failure boundary, bukan `SOURCE_UNASSESSABLE`.

**REVIEW_CONCLUSION:** observer satu build alih-alih dua dan commit-injection yang belum mencapai commit konsisten dengan cascading failure dari SQL exception tersebut. Tidak ada dasar untuk melemahkan assertions atau mengubah service exception handling demi meloloskan acceptance. Koreksi kompatibilitas sudah ditangani; record ini tidak membuka ulang keputusan tanpa evidence baru.

## 4. Corrective implementation

Owner memberikan **explicit corrective exception** pada accepted Slice 2C.1 reader, dibatasi pada witness-selection query di `lookup()` dan tambahan regression tests di assessment test file. Ini otorisasi terpisah setelah A02; bukan perluasan implisit dari reader-reuse approval A02.

**SOURCE_REVIEW:** [LedgerPreparationDependencies](../../app/Domain/Pak/Services/LedgerPreparationDependencies.php) mengganti window function dengan correlated `COUNT(*) < 2`. Subquery menghitung matching rows ber-ID lebih kecil, menggunakan equality terhadap **original requested key** dan rule set yang sama. Hasil diurutkan berdasarkan requested slot lalu `child.id`.

Kontrak yang dipertahankan:

- SQL engine equality/collation; tidak ada PHP-side normalization sebagai pengganti lookup SQL.
- Exact rule-set ownership dan requested-key lookup.
- Dua witness pertama secara deterministik; 0/1/lebih dari satu tetap dibedakan, tanpa winner selection untuk ambiguity.
- Batch maksimal 128 keys, maksimal dua materialized witnesses per slot, request-local cache dan fresh Eloquent hydration.
- Reader transaction-neutral; snapshot dimiliki service. Tidak ada writes, locks, isolation changes atau global cache baru.
- Accepted Phase 02 resolver, builder, orchestrator, fingerprint, exact arithmetic, dan failure classifications tetap.

Service assessment tetap memakai `LedgerQuery::find()` sebelum `revisions()` dalam snapshot yang sama, source dipin melalui entry, satu fresh `LedgerPreparationDependencies` untuk builder dan conditional detailed orchestrator, serta booleans `is_latest_revision`, `source_eligible_now`, dan `usable_for_current_draft` yang independen. Tidak ada `SEMANTIC_NOOP` pada derived assessment result.

Istilah **Approach B** pada corrective review berarti portable SQL rewrite ini. Ia tidak berarti **Candidate B** alternatif arsitektur conversion pada frozen design; implementasi tetap **Candidate A** conditional double-build.

## 5. SQLite acceptance evidence

Seluruh angka pada bagian ini adalah **USER_RUNTIME**, bukan hasil eksekusi pada tugas dokumentasi.

| Run | Result | Tests | Assertions | Exit code |
|---|---|---:|---:|---:|
| Focused assessment + preparation | PASS | 120 | 2866 | 0 |
| Strict related regression | PASS | 409 | 27350 | 0 |

Dua separate live MariaDB preview datasets sengaja dikecualikan dari SQLite run. Keduanya **tidak dihitung sebagai passed**, dan hasil SQLite tidak menjadi bukti eksekusi kedua dataset tersebut. Nama dataset yang tidak diberikan tidak direka dalam record ini.

Relevant regression source yang ditinjau mencakup [LedgerPostingPreparationTest](../../tests/Feature/Pak/LedgerPostingPreparationTest.php), [LedgerQueryTest](../../tests/Feature/Pak/LedgerQueryTest.php), dan [ConversionAssessmentTest](../../tests/Feature/Pak/ConversionAssessmentTest.php). Angka aggregate 409 tests tetap merupakan laporan pengguna; bukan klaim bahwa seluruh test tersebut diinspeksi satu per satu atau dijalankan pada MariaDB.

## 6. MariaDB acceptance evidence

**USER_RUNTIME — corrective focused, MariaDB 10.5.10:**

| Item | Reported result |
|---|---|
| PHPUnit | PASS |
| Tests / assertions | 80 / 2274 |
| PHPUnit exit code | 0 |
| JUnit testcase count | 80 |
| JUnit skipped | 0 |
| JUnit failures / errors | 0 / 0 |
| Pre/post safety inspection | PASS |

Runner sebelumnya menampilkan **HOLD karena acceptance-count expectation masih 63**, sedangkan suite telah diperluas menjadi 80. Ini mismatch count pada runner, **bukan PHPUnit atau Laravel failure pada corrective run**. Jangan mencampurkan mismatch ini dengan SQL failure pada percobaan sebelum koreksi di §3.

Tidak diperlukan pengubahan assertion agar angka 80 menjadi 63. Future runner harus direview untuk exact expanded test/source scope; guard lama tidak boleh dilemahkan atau digunakan dengan asumsi hashes/counts lama masih berlaku.

## 7. Query count and elapsed-time evidence

**USER_RUNTIME — MariaDB 10.5.10, representative fixtures:**

| Months | Existing rule SELECT | Bounded rule SELECT | Assessment rule SELECT | Assessment total SELECT | Assessment history SELECT |
|---:|---:|---:|---:|---:|---:|
| 1 | 13 | 6 | 8 | 57 | 2 |
| 6 | 53 | 6 | 8 | 57 | 2 |
| 12 | 101 | 6 | 8 | 57 | 2 |
| 24 | 197 | 6 | 8 | 65 | 2 |

| Months | Existing elapsed ms | Bounded elapsed ms | Assessment elapsed ms |
|---:|---:|---:|---:|
| 1 | 185.155 | 188.633 | 260.067 |
| 6 | 304.300 | 121.718 | 218.895 |
| 12 | 755.055 | 258.313 | 215.361 |
| 24 | 1033.018 | 279.817 | 285.261 |

**SOURCE_REVIEW:** instrumentasi `cost()` di [LedgerDerivedAssessmentTest](../../tests/Feature/Pak/LedgerDerivedAssessmentTest.php) memisahkan rule/total/history SELECT dan elapsed time. Rule SELECT adalah kategori statement yang menyebut tabel rule, termasuk JOIN; bukan hitungan eksklusif child-rule lookup atau jumlah operasi internal optimizer. Existing/bounded comparison menjalankan builder dan detailed orchestrator; assessment mengukur service aktual dengan kedua historical reads.

**REVIEW_CONCLUSION:** rule SELECT bounded dan assessment tetap konstan pada fixtures 1/6/12/24 bulan; history SELECT tetap dua. Assessment total SELECT meningkat menjadi 65 pada 24 bulan, sehingga tidak ada klaim bahwa seluruh SQL count konstan. Pengamatan satu bulan bounded sedikit lebih lambat, sedangkan rentang lebih panjang lebih cepat daripada existing reader pada run yang dilaporkan.

Angka elapsed adalah **single fixture observations**, bukan production benchmark, SLA guarantee, atau pembuktian biaya semua ukuran data. Tidak ada arbitrary performance threshold baru. Bukti ini dinilai cukup untuk scoped Candidate A cost gate, bukan janji optimizer plan tertentu.

## 8. Shared-reader preparation/assessment coverage

| Area | SOURCE_REVIEW dan USER_RUNTIME | REVIEW_CONCLUSION |
|---|---|---|
| Shared-reader SQL portability | Portable witness tests mencakup predicate/coefficient; 0/1/2/5/96 witnesses; foreign rule set; deterministic ID order; hydration; batch 128/129; requested slots; SQL collation; corrective MariaDB focused PASS | Sufficient |
| Assessment focused coverage | Strict request, authorization/privacy, exact historical target, pinned source lifecycle, freshness, full-case/source corruption, independent flags, Candidate A parity, transaction cleanup, zero writes, costs | Sufficient untuk scoped acceptance |
| Preparation integration pada MariaDB | `test_windowless_reader_keeps_prepare_and_assess_compatible_and_read_only` memanggil kedua service, membandingkan assessment fingerprint/comparison, menguji preparation semantic no-op dan unchanged domain state | Covered melalui shared reader |
| Full preparation focused regression | Suite preparation existing tetap SQLite-only; included pada reported SQLite focused PASS | Tidak diklaim sebagai full MariaDB preparation regression |
| Phase 02 / Slice 2B regression | Reported strict related SQLite regression PASS; source historical/auth/error contracts ditinjau | Tidak diklaim sebagai full MariaDB regression |

**REVIEW_CONCLUSION:** tambahan MariaDB preparation suite tidak mandatory untuk scoped corrective acceptance ini. Frozen gate meminta relevant regression dan guarded real-engine evidence, bukan setiap test harus dieksekusi pada setiap engine. Accepted SQLite-only tests tidak perlu diubah atau safety-nya dilemahkan untuk membuat klaim coverage tambahan.

## 9. Safety guard and database scope

**USER_RUNTIME — verified disposable acceptance environment:**

| Item | Reported state |
|---|---|
| Database | `sdm_pak_phase03a_test` |
| Loopback endpoint | `127.0.0.1:33318` |
| Server | MariaDB 10.5.10 |
| SQL modes | `ONLY_FULL_GROUP_BY` dan `STRICT_TRANS_TABLES` enabled |
| Foreign key checks | Enabled |
| Storage engine | InnoDB |
| Transaction isolation | REPEATABLE-READ |
| Pre/post inspection | PASS |
| Schema objects | 45 |
| Migration records | 33 |

**SOURCE_REVIEW:** [Phase03aMariaDbSafety](../../tests/Support/Pak/Phase03aMariaDbSafety.php) mempertahankan environment/connection identity, exact server version, cache rejection, FK/InnoDB, isolation, dan collation checks. Portable witness tests juga memeriksa `ONLY_FULL_GROUP_BY` dan strict mode. [Dedicated PHPUnit config](../../phpunit.phase03a-mariadb.xml) dan [bootstrap](../../tests/Support/Pak/phase03a-mysql-bootstrap.php) tidak diubah. Host-side Docker ownership verification tetap boundary terpisah dari Laravel guard.

Record tidak menyediakan credential, employee data, atau reusable container ownership authorization. Tidak mengklaim bahwa database kosong: schema sudah ada dan tests memakai schema lifecycle. Tidak menginfer row counts yang tidak diberikan. Tidak ada reset, `migrate:fresh`, seeder, cleanup, atau connection baru yang dijalankan untuk menyusun record ini.

## 10. Known limitations and optional follow-ups

- Tidak ada full MariaDB regression claim, production readiness claim, atau acceptance seluruh Phase 03A/Phase 03.
- Runtime evidence berasal dari laporan pengguna. Tidak ada log/JUnit artefact path atau jaminan retensi temporary output; Codex tidak menjalankan ulang runtime pada pencatatan ini.
- [Predicate rule migration](../../database/migrations/2026_10_25_000100_create_performance_predicate_rules.php) menetapkan unique `(pak_rule_set_id, predicate_code)` dan MariaDB `utf8mb4_bin`; [coefficient rule migration](../../database/migrations/2026_10_25_000200_create_ak_coefficient_rules.php) menetapkan unique `(pak_rule_set_id, functional_level_id)`. Duplicate-heavy persistent records yang melanggar constraints tidak dianggap normal valid production data.
- Duplicate fixtures menggunakan derived SQL relations tanpa melepas constraints. Bukti ini menguji fail-closed two-witness semantics, bukan optimizer performance tabel production berindex.
- Correlated count dapat mahal pada relasi duplicate-heavy tanpa constraints/index yang sesuai. Bounded materialization bukan jaminan bounded server work; actual optimizer/index choice belum diverifikasi melalui EXPLAIN.
- **EXPLAIN / additional bounded synthetic duplicate-heavy timing: optional, bukan acceptance blocker.** Jika dilakukan kemudian, perlu approval terpisah, current exact disposable ownership/identity preflight, source hashes, dan read-only scope. Tidak ada automatic retry/reset, perubahan sql_mode, constraint bypass, atau profile baru yang diotorisasi record ini.

Tidak ada mandatory coverage/performance gap baru yang diidentifikasi final read-only review untuk scope ini. Evidence yang berbeda atau regression baru dapat memicu review kembali sesuai frozen reopen conditions.

## 11. Final scoped technical acceptance decision

**GO — scoped technical acceptance for Phase 03A Slice 2C.2, tanggal 2026-12-03.**

Decision mencatat owner-provided runtime PASS, SOURCE_REVIEW atas exact source set §2, dan REVIEW_CONCLUSION dari final read-only coverage/performance review. Koreksi portabilitas reader diterima dalam corrective exception yang telah diotorisasi; tidak mengubah frozen business/regulatory semantics atau memperluas Phase 02/2B behavior.

Preserved gates:

- D1 production workbook adapter tetap **BLOCKED / DEFERRED**; tidak ada synthetic stable source identifier, scraping, atau unofficial endpoint.
- `OPEN_BUSINESS` dan `OPEN_REGULATORY` tetap berlaku, termasuk P03-OD-06 dan P03-OD-08; P03-OD-10 finalization tetap **GATED**.
- Integrasi/BASIC authoritative runtime, ledger writers, accumulation, target activation, final determination/correction, dan Phase 04 administrative workflow tidak diotorisasi oleh acceptance ini.
- Production work dan activation tetap **NOT AUTHORIZED**.

## 12. Deferred Git/deployment activities

Dokumen ini hanya mencatat acceptance. Git staging, local commit, push, merge, deployment, database changes, dan Docker cleanup tidak dilakukan dan tetap memerlukan instruksi terpisah.

Expected worktree setelah pencatatan: original satu modified tracked reader + empat untracked source/test files + satu untracked Markdown acceptance record ini; staging tetap kosong dan HEAD tidak berubah. Tidak ada file existing yang diubah oleh tugas dokumentasi.

Acceptance scripts lama yang mematok empat untracked files atau hashes sebelum koreksi tidak boleh digunakan ulang tanpa review. Future runner/commit gate harus memverifikasi exact current scope dan hashes secara eksplisit; record ini bukan izin untuk melemahkan atau melewati guard.
