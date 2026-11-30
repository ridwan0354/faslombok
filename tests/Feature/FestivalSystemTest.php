<?php

namespace Tests\Feature;

use App\Models\Competition;
use App\Models\Entry;
use App\Models\Event;
use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\JudgeAssignment;
use App\Models\Participant;
use App\Models\Rubric;
use App\Models\Team;
use App\Models\User;
use App\Services\ImportExportService;
use App\Services\QrService;
use App\Services\RankingService;
use App\Services\ScoringService;
use Database\Seeders\FestivalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FestivalSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(FestivalSeeder::class);
    }

    /**
     * UAT 1: Juri dengan izin Adzan memindai QR peserta Adzan => dapat form Adzan saja.
     */
    public function test_judge_with_adzan_permission_can_scan_and_resolve_adzan_entry(): void
    {
        $judgeAdzan = User::where('phone', '081907661460')->first(); // Bp. Munirullah (Sandik)
        $adzanComp = Competition::where('name', 'Adzan (Kls 1–6)')->first();

        // Peserta Adzan: Muhammad Alfatih
        $participant = Participant::where('name', 'Muhammad Alfatih')->first();
        $qrToken = app(QrService::class)->getOrCreateForParticipant($participant);

        $response = $this->actingAs($judgeAdzan)
            ->postJson(route('judge.resolve-qr'), [
                'token' => $qrToken->token_plain,
            ]);

        $response->assertStatus(200);
        $data = $response->json();

        $this->assertEquals('success', $data['status']);
        $this->assertEquals('Muhammad Alfatih', $data['entity']['name']);
        $this->assertNotEmpty($data['entries']);

        $compNames = collect($data['entries'])->pluck('competition_name')->toArray();
        $this->assertContains('Adzan (Kls 1–6)', $compNames);
    }

    /**
     * UAT 2: Juri Adzan memindai QR peserta yang hanya ikut Kaligrafi => tidak bisa menilai & tidak bocor data sensitif.
     */
    public function test_judge_adzan_scanning_participant_who_only_joined_kaligrafi_is_safely_rejected(): void
    {
        $judgeAdzan = User::where('phone', '081907661460')->first();

        // Alesha Azzahra Alfathunnisa only joined Kaligrafi
        $participant = Participant::where('name', 'Alesha Azzahra Alfathunnisa')->first();
        $qrToken = app(QrService::class)->getOrCreateForParticipant($participant);

        $response = $this->actingAs($judgeAdzan)
            ->postJson(route('judge.resolve-qr'), [
                'token' => $qrToken->token_plain,
            ]);

        $response->assertStatus(200);
        $data = $response->json();

        $this->assertEquals('unauthorized', $data['status']);
        $this->assertNull($data['entity']); // Privacy isolation: no participant data leaked
        $this->assertEmpty($data['entries']);
    }

    /**
     * UAT 3: Peserta ikut Adzan dan Da'i Cilik => QR sama; juri hanya melihat lomba yang ditugaskan.
     */
    public function test_participant_in_multiple_competitions_only_exposes_authorized_competitions_to_judge(): void
    {
        $judgeAdzan = User::where('phone', '081907661460')->first();
        $daiComp = Competition::where('name', "Da'i Cilik (Kls 1–6)")->first();

        // Add Da'i Cilik entry to Muhammad Alfatih
        $participant = Participant::where('name', 'Muhammad Alfatih')->first();
        Entry::create([
            'event_id' => $participant->event_id,
            'competition_id' => $daiComp->id,
            'participant_id' => $participant->id,
            'queue_number' => 99,
            'status' => 'registered',
        ]);
        $qrToken = app(QrService::class)->getOrCreateForParticipant($participant);

        $response = $this->actingAs($judgeAdzan)
            ->postJson(route('judge.resolve-qr'), [
                'token' => $qrToken->token_plain,
            ]);

        $response->assertStatus(200);
        $data = $response->json();

        $this->assertEquals('success', $data['status']);
        $compNames = collect($data['entries'])->pluck('competition_name')->toArray();

        $this->assertContains('Adzan (Kls 1–6)', $compNames);
        $this->assertNotContains("Da'i Cilik (Kls 1–6)", $compNames);
    }

    /**
     * UAT 4: Juri akses view-only => endpoint score/write ditolak.
     */
    public function test_view_only_judge_cannot_submit_score(): void
    {
        $judgeAdzan = User::where('phone', '081907661460')->first();
        $adzanComp = Competition::where('name', 'Adzan (Kls 1–6)')->first();

        $assignment = JudgeAssignment::where('user_id', $judgeAdzan->id)
            ->where('competition_id', $adzanComp->id)
            ->first();
        $assignment->update(['can_score' => false]);

        $entry = Entry::where('competition_id', $adzanComp->id)->first();

        $response = $this->actingAs($judgeAdzan)
            ->post(route('judge.scoring.submit', $entry->id), [
                'scores' => [],
            ]);

        $response->assertStatus(403);
    }

    /**
     * UAT 5: Rubrik dengan bobot tidak 100% (misal 95%) ditolak oleh sistem.
     */
    public function test_rubric_with_invalid_weight_is_rejected(): void
    {
        $master = User::where('role', 'master')->first();
        $adzanComp = Competition::where('name', 'Adzan (Kls 1–6)')->first();

        $response = $this->actingAs($master)
            ->post(route('master.competitions.rubric.update', $adzanComp->id), [
                'criteria' => [
                    ['title' => 'Kriteria A', 'weight_pct' => 50],
                    ['title' => 'Kriteria B', 'weight_pct' => 45], // total 95%
                ],
            ]);

        $response->assertSessionHas('error');
    }

    /**
     * UAT 6: Tiga juri menilai peserta yang sama => masing-masing tersimpan independen (termasuk nilai manual 50-100); nilai akhir terakumulasi.
     */
    public function test_two_judges_score_same_entry_independently_and_aggregate(): void
    {
        $judge1 = User::where('phone', '081907661460')->first();
        $judge2 = User::where('phone', '085339426164')->first();
        $judge3 = User::where('phone', '087865159300')->first();
        $adzanComp = Competition::where('name', 'Adzan (Kls 1–6)')->first();
        $entry = Entry::where('competition_id', $adzanComp->id)->first();

        $rubric = $adzanComp->activeRubric;
        $criteria = $rubric->criteria;
        $ratingSangatBaik = $rubric->ratingOptions->firstWhere('label', 'Sangat Baik'); // 100
        $ratingCukup = $rubric->ratingOptions->firstWhere('label', 'Cukup'); // 70

        $scoringService = app(ScoringService::class);
        $as1 = JudgeAssignment::where('user_id', $judge1->id)->where('competition_id', $adzanComp->id)->first();
        $as2 = JudgeAssignment::where('user_id', $judge2->id)->where('competition_id', $adzanComp->id)->first();
        $as3 = JudgeAssignment::where('user_id', $judge3->id)->where('competition_id', $adzanComp->id)->first();

        // Juri 1 gives all Sangat Baik (100) -> 100
        $scores1 = [];
        foreach ($criteria as $c) {
            $scores1[$c->id] = ['rating_option_id' => $ratingSangatBaik->id];
        }
        $sub1 = $scoringService->submitScore($entry, $as1, $scores1, 'Penilaian Juri 1', $judge1);
        $this->assertEquals(100.0, (float) $sub1->score_total);

        // Before all 3 judges submit -> incomplete
        $finalStatus1 = $scoringService->getFinalScore($entry);
        $this->assertFalse($finalStatus1['is_complete']);
        $this->assertEquals(3, $finalStatus1['required_judges']);
        $this->assertEquals(1, $finalStatus1['submitted_judges']);

        // Juri 2 gives all Cukup (70) -> 70
        $scores2 = [];
        foreach ($criteria as $c) {
            $scores2[$c->id] = ['rating_option_id' => $ratingCukup->id];
        }
        $sub2 = $scoringService->submitScore($entry, $as2, $scores2, 'Penilaian Juri 2', $judge2);
        $this->assertEquals(70.0, (float) $sub2->score_total);

        // Juri 3 inputs exact numeric value 88 (50-100 range) -> 88
        $scores3 = [];
        foreach ($criteria as $c) {
            $scores3[$c->id] = ['rating_option_id' => '', 'numeric_value' => 88];
        }
        $sub3 = $scoringService->submitScore($entry, $as3, $scores3, 'Penilaian Juri 3', $judge3);
        $this->assertEquals(88.0, (float) $sub3->score_total);

        // All 3 required judges done -> 100 + 70 + 88 = 258
        $finalStatus3 = $scoringService->getFinalScore($entry);
        $this->assertTrue($finalStatus3['is_complete']);
        $this->assertEquals(3, $finalStatus3['submitted_judges']);
        $this->assertEquals(258.0, (float) $finalStatus3['final_score']);
    }

    /**
     * UAT 7: Perubahan nilai sebelum lock terekam; setelah lock ditolak hingga Master membuka.
     */
    public function test_score_updates_locked_when_competition_is_locked(): void
    {
        $judgeAdzan = User::where('phone', '081907661460')->first();
        $adzanComp = Competition::where('name', 'Adzan (Kls 1–6)')->first();
        $entry = Entry::where('competition_id', $adzanComp->id)->first();

        $adzanComp->update(['is_locked' => true, 'locked_at' => now()]);

        $response = $this->actingAs($judgeAdzan)
            ->post(route('judge.scoring.submit', $entry->id), [
                'scores' => [],
            ]);

        $response->assertSessionHas('error');
    }

    /**
     * UAT 8: QR beregu (jika Master membuat lomba tim baru) memunculkan identitas tim.
     */
    public function test_team_qr_resolves_team_entry(): void
    {
        $event = Event::first();
        $group = \App\Models\Group::first();
        $judgeAdzan = User::where('phone', '081907661460')->first();

        $teamComp = Competition::create([
            'event_id' => $event->id,
            'name' => 'Lomba Tim Khusus Uji Coba',
            'format' => 'team',
            'eligibility_rule' => 'Kelas 1–6',
            'status' => 'ready',
        ]);

        JudgeAssignment::create([
            'event_id' => $event->id,
            'user_id' => $judgeAdzan->id,
            'competition_id' => $teamComp->id,
            'can_score' => true,
            'active' => true,
            'required_for_completion' => true,
        ]);

        $team = Team::create([
            'event_id' => $event->id,
            'competition_id' => $teamComp->id,
            'group_id' => $group->id,
            'team_code' => 'TIM-TEST-01',
            'name' => 'Tim Uji Coba QR',
        ]);

        Entry::create([
            'event_id' => $event->id,
            'competition_id' => $teamComp->id,
            'team_id' => $team->id,
            'queue_number' => 1,
            'status' => 'registered',
        ]);

        $qrToken = app(QrService::class)->getOrCreateForTeam($team);

        $response = $this->actingAs($judgeAdzan)
            ->postJson(route('judge.resolve-qr'), [
                'token' => $qrToken->token_plain,
            ]);

        $response->assertStatus(200);
        $data = $response->json();

        $this->assertEquals('success', $data['status']);
        $this->assertEquals('team', $data['entity_type']);
        $this->assertEquals('Tim Uji Coba QR', $data['entity']['name']);
    }

    /**
     * UAT 9: Hasil publik belum tampil sebelum publish; setelah publish muncul.
     */
    public function test_public_results_only_available_after_publish(): void
    {
        $adzanComp = Competition::where('name', 'Adzan (Kls 1–6)')->first();
        $master = User::where('role', 'master')->first();

        $resBefore = $this->get(route('pengumuman.detail', $adzanComp->id));
        $resBefore->assertStatus(404);

        app(RankingService::class)->publish($adzanComp, $master);

        $resAfter = $this->get(route('pengumuman.detail', $adzanComp->id));
        $resAfter->assertStatus(200);
        $resAfter->assertSee($adzanComp->name);
    }

    /**
     * UAT 10: Impor CSV peserta berhasil membuat peserta dan QR token otomatis.
     */
    public function test_csv_import_creates_participants_and_qr(): void
    {
        $event = Event::first();
        $importService = app(ImportExportService::class);

        $csvContent = "nama,kelompok,kelas,jenis_kelamin,lomba\n"
                    . "Zaidan Al-Ayyubi,Cakra,KELAS_5,L,Adzan (Kls 1–6)\n"
                    . "Maryam Sholihah,Perumnas,KELAS_3,P,Baca Tilawati Jilid 4–6 (Kls 3–4)\n";

        $rows = $importService->parseCsv($csvContent);
        $result = $importService->importParticipants($event, $rows);

        $this->assertTrue($result['success']);
        $this->assertEquals(2, $result['created']);

        $zaidan = Participant::where('name', 'Zaidan Al-Ayyubi')->first();
        $this->assertNotNull($zaidan);
        $this->assertEquals('TPQ Nasrullah', $zaidan->group->name);
        $this->assertNotNull($zaidan->qrToken);
        $this->assertNotEmpty($zaidan->entries);
    }

    /**
     * Test Master can access and render print QR badges page without error
     */
    public function test_master_can_access_print_qr_badges(): void
    {
        $master = User::where('role', 'master')->first();

        $response = $this->actingAs($master)
            ->get(route('master.print.qr'));

        $response->assertStatus(200);
        $response->assertSee('Cetak Kartu & Badge QR Peserta');
        $response->assertSee('nametag-peserta-bg.jpg');
        $response->assertSee('--card-w: 95mm;', false);
        $response->assertSee('--card-h: 65mm;', false);
        $response->assertSee('<svg', false);
    }

    /**
     * Test Master participants page alerts on grade/competition mismatch and exports PDF with eligibility details
     */
    public function test_master_participants_eligibility_alert_and_pdf_export(): void
    {
        $master = User::where('role', 'master')->first();

        $page = $this->actingAs($master)->get(route('master.participants'));
        $page->assertStatus(200);
        $page->assertSee('Peserta Tidak Sesuai Tingkat Kelas Lomba');
        $page->assertSee('Lintang Zanzabila');
        $page->assertSee('(Cakranegara)');
        $page->assertSee('(Sandik)');
        $page->assertSee('Download Data (PDF)');

        // Upward competitions pass (Aslam TK B in Kls 1-2, Azka PAUD in TK A&B), downward stays flagged (Lintang Kls 4 in Mewarnai)
        $filtered = $this->actingAs($master)->get(route('master.participants', ['eligibility' => 'mismatch']));
        $filtered->assertStatus(200);
        $filtered->assertSee('Tidak Sesuai');
        $filtered->assertSee('Lintang Zanzabila');
        $filtered->assertDontSee('Aslam Athabarani');
        $filtered->assertDontSee('Azka Maudya Qolbi');

        $pdfResponse = $this->actingAs($master)->get(route('master.participants.export'));
        $pdfResponse->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());

        $groupedPdf = $this->actingAs($master)->get(route('master.participants.export', ['group_by_tpq' => 1]));
        $groupedPdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $groupedPdf->headers->get('content-type'));
        $this->assertStringContainsString('Data_Peserta_Semua_TPQ_dan_Kelompok.pdf', (string) $groupedPdf->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', $groupedPdf->getContent());

        $prayaGroup = Group::where('code', 'PRY')->first();
        $prayaPdf = $this->actingAs($master)->get(route('master.participants.export', ['group_id' => $prayaGroup->id, 'eligibility' => 'mismatch']));
        $prayaPdf->assertStatus(200);
        $this->assertStringContainsString('Data_Peserta_Tidak_Sesuai_TPQ_Waker_Cahaya_Insani_(Praya).pdf', (string) $prayaPdf->headers->get('content-disposition'));

        $emptyPage = $this->actingAs($master)->get(route('master.participants', ['eligibility' => 'empty']));
        $emptyPage->assertStatus(200);
        $emptyPage->assertSee('Zidan Raziq Athazaky');
        $emptyPage->assertSee('Belum Ada Lomba');

        // Master can override/approve special-case downward participant ("Loloskan") & undo ("Batal Lolos")
        $atta = Participant::where('participant_code', 'FAS-2026-0168')->first();
        $this->assertNotNull($atta);

        $this->actingAs($master)
            ->post(route('master.participants.toggle-eligibility', $atta->id))
            ->assertRedirect();

        $atta->refresh();
        $this->assertTrue($atta->eligibility_override);

        $afterOverride = $this->actingAs($master)->get(route('master.participants', ['search' => 'atta']));
        $afterOverride->assertStatus(200);
        $afterOverride->assertSee('Lolos (Izin Khusus)');
        $afterOverride->assertSee('Batal Lolos');

        $mismatchAfter = $this->actingAs($master)->get(route('master.participants', ['eligibility' => 'mismatch']));
        $mismatchAfter->assertDontSee('Mohammad Atta Faris Hidayatullah');

        // Toggle back restores mismatch status
        $this->actingAs($master)
            ->post(route('master.participants.toggle-eligibility', $atta->id))
            ->assertRedirect();
        $this->assertFalse($atta->fresh()->eligibility_override);
    }

    /**
     * Test print QR badges supports filtering by group and selecting name tag size preset
     */
    public function test_master_can_filter_print_qr_badges_by_group_and_size(): void
    {
        $master = User::where('role', 'master')->first();
        $event = Event::first();
        $groups = Group::where('event_id', $event->id)->take(2)->get();
        $groupA = $groups[0];
        $groupB = $groups[1];

        $participantA = Participant::where('group_id', $groupA->id)->first();
        $participantB = Participant::where('group_id', $groupB->id)->first();
        $comp = Competition::first();

        $teamA = Team::create([
            'event_id' => $event->id,
            'competition_id' => $comp->id,
            'group_id' => $groupA->id,
            'team_code' => 'TIM-A-01',
            'name' => 'Regu Khusus Grup A',
        ]);
        $teamB = Team::create([
            'event_id' => $event->id,
            'competition_id' => $comp->id,
            'group_id' => $groupB->id,
            'team_code' => 'TIM-B-01',
            'name' => 'Regu Khusus Grup B',
        ]);

        $response = $this->actingAs($master)
            ->get(route('master.print.qr', [
                'group_id' => $groupA->id,
                'size' => '95x60',
            ]));

        $response->assertStatus(200);
        $response->assertSee('--card-w: 95mm;', false);
        $response->assertSee('--card-h: 60mm;', false);
        $response->assertSee($participantA->participant_code);
        $response->assertSee($teamA->team_code);
        $response->assertDontSee($participantB->participant_code);
        $response->assertDontSee($teamB->team_code);
    }

    /**
     * Test Master can edit participant data
     */
    public function test_master_can_update_participant(): void
    {
        $master = User::where('role', 'master')->first();
        $participant = Participant::where('name', 'Muhammad Alfatih')->first();
        $group = $participant->group;

        $response = $this->actingAs($master)
            ->put(route('master.participants.update', $participant->id), [
                'name' => 'Muhammad Alfatih (Updated)',
                'group_id' => $group->id,
                'gender' => 'L',
                'active' => 1,
            ]);

        $response->assertRedirect(route('master.participants'));
        $this->assertDatabaseHas('participants', [
            'id' => $participant->id,
            'name' => 'Muhammad Alfatih (Updated)',
        ]);
    }

    /**
     * Test Master can view score monitoring with criteria details
     */
    public function test_master_can_view_scores_monitoring_with_criteria_breakdown(): void
    {
        $master = User::where('role', 'master')->first();
        $kaligrafi = Competition::where('name', 'Kaligrafi Alhamdulillah (Kls 1–6)')->first();

        $response = $this->actingAs($master)
            ->get(route('master.scores', ['competition_id' => $kaligrafi->id]));

        $response->assertStatus(200);
        $response->assertSee('Kriteria Penilaian: Kaligrafi Alhamdulillah (Kls 1–6)');
        $response->assertSee('Kesesuaian Tema');
        $response->assertSee('Kreativitas');
    }

    /**
     * Test Master can create, update, and delete Kelompok / TPQ
     */
    public function test_master_can_manage_group(): void
    {
        $master = User::where('role', 'master')->first();

        // 1. Create group
        $response = $this->actingAs($master)
            ->post(route('master.groups.store'), [
                'name' => 'TPQ An-Nur Selaparang',
                'code' => 'TPQ-ANNUR',
            ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('groups', [
            'name' => 'TPQ An-Nur Selaparang',
            'code' => 'TPQ-ANNUR',
        ]);

        $group = \App\Models\Group::where('name', 'TPQ An-Nur Selaparang')->first();

        // 2. Update group
        $response = $this->actingAs($master)
            ->put(route('master.groups.update', $group->id), [
                'name' => 'TPQ An-Nur Mataram',
                'code' => 'TPQ-ANNUR-MTR',
            ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('groups', [
            'id' => $group->id,
            'name' => 'TPQ An-Nur Mataram',
        ]);

        // 3. Delete group (no participants)
        $response = $this->actingAs($master)
            ->delete(route('master.groups.destroy', $group->id));
        $response->assertRedirect();
        $this->assertDatabaseMissing('groups', [
            'id' => $group->id,
        ]);
    }

    /**
     * Test Master cannot delete group with participants
     */
    public function test_master_cannot_delete_group_with_participants(): void
    {
        $master = User::where('role', 'master')->first();
        $group = \App\Models\Group::where('name', 'TPQ Darrul Ilmi')->first();

        $response = $this->actingAs($master)
            ->delete(route('master.groups.destroy', $group->id));
        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('groups', [
            'id' => $group->id,
        ]);
    }

    /**
     * Test Master can create, update, and delete Grade Level
     */
    public function test_master_can_manage_grade_level(): void
    {
        $master = User::where('role', 'master')->first();

        // 1. Create grade level
        $response = $this->actingAs($master)
            ->post(route('master.grade-levels.store'), [
                'name' => 'Kelas Remaja Masjid',
                'code' => 'REMAJA',
            ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('grade_levels', [
            'name' => 'Kelas Remaja Masjid',
            'code' => 'REMAJA',
        ]);

        $grade = \App\Models\GradeLevel::where('name', 'Kelas Remaja Masjid')->first();

        // 2. Update grade level
        $response = $this->actingAs($master)
            ->put(route('master.grade-levels.update', $grade->id), [
                'name' => 'Kelas Remaja Masjid & SMA',
                'code' => 'REMAJA_SMA',
            ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('grade_levels', [
            'id' => $grade->id,
            'name' => 'Kelas Remaja Masjid & SMA',
        ]);

        // 3. Delete grade level (no participants)
        $response = $this->actingAs($master)
            ->delete(route('master.grade-levels.destroy', $grade->id));
        $response->assertRedirect();
        $this->assertDatabaseMissing('grade_levels', [
            'id' => $grade->id,
        ]);
    }

    /**
     * Test Master can create and update competition with eligible grade levels
     */
    public function test_master_can_create_and_update_competition_with_grade_levels(): void
    {
        $master = User::where('role', 'master')->first();
        $grade1 = \App\Models\GradeLevel::where('code', 'KELAS_1')->first();
        $grade2 = \App\Models\GradeLevel::where('code', 'KELAS_2')->first();

        // 1. Create competition with Grade 1 & 2
        $response = $this->actingAs($master)
            ->post(route('master.competitions.store'), [
                'name' => 'Cerdas Cermat Cilik',
                'format' => 'individual',
                'grade_ids' => [$grade1->id, $grade2->id],
            ]);

        $response->assertRedirect(route('master.competitions'));
        $this->assertDatabaseHas('competitions', [
            'name' => 'Cerdas Cermat Cilik',
            'format' => 'individual',
        ]);

        $comp = Competition::where('name', 'Cerdas Cermat Cilik')->first();
        $this->assertEquals(2, $comp->gradeLevels()->count());
        $this->assertTrue($comp->gradeLevels->contains($grade1->id));
        $this->assertTrue($comp->gradeLevels->contains($grade2->id));

        // 2. Update competition to only Grade 1
        $response = $this->actingAs($master)
            ->put(route('master.competitions.update', $comp->id), [
                'name' => 'Cerdas Cermat Cilik (Khusus Kelas 1)',
                'format' => 'individual',
                'grade_ids' => [$grade1->id],
            ]);

        $response->assertRedirect();
        $comp->refresh();
        $this->assertEquals('Cerdas Cermat Cilik (Khusus Kelas 1)', $comp->name);
        $this->assertEquals(1, $comp->gradeLevels()->count());
        $this->assertTrue($comp->gradeLevels->contains($grade1->id));
        $this->assertFalse($comp->gradeLevels->contains($grade2->id));
    }

    /**
     * Test Master can delete a competition without score submissions
     */
    public function test_master_can_delete_competition_without_scores(): void
    {
        $master = User::where('role', 'master')->first();
        $event = Event::where('status', 'active')->first();

        // Create dummy competition
        $comp = Competition::create([
            'event_id' => $event->id,
            'name' => 'Lomba Uji Coba Hapus',
            'format' => 'individual',
            'eligibility_rule' => 'Semua Tingkat',
            'status' => 'ready',
        ]);

        $response = $this->actingAs($master)
            ->delete(route('master.competitions.destroy', $comp->id));

        $response->assertRedirect(route('master.competitions'));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('competitions', ['id' => $comp->id]);
    }

    /**
     * Test Master cannot delete a competition that has submitted scores
     */
    public function test_master_cannot_delete_competition_with_submitted_scores(): void
    {
        $master = User::where('role', 'master')->first();
        $adzanComp = Competition::where('name', 'Adzan (Kls 1–6)')->first();
        $entry = Entry::where('competition_id', $adzanComp->id)->first();
        $assignment = JudgeAssignment::where('competition_id', $adzanComp->id)->first();

        \App\Models\ScoreSubmission::create([
            'entry_id' => $entry->id,
            'assignment_id' => $assignment->id,
            'rubric_id' => $adzanComp->activeRubric->id,
            'score_total' => 85.0,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($master)
            ->delete(route('master.competitions.destroy', $adzanComp->id));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('competitions', ['id' => $adzanComp->id]);
    }

    /**
     * Test Master can access certificate editor page
     */
    public function test_master_can_access_certificates_page(): void
    {
        $master = User::where('role', 'master')->first();

        $response = $this->actingAs($master)
            ->get(route('master.certificates'));

        $response->assertStatus(200);
        $response->assertSee('Visual Kanvas Piagam');
        $response->assertSee('sertifikat-resmi-a4.jpg');
    }

    /**
     * Test Master can save certificate template coordinates and styles
     */
    public function test_master_can_save_certificate_template(): void
    {
        $master = User::where('role', 'master')->first();
        $defaults = \App\Models\EventSetting::defaultCertificateTemplate();

        // Modify X/Y coordinate, size, and outline style for name/award
        $fields = $defaults['fields'];
        $fields['name']['x'] = 52.5;
        $fields['name']['y'] = 40.0;
        $fields['name']['font_size'] = 44;
        $fields['award']['stroke_color'] = '#5b197d';
        $fields['award']['stroke_width'] = 5;

        $response = $this->actingAs($master)
            ->post(route('master.certificates.template.save'), [
                'template' => [
                    'background_image' => '/images/sertifikat-resmi-a4.jpg',
                    'paper_size' => 'a4',
                    'orientation' => 'landscape',
                    'fields' => $fields,
                ]
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $setting = \App\Models\EventSetting::first();
        $tpl = $setting->getCertificateTemplate();
        $this->assertEquals(52.5, $tpl['fields']['name']['x']);
        $this->assertEquals(40.0, $tpl['fields']['name']['y']);
        $this->assertEquals(44, $tpl['fields']['name']['font_size']);
        $this->assertEquals('#5b197d', $tpl['fields']['award']['stroke_color']);
        $this->assertEquals(5, $tpl['fields']['award']['stroke_width']);
        $this->assertFalse($tpl['fields']['number']['enabled']);
    }

    /**
     * Test Master can access print certificates page
     */
    public function test_master_can_access_print_certificates_page(): void
    {
        $master = User::where('role', 'master')->first();

        $response = $this->actingAs($master)
            ->get(route('master.certificates.print'));

        $response->assertStatus(200);
        $response->assertSee('Cetak Piagam / Sertifikat');
        $response->assertSee('Muhammad Alfatih');
    }

    /**
     * Test official 2026 seeded data integrity (15 competitions incl. Yel-Yel, 45 judges, 219 participants, 9 teams, 74 team members)
     */
    public function test_official_2026_seeded_dataset_integrity(): void
    {
        $this->assertEquals(15, Competition::count());
        $this->assertEquals(45, User::where('role', 'judge')->count());
        $this->assertEquals(219, Participant::count());
        $this->assertEquals(9, Team::count());
        $this->assertEquals(217, Entry::count());
        $this->assertEquals(74, \App\Models\TeamMember::count());

        $yelYel = Competition::where('name', 'Yel-Yel (Kls 1–6)')->first();
        $this->assertNotNull($yelYel);
        $this->assertSame('team', $yelYel->format);
        $this->assertCount(5, $yelYel->activeRubric->criteria);
        $this->assertEquals(100.0, (float) $yelYel->activeRubric->criteria->sum('weight_pct'));
        $this->assertCount(9, $yelYel->entries);

        // Yel-Yel-only participants & ambiguous individual entries preserved so Master can review/edit/delete
        $this->assertDatabaseHas('participants', ['name' => 'Muhammad Anas Abdul Rahman']);
        $this->assertDatabaseHas('participants', ['name' => 'Az Zakir Putra Sasaka Rinjani']);
        $this->assertDatabaseHas('participants', ['name' => 'Irsyad Zaidan Khoiri']);
        $this->assertDatabaseHas('participants', ['name' => 'Vina Aprilia Putri']);
        $this->assertDatabaseHas('participants', ['name' => 'Lalu Rahardean Haryatama']);
        $this->assertDatabaseHas('participants', ['name' => 'Zidan Raziq Athazaky']);
        $this->assertEquals(2, Participant::where('name', 'Venita Alexandria Bagus')->count());

        // Yel-Yel judges login using phone number and view & score team entries with members visible
        $judgeWaluyo = User::where('name', 'Bp. Waluyo (Praya)')->first();
        $this->assertNotNull($judgeWaluyo);
        $this->post(route('login.post'), [
            'phone' => $judgeWaluyo->phone,
            'password' => $judgeWaluyo->phone,
        ])->assertRedirect(route('judge.dashboard'));

        $sandikTeamEntry = $yelYel->entries()->whereHas('team', fn($q) => $q->where('team_code', 'TIM-YEL-07'))->first();
        $this->assertNotNull($sandikTeamEntry);

        $this->actingAs($judgeWaluyo)
            ->get(route('judge.competition.entries', $yelYel))
            ->assertStatus(200)
            ->assertSee('Cari nama murid, kode peserta, atau TPQ...')
            ->assertSee('Tim Yel-Yel Sandik')
            ->assertSee('Muhammad Anas Abdul Rahman');

        $this->actingAs($judgeWaluyo)
            ->get(route('judge.scoring.form', $sandikTeamEntry))
            ->assertStatus(200)
            ->assertSee('Kesesuaian Tema & Pesan Karakter Luhur')
            ->assertSee('Az Zakir Putra Sasaka Rinjani')
            ->assertSee('Sangat Baik')
            ->assertSee('Baik')
            ->assertSee('Cukup')
            ->assertSee('Kurang')
            ->assertSee('Catatan Umum Juri (Opsional)')
            ->assertDontSee('Catatan kriteria ini (opsional)')
            ->assertDontSee('type="range"', false);

        $master = User::where('role', 'master')->first();
        $this->actingAs($master)
            ->get(route('master.competitions.detail', $yelYel))
            ->assertStatus(200)
            ->assertSee('Tim Yel-Yel Praya')
            ->assertSee('Irsyad Zaidan Khoiri');

        $this->actingAs($master)
            ->get(route('master.participants', ['competition_id' => $yelYel->id]))
            ->assertStatus(200)
            ->assertSee('Yel-Yel (Kls 1–6) (Tim)');
    }

    /**
     * Test Master can update and delete a judge, and cannot delete judge who submitted scores
     */
    public function test_master_can_update_and_delete_judge(): void
    {
        $master = User::where('role', 'master')->first();

        // Create judge
        $this->actingAs($master)->post(route('master.judges.store'), [
            'name' => 'Ustadz Uji Coba',
            'phone' => '089999888777',
            'password' => 'secret123',
        ])->assertRedirect(route('master.judges'));

        $judge = User::where('phone', '089999888777')->first();
        $this->assertNotNull($judge);

        // Update judge
        $this->actingAs($master)->put(route('master.judges.update', $judge->id), [
            'name' => 'Ustadz Uji Coba (Diedit)',
            'phone' => '089999888778',
            'status' => 'inactive',
        ])->assertRedirect(route('master.judges'));

        $this->assertDatabaseHas('users', [
            'id' => $judge->id,
            'name' => 'Ustadz Uji Coba (Diedit)',
            'phone' => '089999888778',
            'status' => 'inactive',
        ]);

        // Delete judge (no scores)
        $this->actingAs($master)->delete(route('master.judges.destroy', $judge->id))
            ->assertRedirect(route('master.judges'));
        $this->assertDatabaseMissing('users', ['id' => $judge->id]);
    }

    /**
     * Test Master can remove an unscored entry directly from competition detail
     */
    public function test_master_can_remove_entry_from_competition_detail(): void
    {
        $master = User::where('role', 'master')->first();
        $tilawati = Competition::where('name', 'Baca Tilawati Jilid 1–3 (Kls 1–2)')->first();
        $vina = Participant::where('name', 'Vina Aprilia Putri')->first();
        $entry = Entry::where('competition_id', $tilawati->id)->where('participant_id', $vina->id)->first();

        $this->assertNotNull($entry);

        $response = $this->actingAs($master)
            ->delete(route('master.competitions.entries.destroy', [$tilawati->id, $entry->id]));

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('entries', ['id' => $entry->id]);
    }

    /**
     * Test judges log in using their phone number as both username and password
     */
    public function test_judge_can_login_with_phone_as_username_and_password(): void
    {
        // 1. Seeded judge logs in with real WhatsApp phone as both username & password
        $res1 = $this->post(route('login.post'), [
            'phone' => '081907661460',
            'password' => '081907661460',
        ]);
        $res1->assertRedirect(route('judge.dashboard'));
        $this->assertAuthenticatedAs(User::where('phone', '081907661460')->first());

        $this->post(route('logout'));

        // Verify additional updated WhatsApp numbers log in cleanly
        $this->post(route('login.post'), [
            'phone' => '083189882508',
            'password' => '083189882508',
        ])->assertRedirect(route('judge.dashboard'));
        $this->assertAuthenticatedAs(User::where('name', 'Bp. Waluyo (Praya)')->first());

        $this->post(route('logout'));

        // 2. Master creates a judge leaving password blank -> defaults to normalized phone
        $master = User::where('role', 'master')->first();
        $this->actingAs($master)->post(route('master.judges.store'), [
            'name' => 'Juri Baru HP',
            'phone' => '+62 819-0711-2233',
            'password' => '',
        ])->assertRedirect(route('master.judges'));

        $newJudge = User::where('phone', '081907112233')->first();
        $this->assertNotNull($newJudge);

        $this->post(route('logout'));

        // New judge logs in using phone (even with +62 format)
        $res2 = $this->post(route('login.post'), [
            'phone' => '+6281907112233',
            'password' => '081907112233',
        ]);
        $res2->assertRedirect(route('judge.dashboard'));

        // 3. Master updates judge's phone and enables sync_password_phone -> new phone becomes new password
        $this->actingAs($master)->put(route('master.judges.update', $newJudge->id), [
            'name' => 'Juri Baru HP',
            'phone' => '081907119999',
            'sync_password_phone' => 1,
            'status' => 'active',
        ])->assertRedirect(route('master.judges'));

        $this->post(route('logout'));

        $res3 = $this->post(route('login.post'), [
            'phone' => '081907119999',
            'password' => '081907119999',
        ]);
        $res3->assertRedirect(route('judge.dashboard'));
    }

    /**
     * Test Cloudflare Flexible SSL (HTTP origin with X-Forwarded-Proto: https) works without mixed content or redirect loop
     */
    public function test_cloudflare_flexible_ssl_proxy_headers_produce_https_urls(): void
    {
        $response = $this->get('http://faslombok.galipatsistem.com/login', [
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'faslombok.galipatsistem.com',
            'X-Forwarded-Port' => '443',
        ]);

        $response->assertStatus(200);
        $response->assertSee('https://faslombok.galipatsistem.com', false);
        $this->assertTrue(request()->isSecure());
    }

    /**
     * Test event date is 20 Desember 2026, location is Lombok, and no Asia/Makassar text is exposed
     */
    public function test_event_date_location_and_wita_lombok_timezone_labels(): void
    {
        $home = $this->get(route('home'));
        $home->assertStatus(200);
        $home->assertSee('20 Desember 2026');
        $home->assertSee('Masjid Uswatun Hasanah ~ LDII Lombok');
        $home->assertSee('WITA (Lombok)');
        $home->assertDontSee('Asia/Makassar');
        $home->assertDontSee('Makassar');

        $master = User::where('role', 'master')->first();
        $masterDash = $this->actingAs($master)->get(route('master.dashboard'));
        $masterDash->assertStatus(200);
        $masterDash->assertSee('WITA (Lombok)');
        $masterDash->assertDontSee('Asia/Makassar');
        $masterDash->assertDontSee('Makassar');

        $this->assertSame('20 Dec 2026, 08:00', \App\Models\Event::formatWita('2026-12-20 00:00:00'));
    }

    /**
     * Test sayamaster / master354 master account login and ensure credentials stay hidden from login UI
     */
    public function test_new_master_sayamaster_can_login_and_is_not_leaked_on_login_page(): void
    {
        $loginPage = $this->get(route('login'));
        $loginPage->assertStatus(200);
        $loginPage->assertSee('type="text"', false);
        $loginPage->assertDontSee('sayamaster');
        $loginPage->assertDontSee('master354');

        $res = $this->post(route('login.post'), [
            'phone' => 'sayamaster',
            'password' => 'master354',
        ]);

        $res->assertRedirect(route('master.dashboard'));
        $this->assertAuthenticated();
        $user = auth()->user();
        $this->assertSame('master', $user->role);
        $this->assertSame('sayamaster', $user->phone);
    }

    /**
     * Test all GET pages (public, master, judge) including /juara-umum render cleanly with HTTP 200
     */
    public function test_all_public_master_and_judge_pages_render_without_server_error(): void
    {
        $event = Event::first();
        $comp = Competition::first();
        $entry = Entry::where('competition_id', $comp->id)->first();
        $master = User::where('phone', 'sayamaster')->first();
        $assignment = JudgeAssignment::where('competition_id', $comp->id)->first();
        $judge = $assignment->user;

        // Public pages (before any competition is published)
        foreach ([
            route('home'),
            route('pengumuman'),
            route('juara-umum'),
            route('login'),
        ] as $url) {
            $this->get($url)->assertStatus(200);
        }

        // Verify groups show on /juara-umum
        $group = Group::where('event_id', $event->id)->orderBy('name')->first();
        $this->get(route('juara-umum'))
            ->assertStatus(200)
            ->assertSee($group->name);

        // Master pages
        foreach ([
            route('master.dashboard'),
            route('master.competitions'),
            route('master.competitions.detail', $comp),
            route('master.participants'),
            route('master.print.qr'),
            route('master.judges'),
            route('master.queue', ['competition_id' => $comp->id]),
            route('master.scores', ['competition_id' => $comp->id]),
            route('master.reports'),
            route('master.certificates'),
            route('master.certificates.print'),
        ] as $url) {
            $this->actingAs($master)->get($url)->assertStatus(200);
        }

        // Judge pages
        foreach ([
            route('judge.dashboard'),
            route('judge.scanner'),
            route('judge.competition.entries', $comp),
            route('judge.scoring.form', $entry),
        ] as $url) {
            $this->actingAs($judge)->get($url)->assertStatus(200);
        }

        // Verify scanner defaults to rear camera (environment) and exposes camera switch controls
        $scannerResponse = $this->actingAs($judge)->get(route('judge.scanner'));
        $scannerResponse->assertStatus(200);
        $scannerResponse->assertSee("facingMode: 'environment'", false);
        $scannerResponse->assertSee('Ganti ke Kamera Depan');
        $scannerResponse->assertSee('Ganti ke Kamera Belakang');
        $scannerResponse->assertSee('toggleCamera()');
    }

    /**
     * Test Master judges page renders Salin Link Akses, syncs password on phone change,
     * and one-click judge magic login link authenticates cleanly and revokes when updated/disabled
     */
    public function test_judge_phone_password_sync_and_magic_access_link(): void
    {
        $master = User::where('role', 'master')->first();
        $judge = User::where('name', 'Bp. Waluyo (Praya)')->first();
        $this->assertNotNull($judge);

        // 1. Judges page includes Salin Link Akses button and signed link for this judge
        $oldMagicUrl = $judge->judgeMagicLoginUrl();
        $page = $this->actingAs($master)->get(route('master.judges'));
        $page->assertStatus(200);
        $page->assertSee('Salin Link Akses');
        $page->assertSee('Alhamdullilah jaza kumullahu khoiro', false);
        $page->assertSee('Selamat Bertugas.', false);
        $page->assertDontSee('Akses Login Manual');
        $page->assertSee($judge->name);

        // 2. Visiting signed magic login URL as guest logs the judge straight into /juri
        $this->post(route('logout'));
        $this->get($oldMagicUrl)->assertRedirect(route('judge.dashboard'));
        $this->assertAuthenticatedAs($judge);

        // 3. Updating judge phone with sync_password_phone=1 updates password & invalidates old link
        $this->actingAs($master)->put(route('master.judges.update', $judge->id), [
            'name' => $judge->name,
            'phone' => '081907001122',
            'sync_password_phone' => '1',
            'status' => 'active',
        ])->assertRedirect(route('master.judges'));

        $judge->refresh();
        $this->assertSame('081907001122', $judge->phone);

        // Manual login with new phone as both username and password succeeds
        $this->post(route('logout'));
        $this->post(route('login.post'), [
            'phone' => '081907001122',
            'password' => '081907001122',
        ])->assertRedirect(route('judge.dashboard'));
        $this->assertAuthenticatedAs($judge);

        // Old magic URL is automatically invalidated
        $this->post(route('logout'));
        $this->get($oldMagicUrl)->assertRedirect(route('login'));
        $this->assertGuest();

        // Tampered signature is rejected with 403
        $this->get(route('judge.magic-login', ['judge' => $judge->id, 'k' => $judge->judgeAccessKey(), 'signature' => 'invalid']))
            ->assertStatus(403);

        // New magic URL logs judge in cleanly
        $newMagicUrl = $judge->judgeMagicLoginUrl();
        $this->get($newMagicUrl)->assertRedirect(route('judge.dashboard'));
        $this->assertAuthenticatedAs($judge);

        // Master cannot be logged in via judge magic link
        $this->post(route('logout'));
        $fakeMasterLink = \Illuminate\Support\Facades\URL::signedRoute('judge.magic-login', [
            'judge' => $master->id,
            'k' => $master->judgeAccessKey(),
        ]);
        $this->get($fakeMasterLink)->assertStatus(403);
        $this->assertGuest();

        // Inactive judge cannot log in via magic link
        $judge->update(['status' => 'inactive']);
        $inactiveUrl = $judge->judgeMagicLoginUrl();
        $this->get($inactiveUrl)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    /**
     * Test Master can view Teacher Access link & toggle teacher edit permission when filtering by TPQ / Kelompok,
     * and Teacher Portal enforces group scoping, lock mode, and competition grade-level rules.
     */
    public function test_teacher_portal_access_link_toggle_and_class_rule_enforcement(): void
    {
        $master = User::where('role', 'master')->first();
        $group = Group::where('code', 'SDK')->first(); // TPQ Baiturrahman (Sandik)
        $otherGroup = Group::where('code', 'AMP')->first(); // Ampenan
        $this->assertNotNull($group);
        $this->assertNotNull($otherGroup);

        // 1. Unfiltered /master/peserta does not render group-specific Teacher Access panel
        $unfiltered = $this->actingAs($master)->get(route('master.participants'));
        $unfiltered->assertStatus(200);
        $unfiltered->assertDontSee('Akses Portal Guru —');

        // 2. Filtering by group_id shows Teacher Access panel, link, WA copy button, and lock toggle
        $filtered = $this->actingAs($master)->get(route('master.participants', ['group_id' => $group->id]));
        $filtered->assertStatus(200);
        $filtered->assertSee('Akses Portal Guru —');
        $filtered->assertSee('Salin Link Guru');
        $filtered->assertSee('Alhamdullilah jaza kumullahu khoiro.');
        $filtered->assertSee('Buka Portal Guru');
        $filtered->assertSee('Kunci Perubahan Guru');
        $filtered->assertSee($group->teacherPortalUrl());

        // 3. Invalid token returns 404
        $this->post(route('logout'));
        $this->get('/akses-guru/token-tidak-valid')->assertStatus(404);

        // 4. Guest visits Teacher Portal and sees only students from that group + OG thumbnail metadata
        $portal = $this->get($group->teacherPortalUrl());
        $portal->assertStatus(200);
        $portal->assertSee($group->name);
        $portal->assertSee('Tambah Murid Baru');
        $portal->assertSee('og:title', false);
        $portal->assertSee('Portal Guru — TPQ Baiturrahman (Kelompok Sandik)', false);
        $portal->assertSee(route('teacher.thumbnail', $group->teacher_access_token), false);

        // Dynamic OG Thumbnail PNG includes valid PNG image headers
        $thumb = $this->get(route('teacher.thumbnail', $group->teacher_access_token));
        $thumb->assertStatus(200);
        $this->assertSame('image/png', $thumb->headers->get('Content-Type'));
        $this->assertStringStartsWith("\x89PNG", $thumb->getContent());

        $ownStudent = Participant::where('group_id', $group->id)->first();
        $otherStudent = Participant::where('group_id', $otherGroup->id)->first();
        $this->assertNotNull($ownStudent);
        $this->assertNotNull($otherStudent);
        $portal->assertSee($ownStudent->name);
        $portal->assertDontSee($otherStudent->name);

        $kelas2 = GradeLevel::where('code', 'KELAS_2')->first();
        $kelas4 = GradeLevel::where('code', 'KELAS_4')->first();
        $tilawati12 = Competition::where('name', 'Baca Tilawati Jilid 1–3 (Kls 1–2)')->first();
        $surat34 = Competition::where('name', 'Hafalan Surat Pendek (Kls 3–4)')->first();
        $asma46 = Competition::where('name', "Hafalan Asma'ul Husna (Kls 4–6)")->first();
        $mewarnaiTk = Competition::where('name', 'Mewarnai (PAUD, TK A & B)')->first();
        $yelYel = Competition::where('format', 'team')->first();

        // 5. Teacher cannot add a student to a downward competition (Kelas 4 joining Mewarnai TK/PAUD)
        $downwardResp = $this->post(route('teacher.participants.store', $group->teacher_access_token), [
            'name' => 'Murid Langgar Kelas',
            'grade_id' => $kelas4->id,
            'gender' => 'L',
            'competitions' => [$mewarnaiTk->id],
        ]);
        $downwardResp->assertSessionHasErrors('competitions');
        $this->assertDatabaseMissing('participants', ['name' => 'Murid Langgar Kelas']);

        // 6. Teacher can add student with matching grade competition + upward competition + team competition
        $addResp = $this->post(route('teacher.participants.store', $group->teacher_access_token), [
            'name' => 'Zaidan Murid Baru',
            'grade_id' => $kelas2->id,
            'gender' => 'L',
            'competitions' => [$tilawati12->id, $surat34->id],
            'team_competitions' => [$yelYel->id],
        ]);
        $addResp->assertRedirect(route('teacher.portal', $group->teacher_access_token));

        $newStudent = Participant::where('name', 'Zaidan Murid Baru')->first();
        $this->assertNotNull($newStudent);
        $this->assertSame($group->id, $newStudent->group_id);
        $this->assertNotNull($newStudent->qrToken);
        $this->assertTrue($newStudent->entries()->where('competition_id', $tilawati12->id)->exists());
        $this->assertTrue($newStudent->entries()->where('competition_id', $surat34->id)->exists());
        $this->assertTrue($newStudent->teams()->where('competition_id', $yelYel->id)->exists());

        // 7. Teacher can edit own student to valid grade & competition, and cannot change to downward
        $badEditResp = $this->put(route('teacher.participants.update', [$group->teacher_access_token, $newStudent->id]), [
            'name' => 'Zaidan Murid Baru',
            'grade_id' => $kelas4->id,
            'gender' => 'L',
            'competitions' => [$tilawati12->id],
        ]);
        $badEditResp->assertSessionHasErrors('competitions');

        $goodEditResp = $this->put(route('teacher.participants.update', [$group->teacher_access_token, $newStudent->id]), [
            'name' => 'Zaidan Murid Edited',
            'grade_id' => $kelas4->id,
            'gender' => 'L',
            'competitions' => [$asma46->id],
        ]);
        $goodEditResp->assertRedirect(route('teacher.portal', $group->teacher_access_token));
        $newStudent->refresh();
        $this->assertSame('Zaidan Murid Edited', $newStudent->name);
        $this->assertSame($kelas4->id, $newStudent->grade_id);
        $this->assertTrue($newStudent->entries()->where('competition_id', $asma46->id)->exists());
        $this->assertFalse($newStudent->entries()->where('competition_id', $tilawati12->id)->exists());

        // 8. Teacher cannot edit student from a different group
        $this->put(route('teacher.participants.update', [$group->teacher_access_token, $otherStudent->id]), [
            'name' => 'Hack Name',
            'grade_id' => $kelas2->id,
            'gender' => 'L',
        ])->assertStatus(403);

        // 9. Master locks teacher editing -> portal becomes read-only and blocks store/update
        $this->actingAs($master)
            ->post(route('master.groups.toggle-teacher-edit', $group->id))
            ->assertRedirect();

        $this->assertFalse($group->fresh()->teacher_can_edit);

        $lockedMasterView = $this->actingAs($master)->get(route('master.participants', ['group_id' => $group->id]));
        $lockedMasterView->assertSee('Dikunci (Hanya Lihat)');
        $lockedMasterView->assertSee('Izinkan Guru Tambah &amp; Edit', false);

        $this->post(route('logout'));
        $lockedPortal = $this->get($group->teacherPortalUrl());
        $lockedPortal->assertStatus(200);
        $lockedPortal->assertSee('Mode Hanya Lihat');
        $lockedPortal->assertDontSee('Tambah Murid Baru');

        $this->post(route('teacher.participants.store', $group->teacher_access_token), [
            'name' => 'Blocked Insert',
            'grade_id' => $kelas2->id,
            'gender' => 'L',
        ])->assertRedirect(route('teacher.portal', $group->teacher_access_token));
        $this->assertDatabaseMissing('participants', ['name' => 'Blocked Insert']);

        // Toggle back allows teacher editing again
        $this->actingAs($master)
            ->post(route('master.groups.toggle-teacher-edit', $group->id))
            ->assertRedirect();
        $this->assertTrue($group->fresh()->teacher_can_edit);
    }

    /**
     * Test Teacher Portal and Master ID Card printing / PDF downloads support bulk & single participant
     * with selectable card and paper sizes (including F4 / Legal / Letter / A3 / Card).
     */
    public function test_teacher_and_master_id_card_download_with_custom_paper_sizes(): void
    {
        $master = User::where('role', 'master')->first();
        $group = Group::where('code', 'SDK')->first();
        $otherGroup = Group::where('code', 'AMP')->first();
        $ownStudent = Participant::where('group_id', $group->id)->where('active', true)->first();
        $otherStudent = Participant::where('group_id', $otherGroup->id)->where('active', true)->first();

        $this->assertNotNull($group);
        $this->assertNotNull($ownStudent);
        $this->assertNotNull($otherStudent);

        // 1. Master /master/cetak-qr supports F4 paper & PDF download
        $masterF4 = $this->actingAs($master)->get(route('master.print.qr', [
            'group_id' => $group->id,
            'size' => '90x55',
            'paper' => 'f4',
        ]));
        $masterF4->assertStatus(200);
        $masterF4->assertSee('--card-w: 90mm;', false);
        $masterF4->assertSee('--card-h: 55mm;', false);
        $masterF4->assertSee('--paper-w: 215mm;', false);
        $masterF4->assertSee('--paper-h: 330mm;', false);
        $masterF4->assertSee('10/lembar', false);
        $masterF4->assertSee('Download PDF (F4)');

        $masterPdf = $this->actingAs($master)->get(route('master.print.qr.pdf', [
            'group_id' => $group->id,
            'size' => '90x55',
            'paper' => 'f4',
        ]));
        $masterPdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $masterPdf->headers->get('content-type'));
        $this->assertStringContainsString('F4_90x55.pdf', (string) $masterPdf->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', $masterPdf->getContent());

        // 2. Teacher Portal displays bulk & per-student ID Card buttons (even as guest / when locked)
        $this->post(route('logout'));
        $group->update(['teacher_can_edit' => false]);

        $portal = $this->get($group->teacherPortalUrl());
        $portal->assertStatus(200);
        $portal->assertSee('Download ID Card (Sekaligus)');
        $portal->assertSee(route('teacher.id-cards', $group->teacher_access_token), false);
        $portal->assertSee(route('teacher.id-cards', ['token' => $group->teacher_access_token, 'participant_id' => $ownStudent->id]), false);

        // 3. Teacher bulk ID Card sheet with F4 paper shows only group's students
        $teacherBulk = $this->get(route('teacher.id-cards', [
            'token' => $group->teacher_access_token,
            'size' => '95x60',
            'paper' => 'f4',
        ]));
        $teacherBulk->assertStatus(200);
        $teacherBulk->assertSee('--paper-w: 215mm;', false);
        $teacherBulk->assertSee('--paper-h: 330mm;', false);
        $teacherBulk->assertSee('10/lembar', false);
        $teacherBulk->assertSee($ownStudent->participant_code);
        $teacherBulk->assertDontSee($otherStudent->participant_code);

        // Teacher bulk F4 PDF download
        $teacherBulkPdf = $this->get(route('teacher.id-cards.pdf', [
            'token' => $group->teacher_access_token,
            'size' => '95x60',
            'paper' => 'f4',
        ]));
        $teacherBulkPdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $teacherBulkPdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $teacherBulkPdf->getContent());

        // 4. Teacher 1-by-1 ID Card view & PDF download (single card)
        $singleSheet = $this->get(route('teacher.id-cards', [
            'token' => $group->teacher_access_token,
            'participant_id' => $ownStudent->id,
            'paper' => 'card',
        ]));
        $singleSheet->assertStatus(200);
        $singleSheet->assertSee('Cetak Kartu &amp; Badge QR Peserta (1 Kartu)', false);
        $singleSheet->assertSee($ownStudent->participant_code);

        $singlePdf = $this->get(route('teacher.id-cards.pdf', [
            'token' => $group->teacher_access_token,
            'participant_id' => $ownStudent->id,
            'paper' => 'card',
        ]));
        $singlePdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $singlePdf->headers->get('content-type'));
        $this->assertStringContainsString($ownStudent->participant_code, (string) $singlePdf->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', $singlePdf->getContent());

        // 5. Cross-group guard: teacher cannot view or download another group's participant ID card
        $this->get(route('teacher.id-cards', [
            'token' => $group->teacher_access_token,
            'participant_id' => $otherStudent->id,
        ]))->assertStatus(403);

        $this->get(route('teacher.id-cards.pdf', [
            'token' => $group->teacher_access_token,
            'participant_id' => $otherStudent->id,
        ]))->assertStatus(403);
    }

    /**
     * Test all 9 official TPQ group names and disambiguated ID Card labels for shared TPQ names
     */
    public function test_all_nine_groups_use_official_tpq_names(): void
    {
        $expected = [
            'CKR' => ['TPQ Nasrullah', 'Cakranegara'],
            'SDK' => ['TPQ Baiturrahman', 'Sandik'],
            'PGT' => ['TPQ Fatahillah', 'Pagutan'],
            'AMP' => ['TPQ Uswatun Hasanah', 'Ampenan'],
            'MTR' => ['TPQ Darrul Ilmi', 'Mataram'],
            'PRM' => ['TPQ Uswatun Hasanah', 'Perumnas'],
            'NRM' => ['TPQ Al-Hidayah', 'Narmada'],
            'PRY' => ['TPQ Waker Cahaya Insani', 'Praya'],
            'SLG' => ['TPQ Miftahul Khoir', 'Selong'],
        ];

        foreach ($expected as $code => [$tpqName, $areaName]) {
            $grp = Group::where('code', $code)->first();
            $this->assertNotNull($grp, "Missing group {$code}");
            $this->assertSame($tpqName, $grp->name);
            $this->assertSame($areaName, $grp->area_name);
        }

        $amp = Group::where('code', 'AMP')->first();
        $prm = Group::where('code', 'PRM')->first();
        $this->get(route('teacher.id-cards', $amp->teacher_access_token))
            ->assertStatus(200)
            ->assertSee('Uswatun Hasanah (Ampenan)');
        $this->get(route('teacher.id-cards', $prm->teacher_access_token))
            ->assertStatus(200)
            ->assertSee('Uswatun Hasanah (Perumnas)');

        // Master can also edit TPQ name & area_name (kelompok) from Kelola Kelompok / TPQ
        $master = User::where('role', 'master')->first();
        $this->actingAs($master)->put(route('master.groups.update', $amp->id), [
            'name' => 'TPQ Uswatun Hasanah Baru',
            'area_name' => 'Ampenan Utara',
            'code' => 'AMP',
        ])->assertRedirect();

        $amp->refresh();
        $this->assertSame('TPQ Uswatun Hasanah Baru', $amp->name);
        $this->assertSame('Ampenan Utara', $amp->area_name);
    }

    /**
     * Test Yel-Yel judge scanning any single team member's QR resolves straight to the TPQ's team entry.
     */
    public function test_yel_yel_judge_can_scan_any_team_member_qr_to_score_tpq_team(): void
    {
        $judge = User::where('name', 'Bp. Waluyo (Praya)')->first();
        $yelYel = Competition::where('name', 'Yel-Yel (Kls 1–6)')->first();
        $member = Participant::where('name', 'Muhammad Anas Abdul Rahman')->first();
        $sandikTeamEntry = $yelYel->entries()->whereHas('team', fn($q) => $q->where('team_code', 'TIM-YEL-07'))->first();

        $this->assertNotNull($judge);
        $this->assertNotNull($member);
        $this->assertNotNull($member->qrToken);
        $this->assertNotNull($sandikTeamEntry);

        $resolveResp = $this->actingAs($judge)->postJson(route('judge.resolve-qr'), [
            'token' => $member->qrToken->token_plain,
        ]);

        $resolveResp->assertStatus(200);
        $resolveResp->assertJson([
            'status' => 'success',
            'entity_type' => 'participant',
        ]);
        $resolveResp->assertJsonFragment([
            'id' => $sandikTeamEntry->id,
            'competition_name' => 'Yel-Yel (Kls 1–6)',
            'is_team' => true,
            'team_name' => 'Tim Yel-Yel Sandik',
        ]);
    }

    /**
     * Test automatic criterion tie-breaker, tie warning banners on detail & monitoring,
     * and Master tie-breaker points adjustment.
     */
    public function test_tie_detection_criterion_tie_breaker_and_master_tie_break_adjustment(): void
    {
        $master = User::where('role', 'master')->first();
        $adzanComp = Competition::where('name', 'Adzan (Kls 1–6)')->first();
        $entries = Entry::where('competition_id', $adzanComp->id)->take(2)->get();
        $entryA = $entries[0];
        $entryB = $entries[1];

        $assignment = JudgeAssignment::where('competition_id', $adzanComp->id)
            ->where('active', true)
            ->where('can_score', true)
            ->where('required_for_completion', true)
            ->first();
        $judge = User::find($assignment->user_id);

        $criteria = $adzanComp->activeRubric->criteria
            ->sort(fn($a, $b) => $b->weight_pct <=> $a->weight_pct ?: $a->sort_order <=> $b->sort_order)
            ->values();
        $topCrit = $criteria[0];
        $otherCrits = $criteria->slice(1)->values();

        // Give both entries the exact same total (or construct equal total where Entry B beats Entry A on topCrit)
        $scoringService = app(ScoringService::class);

        $scoresA = [$topCrit->id => ['rating_option_id' => '', 'numeric_value' => 70]];
        $scoresB = [$topCrit->id => ['rating_option_id' => '', 'numeric_value' => 85]];
        foreach ($otherCrits as $idx => $oc) {
            // Balance the remaining criteria so total score is equal (or close)
            $scoresA[$oc->id] = ['rating_option_id' => '', 'numeric_value' => $idx === 0 ? 85 : 80];
            $scoresB[$oc->id] = ['rating_option_id' => '', 'numeric_value' => $idx === 0 ? 70 : 80];
        }

        // Adjust weights temporarily if needed so both totals match exactly
        $sumOtherWeights = $otherCrits->sum('weight_pct');
        if (abs((float) $topCrit->weight_pct - (float) $otherCrits->first()->weight_pct) > 0.01) {
            // Use identical numeric scores on all criteria to guarantee an exact tie first
            foreach ($criteria as $c) {
                $scoresA[$c->id] = ['rating_option_id' => '', 'numeric_value' => 85];
                $scoresB[$c->id] = ['rating_option_id' => '', 'numeric_value' => 85];
            }
        }

        $scoringService->submitScore($entryA, $assignment, $scoresA, 'Entry A', $judge);
        $scoringService->submitScore($entryB, $assignment, $scoresB, 'Entry B', $judge);

        $rankingService = app(RankingService::class);
        $board = $rankingService->getLeaderboard($adzanComp);
        $ties = $rankingService->findTiesInLeaderboard($board);
        $this->assertTrue($ties->isNotEmpty());
        // Criterion tie-breaker ranks Entry B (#1) ahead of Entry A (#2) on equal total (78.75)
        $this->assertSame($entryB->id, $board->first()['entry']->id);

        // Both detail & monitoring pages display tie warning banner
        $this->actingAs($master)
            ->get(route('master.competitions.detail', $adzanComp->id))
            ->assertStatus(200)
            ->assertSee('Ditemukan Nilai Seri / Sama');

        $this->actingAs($master)
            ->get(route('master.scores', ['competition_id' => $adzanComp->id]))
            ->assertStatus(200)
            ->assertSee('Ditemukan Nilai Seri / Sama');

        // Master adds +0.5 tie-breaker to Entry A -> Entry A climbs to sole #1 (79.25) and tie warning clears
        $this->actingAs($master)
            ->post(route('master.competitions.entries.tie-breaker', [$adzanComp->id, $entryA->id]), [
                'tie_breaker_points' => 0.5,
                'tie_breaker_note' => 'Keunggulan intonasi',
            ])
            ->assertRedirect();

        $boardAfter = $rankingService->getLeaderboard($adzanComp);
        $this->assertTrue($rankingService->findTiesInLeaderboard($boardAfter)->isEmpty());
        $this->assertSame($entryA->id, $boardAfter->first()['entry']->id);
        $this->assertEquals(79.25, (float) $boardAfter->first()['final_score']);
        $this->assertDatabaseHas('score_audit_logs', [
            'entry_id' => $entryA->id,
            'action' => 'tie_breaker',
        ]);
    }
}
