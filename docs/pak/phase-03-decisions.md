# Phase 03 — Decision Record

## 1. Document Status and Authority

**Tanggal pencatatan:** 29 November 2026 (Asia/Jakarta).

Dokumen ini mencatat manual decision approval project owner dalam percakapan pengembangan Phase 03. Approval tersebut adalah authoritative baseline keputusan yang dicatat di sini. Audit repository dan decision review sebelumnya merupakan analysis baseline; status review `SUPPORTED` bukan approval. Status accepted dalam dokumen ini berasal dari manual approval berikutnya, bukan inferensi agent.

| Area | Status authoritative |
|---|---|
| TECHNICAL_DECISIONS | APPROVED WITH OPEN DEPENDENCIES |
| BUSINESS_DECISIONS | PARTIALLY OPEN |
| REGULATORY_VALIDATION | OPEN |
| PHASE_03_IMPLEMENTATION | NOT YET AUTHORIZED |
| PRODUCTION_ACTIVATION | NOT AUTHORIZED |
| Decision record | REVIEWED / ACCEPTED |

Decision record telah direview dan diterima oleh project owner. Phase 03A sekarang diotorisasi untuk planning / technical-contract Credit Ledger Foundation saja. Dokumen ini bukan execution plan final, approval coding, pengesahan regulasi baru, atau izin deployment. Coding/implementation tetap memerlukan otorisasi terpisah.

Prioritas sumber tetap mengikuti [AGENTS.md](../../AGENTS.md): regulasi resmi yang berlaku, pedoman teknis resmi BKN, approved business rules BBPMP, dokumen nyata sebagai evidence, lalu referensi lain sesuai urutannya. Approval teknis tidak menaikkan angka/formula berstatus `REFERENCE` menjadi aturan production tervalidasi.

## 2. Baseline

| Item | Baseline |
|---|---|
| Branch | `feature/pak-phase-03` |
| HEAD sebelum pencatatan | `00cfcf7127084fc3b28a9626956c3069b9a2523d` |
| Working tree sebelum perubahan tugas ini | Clean, diverifikasi dengan `git status --short` |
| Canonical production Phase 02 menurut project owner | `37d9df944278b2c91fb106a4306aaad8396452a1` |
| Phase 01 | CLOSED |
| Phase 02 | PASS / CLOSED / berjalan di production menurut baseline project owner |
| Phase 03 | Belum diimplementasikan pada baseline audit |
| Database compatibility constraint | MariaDB 10.5 production |

Tidak ada pemeriksaan atau perubahan production dalam tugas ini. Checkpoint historis pada [decisions.md](decisions.md), termasuk closure Lane D Phase 02E, tetap provenance pada waktu pencatatannya; dokumen ini tidak menulis ulang checkpoint tersebut atau mengklaim verifikasi deployment baru.

Sumber repository yang digunakan:

- [PRD SDM](../prd.md) dan [database SDM](../database.md); dokumen dasar berada di `docs/`.
- [PRD PAK](prd-pak.md), [business rules](business-rules.md), [workflow](workflow-pak.md), [database design](database-pak.md), [decisions](decisions.md), dan [test specifications](test-cases.md).
- [Phase 02 plan](plans/phase-02-skp-conversion.md), [Phase 02C contract](plans/phase-02c-resolution-conversion-runs.md), serta [D2 evidence contract](plans/phase-02d2-private-evidence-design.md).
- [Domain PAK](../../app/Domain/Pak/), [models](../../app/Models/), [migrations](../../database/migrations/), dan [executable tests PAK](../../tests/Feature/Pak/).

Migration adalah source of truth schema executable. Tabel Phase 03 dalam database design belum merupakan migration yang disetujui. Test specification tidak sama dengan executable test atau bukti PASS.

## 3. Scope and Preserved Boundaries

Scope konseptual Phase 03 adalah component ledger, AK Integrasi, accumulation, PAK determination, dan KP/KJ target engine. BASIC digunakan sebagai verified historical source untuk akumulasi, bukan aktivasi calculator/lookup REFERENCE.

Preserved constraints:

1. D1 production workbook adapter tetap **BLOCKED / DEFERRED**.
2. D1 hanya dapat dibuka kembali melalui official export dengan stable identifier, official API yang memenuhi source contract, atau perubahan identity architecture melalui keputusan formal; detail section 13.
3. Synthetic stable identifier **NOT ALLOWED**.
4. Scraping dan unofficial endpoint **NOT ALLOWED**.
5. Workflow administratif KP/KJ **OUT OF SCOPE Phase 03**.
6. Uji Kompetensi **OUT OF SCOPE Phase 03**.
7. SK/TMT serta perubahan pangkat/jenjang **OUT OF SCOPE Phase 03**.
8. Balance-cycle administrative lifecycle tetap **Phase 04**.
9. Production changes **NOT AUTHORIZED**.
10. Production migration/seeder **NOT AUTHORIZED**.
11. Phase 03 implementation secara keseluruhan **NOT YET AUTHORIZED**.
12. Decision record telah direview dan diterima; Phase 03A diotorisasi untuk planning / technical-contract Credit Ledger Foundation saja. Coding/implementation tetap memerlukan otorisasi terpisah.

Existing SDM, public dashboard, `/admin`, import/reporting-period workflows, dan accepted Phase 02 contracts tetap dipertahankan. Tidak ada code, migration, seeder, test, UI, config, dependency, atau production/deployment file yang diotorisasi oleh pencatatan ini. Tidak ada commit/push dalam tugas pencatatan.

## 4. Decision Status Model

Status dipisahkan agar technical acceptance tidak menutupi dependency yang belum selesai.

| Field/status | Makna |
|---|---|
| `decision_status: ACCEPTED_TECHNICAL` | Arah/kontrak teknis diterima owner; bukan izin implementasi atau regulatory approval |
| `decision_status: OPEN_BUSINESS` | Keputusan bisnis belum final; bagian teknis yang diterima tidak menutup gap bisnis |
| `open_dependencies: OPEN_BUSINESS` | Accepted decision masih bergantung pada keputusan bisnis yang disebutkan |
| `open_dependencies: OPEN_REGULATORY` | Accepted technical contract masih membutuhkan validasi regulasi |
| `production_activation: OPEN_REGULATORY` | Production rule activation tertahan oleh validasi regulasi |
| `implementation_status: GATED` | Arsitektur diterima tetapi implementation/authoritative activation tidak boleh melewati prerequisites |
| `DEFERRED` | Area belum diotorisasi pada tahap/scope ini; bukan otomatis Phase 04 |
| `REJECTED` | Bukan status yang diberikan owner kepada salah satu P03-OD pada checkpoint ini |

Untuk keputusan tanpa open dependency spesifik, `open_dependencies: []` berarti tidak ada dependency terbuka pada level keputusan saat ini. Ini tidak menghapus remaining gates, detail technical contract, atau larangan implementasi keseluruhan Phase 03.

Pengelompokan lintas keputusan:

- **TECHNICAL_DECISION_READY:** bagian teknis yang diterima pada matrix, termasuk explicit historical-context interface P03-OD-08; ready untuk dicatat, bukan ready for implementation.
- **BUSINESS_DECISION_OPEN:** P03-OD-06/08 dan dependency bisnis P03-OD-03/04/15.
- **REGULATORY_VALIDATION_OPEN:** dependency P03-OD-07 dan production activation P03-OD-09.
- **DEFERRED_TO_PHASE_04:** hanya scope administratif pada section 12; bukan pemindahan seluruh P03-OD ke Phase 04.

## 5. Decision Matrix P03-OD-01 sampai P03-OD-15

| Decision | decision_status | open_dependencies | production_activation | implementation_status / batas |
|---|---|---|---|---|
| P03-OD-01 | ACCEPTED_TECHNICAL | None pada level keputusan saat ini | Tidak diotorisasi oleh record ini | Ledger technical contract belum difreeze |
| P03-OD-02 | ACCEPTED_TECHNICAL | None pada level keputusan saat ini | Tidak diotorisasi oleh record ini | Active complete/exact/fresh PREVIEW saja |
| P03-OD-03 | ACCEPTED_TECHNICAL | OPEN_BUSINESS | Tidak diotorisasi oleh record ini | Applicability coverage historis dan bukti completeness terbuka |
| P03-OD-04 | ACCEPTED_TECHNICAL | OPEN_BUSINESS | Tidak diotorisasi oleh record ini | Selection/applicability/cutoff/verifikasi Integrasi terbuka |
| P03-OD-05 | ACCEPTED_TECHNICAL | None pada level keputusan saat ini | Tidak mengaktifkan calculator REFERENCE | BASIC historical source |
| P03-OD-06 | OPEN_BUSINESS | Melekat pada decision status | Tidak diotorisasi oleh record ini | Opening/cutoff/old-new/containment/reuse belum final |
| P03-OD-07 | ACCEPTED_TECHNICAL | OPEN_REGULATORY | Belum disahkan | Technical evaluation saja |
| P03-OD-08 | OPEN_BUSINESS | Melekat pada decision status | Tidak diotorisasi oleh record ini | Explicit context diterima; date/source belum dipilih |
| P03-OD-09 | ACCEPTED_TECHNICAL | Tidak menutup regulatory gate | OPEN_REGULATORY | Versioned master; tanpa aktivasi REFERENCE |
| P03-OD-10 | ACCEPTED_TECHNICAL | Prerequisites bisnis/regulasi terkait tetap berlaku | Tidak diotorisasi | GATED |
| P03-OD-11 | ACCEPTED_TECHNICAL | None pada level keputusan saat ini | Tidak diotorisasi oleh record ini | Immutable final dan revision history |
| P03-OD-12 | ACCEPTED_TECHNICAL | None pada level keputusan saat ini | Tidak diotorisasi oleh record ini | Draft revalidate/rebuild; final tetap |
| P03-OD-13 | ACCEPTED_TECHNICAL | None pada level keputusan saat ini | Tidak diotorisasi oleh record ini | Scoped duplicate rejection; Phase 02 unchanged |
| P03-OD-14 | ACCEPTED_TECHNICAL | None pada level keputusan saat ini | Tidak diotorisasi oleh record ini | Capability permissions terpisah |
| P03-OD-15 | ACCEPTED_TECHNICAL | OPEN_BUSINESS | Tidak diotorisasi oleh record ini | Minimum provenance/verification evidence terbuka |

## 6. Individual Decision Records

Normative wording pada keputusan teknis mencatat batas yang disetujui owner. Untuk keputusan `OPEN_BUSINESS`, wording hanya mempertahankan bagian teknis dan menjelaskan gap; bukan penyelesaian bisnis.

### P03-OD-01 — Component ledger per case/version

- **decision_status:** `ACCEPTED_TECHNICAL`
- **open_dependencies:** `[]` pada level keputusan saat ini.
- **Normative wording:** Ledger Phase 03 adalah component ledger per case/calculation version, bukan global mutable person balance. Setiap entry mereferensikan authoritative source secara eksplisit, dengan source version/provenance dan ownership person yang konsisten. Summary dan detailnya tidak boleh menjadi kontribusi ganda.
- **Repository evidence:** [BR-AKUM-002/003/004](business-rules.md); [database design §22–24 dan §39](database-pak.md).
- **Technical consequences:** Source record dapat tetap person-owned; kontribusinya terikat ke case/version. Exact value dan jejak source harus dipertahankan.
- **Explicit non-decisions:** Granularity conversion entry (run atau period), representasi version, dan entry membership belum dipilih. Tidak membangun balance-cycle administratif.
- **Gate:** Review/acceptance record ini, lalu technical contract ledger; belum ada izin coding.

### P03-OD-02 — Conversion consumption

- **decision_status:** `ACCEPTED_TECHNICAL`
- **open_dependencies:** `[]` pada level keputusan saat ini.
- **Normative wording:** Initial release hanya boleh mengonsumsi exact active saved run berstatus `PREVIEW` yang complete, memiliki exact result, milik case/person yang benar, memenuhi required coverage contract, dan fresh terhadap authoritative dependencies. `REQUIRES_REVIEW` tidak boleh menjadi kontribusi numerik; tidak ada implicit clearing. `SUPERSEDED` tidak dikonsumsi sebagai current contribution. Diagnostic/incomplete result tidak menjadi zero atau subtotal authoritative.
- **Repository evidence:** [ConversionRunStatus](../../app/Domain/Pak/Enums/ConversionRunStatus.php), [ConversionSaveability](../../app/Domain/Pak/Rules/ConversionSaveability.php), [ConversionAssessmentBuilder](../../app/Domain/Pak/Services/ConversionAssessmentBuilder.php), [02C.5.3 decision](decisions.md).
- **Technical consequences:** Freshness direvalidate terhadap authoritative dependencies pada konsumsi/finalisasi. Persisted assessment lama saja tidak cukup; `UNCHANGED` bukan approval. Case version saja tidak menggantikan pemeriksaan review sequence/lifecycle state.
- **Explicit non-decisions:** Tidak mengubah PREVIEW menjadi FINAL pada conversion, tidak membuka clearing REQUIRES_REVIEW, tidak menyelesaikan BR-SKP-008 atau OD-08 Phase 02.
- **Gate:** Detail freshness/transaction contract perlu difreeze sebelum implementasi; dependent coverage tetap mengikuti P03-OD-03.

### P03-OD-03 — Required coverage final

- **decision_status:** `ACCEPTED_TECHNICAL`
- **open_dependencies:** `[OPEN_BUSINESS]` — applicability coverage kasus historis dan pembuktian kelengkapan required range.
- **Normative wording:** Finalization membutuhkan required explicit case range lengkap. Coverage opening/historical balance dan conversion ditelusuri terpisah. Historical balance tidak otomatis membuktikan monthly conversion coverage. Missing coverage atau ambiguity menahan finalization; kontribusi yang sama tidak dihitung dua kali. Catatan bebas bukan izin double counting.
- **Repository evidence:** [BR-SKP-005, BR-PERIOD-001/002/003 dan BR-JAB-001](business-rules.md); [OD-03/04 Phase 02C](plans/phase-02c-resolution-conversion-runs.md); [workflow §20](workflow-pak.md).
- **Technical consequences:** Subset bulan penuh tetap dapat dipakai preview/draft sesuai Phase 02 tanpa mengubah required case range. Batas hari parsial tetap diagnostic-only, tanpa prorata, ekspansi tanggal, atau fabricated zero.
- **Explicit non-decisions:** Tidak menetapkan universal rolling 36 bulan, tidak menganggap effective date saldo sebagai bukti coverage, dan tidak mengotorisasi beberapa active runs per case.
- **Gate:** Coverage applicability dan completeness proof untuk kasus historis harus diputuskan sebelum authoritative finalization terkait.

### P03-OD-04 — AK Integrasi historical snapshot

- **decision_status:** `ACCEPTED_TECHNICAL`
- **open_dependencies:** `[OPEN_BUSINESS]` — pemilihan snapshot, applicability, cutoff historis, minimum verification contract.
- **Normative wording:** AK Integrasi adalah verified historical balance snapshot dengan effective date dan provenance. Pemilihan sumber dilakukan eksplisit; beberapa snapshot tidak otomatis dijumlahkan atau dipilih sebagai latest balance. Nilai historis tidak berubah karena DUK terkini berubah. Actor/time pencatatan dan verifikasi dapat ditelusuri.
- **Repository evidence:** [BR-INTEGRASI-001–003 dan BR-REGIME-001](business-rules.md); [PRD §5.1.G](prd-pak.md); [database design §11](database-pak.md); [TC-PAK-007/034](test-cases.md).
- **Technical consequences:** Integrasi tetap terpisah dari conversion; tidak membangun calculator legacy. Dokumen sumber dicatat bila ada, sesuai BR-INTEGRASI-002.
- **Explicit non-decisions:** Tidak memilih cutoff atau snapshot winner; tidak menjadikan upload dokumen kewajiban universal baru; tidak menganggap LEGACY diagnostic sebagai conversion nol.
- **Gate:** Verification dan applicability source harus dipenuhi sebelum sumber dikonsumsi secara authoritative.

### P03-OD-05 — BASIC historical source

- **decision_status:** `ACCEPTED_TECHNICAL`
- **open_dependencies:** `[]` pada level keputusan saat ini.
- **Normative wording:** BASIC merupakan verified historical source untuk akumulasi dengan nilai dan provenance yang dapat ditelusuri. BASIC berbeda dari Integrasi dan Conversion. Tidak mengaktifkan calculator/lookup BASIC dari tabel atau formula REFERENCE yang belum tervalidasi.
- **Repository evidence:** [BR-AKUM-002/003, BR-REF-001](business-rules.md); [TC-PAK-001](test-cases.md).
- **Technical consequences:** Golden Nurmaulida mempertahankan BASIC lama 100 + conversion baru 75 = cumulative 175; BASIC dihitung sekali, bukan Integrasi atau Conversion Lama. Ini expected fixture, bukan master BASIC production universal.
- **Explicit non-decisions:** Tidak mengesahkan pemberian BASIC baru tanpa source atau calculator appointment/transfer. Tidak menciptakan mapping JF/SK/history Nurmaulida untuk melengkapi documentary evidence yang belum ada.
- **Gate:** Source evidence mengikuti P03-OD-15 dan akumulasi mengikuti keputusan opening yang masih terbuka.

### P03-OD-06 — Opening, new, cumulative dan containment

- **decision_status:** `OPEN_BUSINESS`
- **Normative boundary:** Pemilihan opening harus eksplisit dari authoritative historical source; tidak ada automatic latest balance. Kontribusi yang dijumlahkan harus mempunyai provenance/containment cukup untuk membuktikan nilainya belum termasuk opening atau kontribusi lain. Overlap tanggal saja bukan duplicate detector.
- **Business formulation yang belum final:** Opening sebagai historical balance sebelum kontribusi case, new sebagai kontribusi tambahan valid case, dan cumulative sebagai exact opening + new memerlukan kontrak selection/classification/containment yang lengkap sebelum digunakan authoritative.
- **Repository evidence:** [BR-AKUM-002/003](business-rules.md); [database design §23](database-pak.md); [TC-PAK-001/007](test-cases.md). Contoh mendukung penjumlahan tertentu, bukan universal opening-selection policy.
- **Technical consequences:** Source reference boleh digunakan kembali untuk penelusuran, tetapi nilainya tidak boleh dihitung ulang sebagai kontribusi independen bila sudah tercakup dalam saldo agregat.
- **Explicit non-decisions:** Opening source, cutoff, old/new classification, containment antar sumber, dan penggunaan kembali sumber historis belum disahkan. Tidak menyimpulkan kebijakan lintas case dari aturan non-overlap dalam satu run.
- **Gate:** Keputusan bisnis tersebut diperlukan sebelum authoritative accumulation pada kasus terkait; status ini tidak berubah menjadi accepted oleh adanya struktur ledger.

### P03-OD-07 — KP/KJ technical evaluation

- **decision_status:** `ACCEPTED_TECHNICAL`
- **open_dependencies:** `[OPEN_REGULATORY]`.
- **Normative wording:** KP dan KJ dievaluasi terpisah terhadap final cumulative AK yang dibentuk dari komponen sah sesuai kontrak yang disetujui. Hasil engine hanya menyatakan pemenuhan AK dan gap/excess berdasarkan resolved target, bukan administrative eligibility, approval, atau perubahan pangkat/jenjang.
- **Repository evidence:** [PRD §5.1.J](prd-pak.md); [BR-TARGET-001/002, BR-KP-001/003](business-rules.md); [TC-PAK-008/009](test-cases.md).
- **Technical consequences:** Input/output exact dan source/target trace dipertahankan secara terpisah untuk KP dan KJ. Outcome nonnumeric tidak dipaksa menjadi zero/false.
- **Explicit non-decisions:** Basis komponen khusus, angka target, formula, applicability, dan aturan regulasi production belum disahkan. Contoh test bukan bukti regulatory approval.
- **Gate:** Production evaluation hanya setelah validasi pada section 8/11 dan prerequisites bisnis terkait terpenuhi; tidak ada aktivasi pada tugas ini.

### P03-OD-08 — Explicit historical target context

- **decision_status:** `OPEN_BUSINESS`
- **Accepted technical portion:** Engine menggunakan explicit historical/reference context: person, reference date, rank/grade, functional level, dan target rule version. Tidak menggunakan current date/current personnel state secara implicit.
- **Repository evidence:** [BR-TERM-001/002, BR-AUDIT-001/002 dan BR-DATA-001](business-rules.md); [database design §20/34](database-pak.md); [EmployeeSnapshotService](../../app/Domain/Pak/Services/EmployeeSnapshotService.php).
- **Technical consequences:** Context dan provenance harus tersnapshot. Not applicable, missing rule, conflicting rule, dan insufficient context dibedakan. Not applicable harus terbukti dari context + rule, bukan inferred dari NULL atau tanda "-".
- **Explicit non-decisions:** Reference date dan authoritative personnel source belum diputuskan. `employee_data_as_of`, case period end, determination date, atau latest history tidak otomatis dipilih. Rank/grade tidak disamakan dengan functional level.
- **Gate:** Context selection memerlukan business confirmation; rule applicability tetap memerlukan regulatory validation. Accepted interface tidak mengubah decision status menjadi ACCEPTED_TECHNICAL.

### P03-OD-09 — Versioned target master dan activation gate

- **decision_status:** `ACCEPTED_TECHNICAL`
- **production_activation:** `[OPEN_REGULATORY]`.
- **Normative wording:** Target master harus versioned dengan provenance dan validity. Data REFERENCE yang belum tervalidasi tidak diaktifkan sebagai production rules. Used version tetap immutable; perubahan melalui version baru dan explicit selection. Final snapshot mempertahankan target rule identity/version, resolved values, dan context.
- **Repository evidence:** [BR-TARGET-001, BR-AUDIT-001/002, BR-REF-001](business-rules.md); [PakRuleSet](../../app/Models/PakRuleSet.php); [PakRuleSetService](../../app/Domain/Pak/Services/PakRuleSetService.php).
- **Technical consequences:** Tidak menyisipkan target diam-diam ke rule set Phase 02 yang sudah digunakan. Existing first-use/copy-version semantics harus dipertahankan pada desain berikutnya.
- **Explicit non-decisions:** Tidak mengesahkan production target values, validity interpretation target, atau pilihan apakah target memakai rule set conversion yang sama/versi terpisah. OD-11 conversion tidak otomatis menjadi seluruh kontrak target validity.
- **Gate:** Regulatory activation tetap OPEN; technical acceptance bukan izin seeder, konfigurasi, atau deployment production.

### P03-OD-10 — Atomic finalization

- **decision_status:** `ACCEPTED_TECHNICAL`
- **implementation_status:** `[GATED]`.
- **Normative wording:** Arsitektur authoritative finalization melakukan validasi authoritative inputs/coverage/freshness/context, final accumulation, target resolution, determination snapshot, audit, dan lifecycle transition secara atomik. Kegagalan membatalkan seluruh mutation transaksi finalisasi. Missing target rule dan conflicting target rule menahan finalization. Not applicable hanya sah bila dibuktikan context + rule; NULL, "-", missing, conflict, dan not applicable tidak disamakan.
- **Repository evidence:** [BR-AKUM-004, BR-AUDIT-002/003](business-rules.md); [workflow §9/10/20](workflow-pak.md); [TC-PAK-028](test-cases.md).
- **Technical consequences:** Tidak perlu intermediate persisted case status tanpa business need. Existing Phase 02 DRAFT/non-finalized guards tetap menjadi compatibility boundary; public preview/assessment transaction ownership tidak boleh diabaikan.
- **Explicit non-decisions:** Tidak menetapkan exact final status/transition API, minimum final employee completeness, atau recommendation aggregation untuk kombinasi not-applicable outcomes. Tidak mengaktifkan administrative promotion.
- **Gate:** Atomic finalization architecture diterima, tetapi implementation dan authoritative finalization tidak boleh diimplementasikan/diaktifkan melewati business/regulatory prerequisites yang masih terbuka. Seluruh implementation tetap memerlukan otorisasi terpisah.

### P03-OD-11 — Immutable final dan revision history

- **decision_status:** `ACCEPTED_TECHNICAL`
- **open_dependencies:** `[]` pada level keputusan saat ini.
- **Normative wording:** Final result immutable. Correction tidak mengubah atau menghapus final record lama dan harus mempertahankan revision history. Data model mendukung successor/revision provenance walaupun workflow correction penuh dapat dibatasi pada initial release.
- **Repository evidence:** [BR-AKUM-004, BR-AUDIT-002](business-rules.md); [workflow §19](workflow-pak.md); [database pending decisions §40](database-pak.md).
- **Technical consequences:** Desain unique-case accumulation/determination perlu direkonsiliasi dengan versioning sebelum migration; jangan menyalin schema konseptual secara buta.
- **Explicit non-decisions:** Struktur revision bukan approval membuka full correction workflow atau mengoreksi dokumen yang telah ditandatangani. Correction tidak otomatis dipindahkan ke Phase 04.
- **Gate:** Concrete revision model dan correction action contract perlu review/approval terpisah sebelum implementasi.

### P03-OD-12 — Draft dependency/eligibility staleness

- **decision_status:** `ACCEPTED_TECHNICAL`
- **open_dependencies:** `[]` pada level keputusan saat ini.
- **Normative wording:** Draft terikat pada exact source revisions dan dependency/eligibility state yang digunakan saat dibangun. Perubahan dependency atau eligibility memerlukan revalidation/rebuild eksplisit sebelum finalisasi. Final historical determination tidak berubah otomatis.
- **Repository evidence:** [ConversionAssessmentBuilder](../../app/Domain/Pak/Services/ConversionAssessmentBuilder.php), [ConversionReviewService](../../app/Domain/Pak/Services/ConversionReviewService.php), [ConversionRunLifecycle](../../app/Domain/Pak/Services/ConversionRunLifecycle.php); [BR-SKP-008 dan BR-AUDIT-002](business-rules.md).
- **Technical consequences:** Review tidak selalu mengubah angka/dependencies; lifecycle/assessment sequence juga relevan untuk eligibility. Perubahan sumber dapat terjadi tanpa review event, sehingga pemeriksaan tidak hanya event-driven. Successor tidak otomatis ditambahkan ke old contribution.
- **Explicit non-decisions:** Tidak mengotorisasi auto-recalculation, automatic successor, atau annual-late replacement policy. Detail persisted/derived stale representation belum dipilih.
- **Gate:** Dependency/eligibility contract harus didefinisikan tanpa merusak frozen Phase 02 lifecycle dan final snapshots.

### P03-OD-13 — Scoped duplicate rejection

- **decision_status:** `ACCEPTED_TECHNICAL`
- **open_dependencies:** `[]` pada level keputusan saat ini.
- **Normative wording:** Duplicate mutation Phase 03 ditolak secara eksplisit dan dilindungi scoped database uniqueness serta transactional validation. Tidak menjadi idempotent-success tanpa approved replay contract. Keputusan ini tidak mengubah kontrak idempotency Phase 02.
- **Repository evidence:** [OD-08/OD-14 dalam decisions](decisions.md); [ConversionService](../../app/Domain/Pak/Services/ConversionService.php); [conversion run migration](../../database/migrations/2026_10_26_000100_create_pak_conversion_runs.php).
- **Technical consequences:** Source identity menggunakan authoritative references, bukan synthetic stable identifiers. Proven rollback retry berbeda dari replay/uncertain-commit handling.
- **Explicit non-decisions:** Scope uniqueness konkret dan retry policy mutation baru belum dipilih. Tidak membuat global person/source/month uniqueness yang mengarang larangan reuse historis. Existing SKP import idempotency tidak diubah.
- **Gate:** Uniqueness dan transaction contract difreeze pada technical planning sebelum implementation.

### P03-OD-14 — Capability permissions

- **decision_status:** `ACCEPTED_TECHNICAL`
- **open_dependencies:** `[]` pada level keputusan saat ini.
- **Normative wording:** Capability view/manage/calculate/finalize/correction dipisahkan melalui permission dan server-side authorization. Tidak diwajibkan two-person maker-checker tanpa aturan bisnis tersendiri. Satu aktor dapat memiliki beberapa capability sesuai explicit grants.
- **Repository evidence:** [BR-ACTOR-001](business-rules.md); [PakEmployeeAuthorization](../../app/Domain/Pak/Authorization/PakEmployeeAuthorization.php); [PakPermissionSeeder](../../database/seeders/PakPermissionSeeder.php); [internal workspace contract](internal-workspaces.md).
- **Technical consequences:** Active actor, pak.access, complete action permissions dan record ownership diperiksa pada service/query/action. Admin SDM tidak otomatis memperoleh PAK permission; Super Admin behavior tetap explicit/configurable.
- **Explicit non-decisions:** Nama permission dan role-grant matrix belum difreeze. Permission correction tidak mengaktifkan workflow correction. Tidak menambah employee portal.
- **Gate:** Permission/grant contract perlu direview sebelum implementation; seeder production tidak diotorisasi.

### P03-OD-15 — Source-owned authoritative provenance

- **decision_status:** `ACCEPTED_TECHNICAL`
- **open_dependencies:** `[OPEN_BUSINESS]` — minimum provenance/verification evidence.
- **Normative wording:** Provenance/evidence authoritative untuk Integrasi/BASIC melekat pada source record/revision yang menghasilkan angka, beserta metadata verifikasi. File reference saja bukan verifikasi nilai. Generic PakCaseEvidence tetap supporting evidence dan bukan calculation authority.
- **Repository evidence:** [BR-INTEGRASI-002, BR-AKUM-003, BR-AUDIT-003](business-rules.md); [frozen D2 private evidence contract](plans/phase-02d2-private-evidence-design.md).
- **Technical consequences:** Ownership/authorization dan immutable source provenance harus terjaga. Tidak ada auto-link yang mengubah generic attachment menjadi authoritative numeric source.
- **Explicit non-decisions:** Tidak mewajibkan duplikasi file atau universal mandatory upload. Evidence minimum, bentuk verifikasi, dan physical storage/linkage belum dipilih; generic evidence lifecycle tidak diubah.
- **Gate:** Minimum source verification ditetapkan sebelum authoritative consumption terkait; private storage/security boundaries tetap berlaku.

## 7. Target Engine Technical Contract

Bagian teknis diterima melalui P03-OD-07/09, technical portion P03-OD-08, dan arsitektur P03-OD-10:

1. Input memakai explicit historical context: person, reference date, rank/grade, functional level, target rule version; tanggal/sumber personnel belum dipilih.
2. KP dan KJ dievaluasi terpisah terhadap cumulative yang sah; exact calculation dan target provenance dipertahankan.
3. Output membedakan pemenuhan AK, gap/excess, not applicable yang terbukti, missing rule, conflicting rule, dan context yang belum cukup. Exact DTO/enum bukan keputusan dokumen ini.
4. Missing/conflicting target menahan finalization; not applicable bukan false atau target nol.
5. Versioned master dan final snapshots tidak berubah karena current personnel/master berubah.
6. Tidak ada perubahan pangkat/jenjang, administrative approval, SK/TMT, Ukom atau balance-cycle activation.

Kontrak ini bukan pengesahan angka/formula/regulasi production. Technical freeze berbeda dari production activation. Formula gap representation, recommendation aggregation, dan resolver detail masih perlu technical contract dengan dasar yang disetujui; tidak diisi melalui asumsi.

## 8. Target Production Regulatory Activation Gate

**Status: OPEN_REGULATORY. Production activation: NOT AUTHORIZED.**

Angka/formula/applicability production tidak boleh diaktifkan sampai regulatory source, validity, applicability dan basis komponen tervalidasi. Register validasi berikut belum terisi oleh approval ini:

| Bukti yang diperlukan | Status |
|---|---|
| Sumber regulasi/pedoman resmi dan referensi ketentuannya | OPEN_REGULATORY |
| Versi, validity, dan cara menerapkannya pada reference context | OPEN_REGULATORY |
| Target values/formulas dan applicability rank/grade/functional level | OPEN_REGULATORY |
| Basis komponen, termasuk kondisi khusus bila relevan | OPEN_REGULATORY |
| Ketentuan yang membuktikan not applicable | OPEN_REGULATORY |

BR-TARGET-001 tetap REFERENCE. Dokumen ini tidak menyalin tabel tersebut menjadi production master, mengesahkan seed data, atau memutuskan arti tanda "-". Numeric fixtures membuktikan perilaku terhadap input fixture, bukan keabsahan regulasi. Setelah validasi selesai pun deployment/activation membutuhkan otorisasi tersendiri; tidak otomatis terbuka.

## 9. Cross-Decision Invariants

- `people.id` adalah canonical person identity. DUK snapshot bukan identitas jangka panjang; finalized employee data harus tersnapshot dengan provenance.
- Pangkat, golongan ruang, jabatan, jenjang JF, KP dan KJ tetap konsep terpisah. BASIC, Integrasi dan Conversion tidak direklasifikasi diam-diam.
- Exact arithmetic dipertahankan sesuai BR-KONV-003/004; jangan menjumlah display atau membulatkan setiap komponen sebelum total. Existing rational numerator/denominator tidak kehilangan precision karena desain DECIMAL lama.
- Tidak menjumlah run summary bersama seluruh period detail sebagai kontribusi independen. Source containment diperlukan; tanggal overlap saja tidak cukup.
- Historical/final calculation evidence immutable. Perubahan rule/source tidak memperbarui final secara otomatis.
- Authorized mutation, audit dan finalization state harus konsisten/atomik sesuai operation contract; read/preview tidak menjadi approval atau mutation tersembunyi.
- Phase 02 transaction ownership, locking, revision chain, review sequence, first-use locking dan idempotency tidak diubah oleh decision record ini. Perubahan case status/finalized context perlu diperhitungkan pada dependency/fingerprint design, bukan dianggap otomatis perubahan angka historis.
- Permission enforcement bukan navigation-only. Dokumen/evidence privat, payload audit bounded, tanpa full NIP/row/document/private path leakage.
- MariaDB 10.5 compatibility tetap gate verification mendatang. Tidak ada klaim fresh-schema/concurrency test baru PASS.

## 10. Open Business Decisions

| Owner decision | Pertanyaan terbuka / batas |
|---|---|
| P03-OD-03 | Applicability coverage historis; bukti required explicit case range lengkap; hubungan coverage source historis dengan conversion |
| P03-OD-04 | Pemilihan snapshot Integrasi, applicability, cutoff historis dan minimum verification contract |
| P03-OD-06 | Authoritative opening source, cutoff, old/new classification, containment antar sumber dan reuse sumber historis |
| P03-OD-08 | Target reference date dan authoritative historical personnel source |
| P03-OD-15 | Minimum provenance/verification evidence untuk Integrasi/BASIC |

Tidak ada automatic latest selection, current-state fallback, atau default cutoff untuk mengisi gap ini. Accepted no-double-counting invariant tidak menyediakan algoritma bisnis selection yang belum diputuskan.

Pending existing tetap dipertahankan:

- BR-SKP-008 / OD-07 Phase 02: kapan/bagaimana annual-late memerlukan historical revision/replacement masih BUSINESS PENDING. Freshness gate tidak menyelesaikan trigger bisnis ini.
- BR-PERIOD-003: universal rolling 36 bulan belum disahkan; explicit date range tetap.
- BR-APPOINT-008: terminologi Pengangkatan Pertama vs Perpindahan belum diselesaikan; tidak mengaktifkan calculator appointment.
- BR-KJ-005 dan BR-BAL-003 tetap pending dalam boundary Phase 04.

## 11. Open Regulatory Validation

P03-OD-07 memiliki `open_dependencies: [OPEN_REGULATORY]`. P03-OD-09 memiliki `production_activation: [OPEN_REGULATORY]`. Keduanya tidak berubah menjadi regulatory acceptance karena technical decision diterima.

Belum ada pengesahan basis komponen khusus, angka target, formula, applicability, validity interpretation, atau aturan production baru. Regulasi dapat membatasi pilihan bisnis seperti reference context; keputusan bisnis tidak boleh menggantikan validasi sumber resmi.

Sumber/versi yang tervalidasi, ketentuan yang dirujuk, lingkup applicability, dan provenance keputusan validasi perlu dicatat pada checkpoint terpisah sebelum activation gate dapat ditinjau. Dokumen ini tidak mengklaim penelitian/verifikasi regulasi eksternal baru.

## 12. Deferred Scope / Phase 04 Boundary

Phase 04 mencakup workflow administratif KP/KJ, administrative eligibility/approval, Ukom, reuse PAK setelah Ukom sesuai keputusan mendatang, SK/TMT, effective employment changes, dan balance-cycle administrative lifecycle. Prioritas administratif KJ sebelum KP serta larangan reset terlalu dini tetap mengikuti BR-KPKJ-001/002; tidak diimplementasikan oleh Phase 03.

SK date, SK number, dan TMT tetap berbeda. BR-BAL-003 tentang trigger saldo baru tetap pending; tidak diputuskan melalui desain ledger.

Deferred di luar kategori Phase 04:

- OD-08 Phase 02 replay/idempotent-success tetap DEFERRED; bukan prerequisite yang diam-diam diaktifkan oleh duplicate protection Phase 03.
- Full correction workflow belum diotorisasi oleh dukungan revision model; tidak otomatis ditugaskan ke Phase 04.
- Portal/generator dokumen mengikuti phase scope existing; TTE dan automatic numbering bukan blocking dependency Phase 03.
- D1 tetap external input-contract blocker sesuai section 13.

## 13. D1 Blocker

**D1 production workbook adapter: BLOCKED / DEFERRED.**

Dasar: [D1 production adapter acceptance](d1-production-adapter-acceptance.md) dan [decisions.md](decisions.md). Official workbook yang diaudit tidak membawa stable evaluation identifier yang diperlukan existing source contract.

D1 hanya dibuka kembali bila salah satu kondisi terpenuhi:

1. Official export menyediakan stable evaluation identifier.
2. Official API/layanan data resmi dan terdukung tersedia serta menyediakan identifier yang memenuhi existing contract.
3. Identity architecture/contract berubah melalui approved formal architecture/domain decision.

Tidak ada synthetic stable identifier dari row/order, NIP/nama/business-field combinations, filename/batch/import order, generated UUID, predicate, atau content hash. Tidak ada scraping atau unofficial endpoint. Technical ledger identity/fingerprint bukan jalan pintas untuk source evaluation identity.

Checkpoint ini tidak mengubah D1, tidak membuat adapter, dan tidak mengklaim reopen condition terpenuhi.

## 14. Execution Lane Dependencies

Urutan dependency konseptual yang dipertahankan:

```text
Decision gate -> 03A ledger -> 03B Integrasi + accumulation
              -> 03D target engine -> 03C determination
              -> 03E UI / regression / MariaDB / UAT
```

Ini bukan execution plan final, jadwal, atau otorisasi implementation lane. Otorisasi tahap berikutnya hanya planning / technical-contract Phase 03A.

| Lane | Dependency/gate |
|---|---|
| Decision gate | COMPLETE — decision record review/acceptance; open business/regulatory items tetap eksplisit |
| 03A ledger | NEXT — planning / technical-contract only untuk Credit Ledger Foundation; granularity/version/source/uniqueness/precision/auth/audit/concurrency contract harus difreeze dan direview sebelum implementation authorization terpisah |
| 03B Integrasi + accumulation | 03A dan resolution business prerequisites source verification, opening/containment serta coverage terkait |
| 03D target engine | Explicit technical contract; reference context yang belum dipilih tetap open; production activation HOLD sampai regulatory prerequisites tervalidasi |
| 03C determination | 03B/03D dan seluruh business/regulatory prerequisites finalization; P03-OD-10 tetap GATED |
| 03E UI/regression/MariaDB/UAT | Acceptance domain lanes dan gates terkait; tidak boleh menyamakan fixture tests dengan production regulatory approval |

Regulatory target values yang masih OPEN tidak secara dependency menghalangi persiapan technical contract ledger. Hal ini bukan izin coding 03A sekarang. Authorization, audit dan focused verification harus direncanakan pada tiap lane, bukan seluruhnya ditunda ke 03E.

## 15. Remaining Gates

1. **COMPLETE:** Review dan acceptance decision record oleh project owner.
2. **NEXT:** Freeze technical contract Phase 03A — Credit Ledger Foundation, melalui tahap planning dan review. Detail belum dipilih: conversion entry granularity, version/membership, source references, exact-value representation, scoped uniqueness, revision/mutation boundary, permissions, audit dan lock ordering.
3. Implementation authorization terpisah untuk scope yang konkret setelah technical contract direview. Seluruh Phase 03 implementation tetap NOT YET AUTHORIZED.
4. Penyelesaian open business decisions pada section 10 sebelum authoritative behavior terkait.
5. Regulatory validation section 8/11 sebelum production target activation dapat dipertimbangkan.
6. Finalization contract dan semua prerequisites P03-OD-10; tidak ada bypass karena arsitektur atomik sudah diterima.
7. Future executable tests, golden accumulation/determination, regression SDM/Phase 02, MariaDB schema/concurrency gate dan UAT sesuai scope implementasi yang kelak diotorisasi. Dokumen ini tidak menambah/menjalankan tests atau mengklaim hasil PASS baru.
8. Production/deployment approval terpisah; production changes dan migration/seeder tetap NOT AUTHORIZED.

Tidak dibuat `phase-03-accumulation-pak.md` atau execution plan final dalam checkpoint ini. Tidak ada perubahan schema/application behavior atau backward-compatibility impact runtime dari decision record saja.

## 16. Decision History

| Checkpoint | Authority/status | Konsekuensi |
|---|---|---|
| Repository audit Phase 03 pada baseline di section 2 | Analysis: HOLD — OPEN DECISIONS REQUIRED | Menemukan missing contracts; belum ada approval |
| Review P03-OD-01–15 dan enam kandidat technical policies | Analysis: READY FOR MANUAL DECISION APPROVAL | SUPPORTED tetap review status, bukan ACCEPTED |
| MANUAL DECISION APPROVAL — PHASE 03 dalam percakapan project owner | TECHNICAL_DECISIONS APPROVED WITH OPEN DEPENDENCIES | 13 ACCEPTED_TECHNICAL; P03-OD-06/08 OPEN_BUSINESS; regulatory validation OPEN; implementation/production tidak diotorisasi |
| Instruksi pencatatan dan record ini, 29 November 2026 | Documentation-only; satu file diotorisasi | Mencatat approval tanpa menutup open dependencies atau mengotorisasi implementation |
| Manual review and acceptance of Phase 03 Decision Record, 29 November 2026 | ACCEPTED | Phase 03A planning / technical-contract stage authorized. Phase 03 implementation remains NOT YET AUTHORIZED. Regulatory validation remains OPEN. Production activation remains NOT AUTHORIZED. |

Tidak diberikan tanggal/commit approval historis yang tidak tersedia. Tanggal checkpoint pencatatan dan manual acceptance di atas bukan klaim waktu approval regulasi. Perubahan status mendatang harus mempunyai explicit owner approval/provenance dan mempertahankan histori; tidak dilakukan melalui asumsi atau silent rewrite.

**Current checkpoint:**

| Area | Status |
|---|---|
| Decision record | REVIEWED / ACCEPTED |
| Phase 03A | PLANNING / TECHNICAL-CONTRACT — NEXT |
| Phase 03 implementation | NOT YET AUTHORIZED |
| Target regulatory activation | OPEN_REGULATORY |
| Production activation | NOT AUTHORIZED |
