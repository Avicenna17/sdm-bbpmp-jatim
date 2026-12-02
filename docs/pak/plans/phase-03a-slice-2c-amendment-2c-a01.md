# SDM–PAK Phase 03A Slice 2C — Design Amendment 2C-A01: Bounded Dependency Reader

**Status:** OWNER-APPROVED DESIGN DIRECTION — ADDENDUM FOR LOCAL DOCUMENTATION; **NOT IMPLEMENTED / NOT RUNTIME-ACCEPTED**
**Tanggal keputusan:** 2 Desember 2026 (Asia/Jakarta)
**Baseline lokal terakhir dilaporkan:** `feature/pak-phase-03` at `c68d905702fa1b3342bbe6a7990608b304c2a1a1`; working tree clean per PowerShell and Codex reports. Repository live belum diverifikasi oleh penyusun addendum.
**Frozen contract:** `docs/pak/plans/phase-03a-slice-2c-preparation-assessment.md` (SHA256 `d196b0443dc4d7b3858982fbea40a9896c177db7ceeeab80ae086c2d0b1410ca`).
**Parent:** `docs/pak/plans/phase-03a-credit-ledger.md`, tetap authoritative dan tidak berubah.
**Decision authority:** project owner menyetujui rekomendasi *Design Amendment 2C-A01* pada percakapan 2 Desember 2026, setelah preflight Codex berhenti karena risiko N+1 dan kebutuhan helper di luar lima file awal. Persetujuan ini mencakup **perubahan batas desain** untuk helper keenam; tidak otomatis mencakup Git staging/commit, pengujian database persistent/destruktif, atau implementasi source ulang.

## 1. Alasan dan klasifikasi bukti

**Temuan Codex:** `BLOCKED / PREFLIGHT ONLY`; tidak membuat atau mengubah file, tidak menjalankan PHPUnit, tidak menjalankan database, dan belum mengukur jumlah query maupun durasi. Branch, HEAD, SHA256 frozen contract, dan working tree dilaporkan sesuai.

**Bukti source yang telah ditinjau:** `ConversionOrchestrator::build()` melakukan iterasi bulanan dan menggunakan `RuleResolver` untuk predicate serta coefficient. `ConversionPreviewDependencies` melakukan query langsung melalui `ruleSet()`, `predicateRules()` dan `coefficientRules()`. `ConversionAssessmentBuilder::build()` sendiri memanggil orchestrator; strategi Candidate A akan memanggil orchestrator lagi untuk kandidat `UNCHANGED` yang boleh diperbandingkan. Kontrak `ConversionDependencyReader` mewajibkan lookup predicate/coefficient **exact** dengan return `Collection` berisi **maksimal dua baris**; deteksi nol/lebih dari satu tetap semantik resolver yang accepted.

**Kesimpulan desain:** risiko pertumbuhan query per bulan didukung oleh struktur source, tetapi angka “empat lookup per bulan per build”, biaya aktual, atau klaim N+1 yang sudah terbukti merupakan **hipotesis untuk pengujian** dan tidak boleh disebut sebagai hasil pengukuran. Cache berbasis argumen saja dapat tetap bertumbuh ketika banyak kombinasi unik, sehingga addendum menyetujui *bounded bulk-prefetch plus request-local memoization* sebagai pilihan teknis yang harus dibuktikan.

## 2. Keputusan 2C-A01 (additive, tidak mengganti parent)

**APPROVED DESIGN SCOPE:** tambah satu kandidat file khusus Slice 2C.1:

`app/Domain/Pak/Services/LedgerPreparationDependencies.php`

Tanggung jawabnya adalah menyediakan implementasi transaction-neutral dari interface existing `ConversionDependencyReader` (boleh berupa subclass dari `ConversionPreviewDependencies` **hanya jika** method signatures, query semantics, dan subclass behavior kompatibel pada source aktif). Ia **bukan** reader yang mengganti resolver domain, bukan writer, dan bukan transaction coordinator.

Aturan wajib:

1. Hanya dipakai dalam satu pemanggilan `prepare()` yang sudah authorized, pada satu koneksi/snapshot transaksi yang dimiliki service. Instance yang **sama** harus dipakai oleh `ConversionAssessmentBuilder` dan conditional detailed `ConversionOrchestrator` Candidate A. Tidak ada cache lintas request, transaksi, actor, case, ataupun aplikasi/container singleton.
2. Pembacaan `ruleSet`/predicate/coefficient harus menghormati exact `pak_rule_set_id` dan exact lookup key (`predicate_code` atau `functional_level_id`), tanpa fallback ke master lain atau `first()/latest()` yang menyamarkan ambiguitas.
3. Gunakan *bounded bulk-prefetch* atas kumpulan rule yang relevan dalam snapshot yang sama dan representasi lookup in-memory untuk panggilan bulanan. Kumpulan key dan strategi materialisasi mesti ditentukan **tanpa mengeksekusi SQL per bulan/per period**. Jika prefetch seluruh child rule set diperlukan, pastikan batas jumlah/ukuran aman dan relevansi cakupannya teruji; jangan mengasumsikan semua rule set kecil.
4. Tetap kembalikan tipe `Illuminate\Database\Eloquent\Collection` yang sesuai dan maksimal dua row untuk `predicateRules()` / `coefficientRules()`. Hasil kosong tetap kosong, dan banyak kandidat tetap memungkinkan resolver existing mendeteksi duplicate/integrity error. Jangan mengubah nilai field, casts, urutan source-selection, fingerprint manifest, exception class/code, maupun privacy boundary.
5. Prefetch tidak boleh mengubah waktu/urutan kegagalan yang secara material terlihat; terutama jika coverage/rule set tidak layak, jangan menyebabkan error baru akibat data child yang seharusnya belum dievaluasi. Bila kesetaraan failure precedence tidak dapat dibuktikan, **HOLD**.
6. Tidak ada `FOR UPDATE`, shared/advisory/table lock, mutation, audit, first-use/review write, perubahan isolation, transaksi sendiri, atau cache global. Semua data masih dibaca dari default Laravel connection dalam owned top-level transaction sesuai frozen §7–8.
7. Perlakuan missing/duplicate rule, source `REQUIRES_REVIEW`/`SUPERSEDED`, `CHANGED`, recognized `UNASSESSABLE`, serta persisted corruption tetap sesuai frozen §4 dan accepted Phase 02. Optimization tidak boleh menyulap kegagalan menjadi nilai nol atau advisory false.

**Tidak menyetujui Candidate B.** Jika helper ini tidak dapat memenuhi kontrak exact/biaya/precedence, hentikan implementasi dan ajukan amendment terpisah; jangan mengubah `ConversionAssessmentBuilder`, `ConversionOrchestrator`, `RuleResolver`, `ConversionPreviewDependencies` ataupun resolver Phase 02 yang accepted.

## 3. Exact Slice 2C.1 implementation allowlist setelah amendment

Hanya enam **new files** berikut menjadi kandidat implementasi lokal terpisah. Tidak mengubah lima file lain yang sudah ditentukan:

```text
app/Domain/Pak/DTOs/LedgerPostingPreparationRequest.php
app/Domain/Pak/DTOs/LedgerPostingPreparationResult.php
app/Domain/Pak/Services/LedgerPostingPreparationService.php
app/Domain/Pak/Rules/LedgerSourceIntegrityEvaluator.php
app/Domain/Pak/Services/LedgerPreparationDependencies.php
tests/Feature/Pak/LedgerPostingPreparationTest.php
```

Semua nama file harus sama persis.

Dilarang mengubah: parent/frozen technical contract existing; source Phase 02 atau Slice 2B; migrations/model/schema; permission seeders; route/UI; writer; audit; test harness/config MariaDB; `AGENTS.md`; file tambahan lainnya. Slice 2C.2 tetap tidak diotorisasi. Perubahan pada addendum setelah direkam memerlukan review tersendiri.

## 4. Acceptance proof yang tidak boleh dihilangkan

| Gate | Evidence executable yang diperlukan |
|---|---|
| Baseline/scope | Exact branch, HEAD, frozen hash; file baru hanya enam allowlist; tidak ada perubahan file existing |
| Rule lookup parity | Existing reader vs helper pada zero/one/duplicate predicate dan coefficient, beda rule set, urutan/trace yang diterima resolver, missing rule/level; hasil dan exception sama |
| Cost scaling | Fixture valid dengan rentang 1, 6, 12, 24 bulan, termasuk banyak predicate code/functional level unik. Pisahkan hitungan query rule vs total query; tidak ada pertumbuhan rule SQL sebanding dengan bulan/period/combinations yang ditemui ketika data sudah diprefetch |
| Double build | Satu instance reader dan snapshot bersama; builder + conditional orchestrator menghasilkan fingerprints, accepted issues, exact amount, line/manifest/provenance yang konsisten; bandingkan seluruh saved run dan period projection |
| Failure precedence | PREVIEW valid, REQUIRES_REVIEW valid, superseded, CHANGED, UNASSESSABLE recognized, invalid rule set, duplicate rule, corrupted persisted source/ledger dan unknown exception tidak berubah klasifikasinya |
| Transaction/read-only | Outer Laravel/raw PDO tx rejected and preserved; owned cleanup; one default connection, MariaDB RR; no DB writes, locks, cache cross-request or audit events |
| Regression | Focused Slice 2C.1 dan relevant accepted Phase 02/2B tests tanpa pengubahan accepted tests |
| Databases | Focused **SQLite `:memory:`** di environment terbukti aman; selanjutnya **separate explicitly guarded disposable MariaDB 10.5**, bukan DB aplikasi/QA/production |

Catat **jumlah query**, *query type/category*, dan durasi untuk pembanding reader existing versus helper (termasuk double-build) pada fixture yang sama. Tidak ada ambang angka performa yang diklaim sudah disetujui atau PASS. Reviewer harus mengevaluasi metrik nyata sebelum Slice 2C.1 acceptance. Wajib laporkan skipped critical cases (target = nol), tests failures, database actual identity/version. Jangan melemahkan tes untuk mendapatkan PASS.

## 5. Authorization dan urutan eksekusi

| Aktivitas | Status |
|---|---|
| Owner approval arah desain 2C-A01 / file keenam | **APPROVED** pada percakapan; perlu dicatat sebagai dokumen lokal |
| Pembuatan addendum di luar repo | Diizinkan oleh persetujuan review desain; dokumen ini bukti penyusunan, belum repo state |
| Penyalinan ke repository | Dapat dilakukan setelah preflight path/hash dan one-file diff; jangan stage/commit secara otomatis |
| Commit dokumentasi | **Separate explicit authorization required** |
| Codex implementasi ulang enam file | **HOLD sampai amendment ada di repo dan scope implementasi enam-file dikonfirmasi** |
| SQLite focused tests | Setelah implementasi dan verifikasi SQLite in-memory terisolasi |
| Disposable MariaDB destructive acceptance | **Separate safety/DB authorization required** |
| Slice 2C.2, Git push/merge, deployment, production | **HOLD** |

Urutan disarankan: owner review dokumen addendum ini -> verify repo baseline `c68d905...`, clean dan frozen checksum -> copy **tepat satu** Markdown addendum -> verify source/destination SHA256 dan untracked-only Git scope -> approval terpisah untuk commit dokumentasi lokal -> baru sesuaikan prompt Codex menjadi **enam-file scoped implementation** setelah izin implementasi ditegaskan. Tidak perlu mengulang source ZIP audit hanya untuk menempatkan addendum.

**HOLD condition:** review source aktual atau pengukuran menemukan bahwa helper baru tidak dapat mempertahankan kontrak lookup, menyebabkan per-month/per-period queries, mengganti fingerprint/semantik, atau membutuhkan modifikasi existing source. Report finding dengan evidence, jangan melanjutkan secara asumtif.
