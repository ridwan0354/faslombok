<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\JudgeController;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\TeacherPortalController;
use Illuminate\Support\Facades\Route;

// Public Routes
Route::get('/', [PublicController::class, 'index'])->name('home');
Route::get('/pengumuman', [PublicController::class, 'pengumuman'])->name('pengumuman');
Route::get('/pengumuman/{competition}', [PublicController::class, 'hasilDetail'])->name('pengumuman.detail');
Route::get('/juara-umum', [PublicController::class, 'juaraUmum'])->name('juara-umum');

// Authentication
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/akses-juri/{judge}', [AuthController::class, 'magicJudgeLogin'])->name('judge.magic-login');

// Teacher Portal (TPQ / Kelompok scoped via secret token)
Route::prefix('akses-guru/{token}')->name('teacher.')->group(function () {
    Route::get('/', [TeacherPortalController::class, 'index'])->name('portal');
    Route::get('/thumbnail.png', [TeacherPortalController::class, 'thumbnail'])->name('thumbnail');
    Route::get('/id-card', [TeacherPortalController::class, 'idCards'])->name('id-cards');
    Route::get('/id-card/pdf', [TeacherPortalController::class, 'idCardsPdf'])->name('id-cards.pdf');
    Route::post('/peserta', [TeacherPortalController::class, 'storeParticipant'])->name('participants.store');
    Route::put('/peserta/{participant}', [TeacherPortalController::class, 'updateParticipant'])->name('participants.update');
});

// Judge Portal (Mobile-First)
Route::prefix('juri')->name('judge.')->middleware(['judge'])->group(function () {
    Route::get('/', [JudgeController::class, 'dashboard'])->name('dashboard');
    Route::get('/scan', [JudgeController::class, 'scanner'])->name('scanner');
    Route::post('/resolve-qr', [JudgeController::class, 'resolveQr'])->name('resolve-qr');
    Route::get('/lomba/{competition}', [JudgeController::class, 'competitionEntries'])->name('competition.entries');
    Route::get('/nilai/{entry}', [JudgeController::class, 'scoringForm'])->name('scoring.form');
    Route::post('/nilai/{entry}', [JudgeController::class, 'submitScore'])->name('scoring.submit');
});

// Master Admin Portal
Route::prefix('master')->name('master.')->middleware(['master'])->group(function () {
    Route::get('/', [MasterController::class, 'dashboard'])->name('dashboard');

    // Competitions & Rubrics
    Route::get('/lomba', [MasterController::class, 'competitions'])->name('competitions');
    Route::post('/lomba', [MasterController::class, 'storeCompetition'])->name('competitions.store');
    Route::put('/lomba/{competition}', [MasterController::class, 'updateCompetition'])->name('competitions.update');
    Route::delete('/lomba/{competition}', [MasterController::class, 'destroyCompetition'])->name('competitions.destroy');
    Route::get('/lomba/{competition}', [MasterController::class, 'competitionDetail'])->name('competitions.detail');
    Route::post('/lomba/{competition}/peserta/{entry}/tie-breaker', [MasterController::class, 'updateEntryTieBreaker'])->name('competitions.entries.tie-breaker');
    Route::delete('/lomba/{competition}/peserta/{entry}', [MasterController::class, 'destroyEntry'])->name('competitions.entries.destroy');
    Route::post('/lomba/{competition}/rubrik', [MasterController::class, 'updateRubricCriteria'])->name('competitions.rubric.update');
    Route::post('/lomba/{competition}/lock', [MasterController::class, 'toggleLock'])->name('competitions.lock');
    Route::post('/lomba/{competition}/publish', [MasterController::class, 'publish'])->name('competitions.publish');

    // Participants & Teams
    Route::get('/peserta', [MasterController::class, 'participants'])->name('participants');
    Route::get('/peserta/export', [MasterController::class, 'exportParticipantsPdf'])->name('participants.export');
    Route::post('/peserta', [MasterController::class, 'storeParticipant'])->name('participants.store');
    Route::put('/peserta/{participant}', [MasterController::class, 'updateParticipant'])->name('participants.update');
    Route::post('/peserta/{participant}/toggle-eligibility', [MasterController::class, 'toggleParticipantEligibility'])->name('participants.toggle-eligibility');
    Route::delete('/peserta/{participant}', [MasterController::class, 'destroyParticipant'])->name('participants.destroy');
    Route::post('/peserta/import', [MasterController::class, 'importParticipants'])->name('participants.import');
    Route::get('/cetak-qr', [MasterController::class, 'printQr'])->name('print.qr');
    Route::get('/cetak-qr/pdf', [MasterController::class, 'printQrPdf'])->name('print.qr.pdf');

    // Groups / Kelompok / TPQ
    Route::post('/kelompok', [MasterController::class, 'storeGroup'])->name('groups.store');
    Route::put('/kelompok/{group}', [MasterController::class, 'updateGroup'])->name('groups.update');
    Route::post('/kelompok/{group}/toggle-teacher-edit', [MasterController::class, 'toggleGroupTeacherEdit'])->name('groups.toggle-teacher-edit');
    Route::delete('/kelompok/{group}', [MasterController::class, 'destroyGroup'])->name('groups.destroy');

    // Grade Levels / Tingkat Kelas
    Route::post('/tingkat-kelas', [MasterController::class, 'storeGradeLevel'])->name('grade-levels.store');
    Route::put('/tingkat-kelas/{gradeLevel}', [MasterController::class, 'updateGradeLevel'])->name('grade-levels.update');
    Route::delete('/tingkat-kelas/{gradeLevel}', [MasterController::class, 'destroyGradeLevel'])->name('grade-levels.destroy');

    // Judges & Permissions
    Route::get('/juri', [MasterController::class, 'judges'])->name('judges');
    Route::post('/juri', [MasterController::class, 'storeJudge'])->name('judges.store');
    Route::put('/juri/{judge}', [MasterController::class, 'updateJudge'])->name('judges.update');
    Route::delete('/juri/{judge}', [MasterController::class, 'destroyJudge'])->name('judges.destroy');
    Route::post('/juri/assign', [MasterController::class, 'assignJudge'])->name('judges.assign');
    Route::delete('/juri/assign/{assignment}', [MasterController::class, 'revokeJudgeAssignment'])->name('judges.assign.revoke');

    // Queue & Real-time Calling
    Route::get('/antrean', [MasterController::class, 'queue'])->name('queue');
    Route::post('/antrean/{entry}/status', [MasterController::class, 'updateQueueStatus'])->name('queue.status');

    // Scores Monitoring Matrix & Audit
    Route::get('/monitoring-nilai', [MasterController::class, 'scoresMonitoring'])->name('scores');

    // Reports & CSV Exports
    Route::get('/laporan', [MasterController::class, 'reports'])->name('reports');
    Route::get('/laporan/export-csv/{competition}', [MasterController::class, 'exportCompetitionCsv'])->name('reports.export.csv');

    // Certificates / Piagam Penghargaan
    Route::get('/sertifikat', [MasterController::class, 'certificates'])->name('certificates');
    Route::post('/sertifikat/template', [MasterController::class, 'saveCertificateTemplate'])->name('certificates.template.save');
    Route::post('/sertifikat/upload-background', [MasterController::class, 'uploadCertificateBackground'])->name('certificates.upload.background');
    Route::post('/sertifikat/reset-template', [MasterController::class, 'resetCertificateTemplate'])->name('certificates.template.reset');
    Route::get('/sertifikat/cetak', [MasterController::class, 'printCertificates'])->name('certificates.print');
});
