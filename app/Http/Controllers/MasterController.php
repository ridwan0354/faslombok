<?php

namespace App\Http\Controllers;

use App\Models\Competition;
use App\Models\CompetitionAward;
use App\Models\Entry;
use App\Models\Event;
use App\Models\EventSetting;
use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\JudgeAssignment;
use App\Models\Participant;
use App\Models\RatingOption;
use App\Models\Rubric;
use App\Models\RubricCriterion;
use App\Models\ScoreAuditLog;
use App\Models\ScoreSubmission;
use App\Models\SyncOperation;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\ImportExportService;
use App\Services\QrService;
use App\Services\RankingService;
use App\Services\ScoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MasterController extends Controller
{
    protected QrService $qrService;
    protected ScoringService $scoringService;
    protected RankingService $rankingService;
    protected ImportExportService $importExportService;

    public function __construct(
        QrService $qrService,
        ScoringService $scoringService,
        RankingService $rankingService,
        ImportExportService $importExportService
    ) {
        $this->qrService = $qrService;
        $this->scoringService = $scoringService;
        $this->rankingService = $rankingService;
        $this->importExportService = $importExportService;
    }

    public function dashboard()
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();

        $stats = [
            'total_participants' => Participant::where('event_id', $event->id)->count(),
            'total_competitions' => Competition::where('event_id', $event->id)->count(),
            'total_judges' => User::where('role', 'judge')->count(),
            'total_groups' => Group::where('event_id', $event->id)->count(),
            'total_entries' => Entry::where('event_id', $event->id)->count(),
            'completed_entries' => Entry::where('event_id', $event->id)->where('status', 'completed')->count(),
            'published_competitions' => Competition::where('event_id', $event->id)->where('status', 'published')->count(),
            'sync_operations' => SyncOperation::count(),
        ];

        $competitions = Competition::where('event_id', $event->id)
            ->withCount('entries')
            ->with(['judgeAssignments.user', 'latestPublication'])
            ->get();

        $recentAudits = ScoreAuditLog::with(['actor', 'entry.competition', 'entry.participant'])
            ->latest('id')
            ->limit(10)
            ->get();

        return view('master.dashboard', compact('event', 'stats', 'competitions', 'recentAudits'));
    }

    /* -------------------------------------------------------------
     * Competitions & Rubrics
     * ------------------------------------------------------------- */
    public function competitions()
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        $competitions = Competition::where('event_id', $event->id)
            ->withCount('entries')
            ->with(['activeRubric', 'judgeAssignments.user', 'latestPublication', 'gradeLevels'])
            ->get();
        $gradeLevels = GradeLevel::where('event_id', $event->id)->orderBy('sort_order')->get();

        return view('master.competitions.index', compact('event', 'competitions', 'gradeLevels'));
    }

    public function storeCompetition(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'format' => ['required', 'in:individual,team'],
            'grade_ids' => ['nullable', 'array'],
            'grade_ids.*' => ['exists:grade_levels,id'],
        ]);

        $gradeIds = $request->input('grade_ids', []);
        $selectedGrades = GradeLevel::whereIn('id', $gradeIds)->orderBy('sort_order')->pluck('name');
        $eligibilityRule = $selectedGrades->isNotEmpty() ? $selectedGrades->join(', ') : 'Semua Tingkat';

        DB::transaction(function () use ($event, $data, $gradeIds, $eligibilityRule) {
            $competition = Competition::create([
                'event_id' => $event->id,
                'name' => $data['name'],
                'format' => $data['format'],
                'eligibility_rule' => $eligibilityRule,
                'status' => 'ready',
                'is_locked' => false,
            ]);

            if (!empty($gradeIds)) {
                $competition->gradeLevels()->sync($gradeIds);
            }

            // Create default active rubric
            $rubric = Rubric::create([
                'competition_id' => $competition->id,
                'version' => 1,
                'status' => 'active',
            ]);

            // Default Rating Options: Baik (100), Cukup (75), Kurang (50)
            RatingOption::create(['rubric_id' => $rubric->id, 'label' => 'Baik', 'numeric_value' => 100, 'sort_order' => 1]);
            RatingOption::create(['rubric_id' => $rubric->id, 'label' => 'Cukup', 'numeric_value' => 75, 'sort_order' => 2]);
            RatingOption::create(['rubric_id' => $rubric->id, 'label' => 'Kurang', 'numeric_value' => 50, 'sort_order' => 3]);

            // Default Criterion
            RubricCriterion::create([
                'rubric_id' => $rubric->id,
                'title' => 'Penguasaan Materi / Penampilan',
                'weight_pct' => 100.0,
                'sort_order' => 1,
                'required' => true,
            ]);

            // Default Awards
            $defaultAwards = [
                ['rank_position' => 1, 'rank_label' => 'Juara 1', 'points_for_group' => 10],
                ['rank_position' => 2, 'rank_label' => 'Juara 2', 'points_for_group' => 7],
                ['rank_position' => 3, 'rank_label' => 'Juara 3', 'points_for_group' => 5],
                ['rank_position' => 4, 'rank_label' => 'Juara Harapan 1', 'points_for_group' => 3],
            ];
            foreach ($defaultAwards as $aw) {
                CompetitionAward::create(array_merge($aw, ['competition_id' => $competition->id]));
            }
        });

        return redirect()->route('master.competitions')->with('success', 'Cabang lomba baru berhasil ditambahkan.');
    }

    public function updateCompetition(Request $request, Competition $competition)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'format' => ['required', 'in:individual,team'],
            'grade_ids' => ['nullable', 'array'],
            'grade_ids.*' => ['exists:grade_levels,id'],
        ]);

        $gradeIds = $request->input('grade_ids', []);
        $selectedGrades = GradeLevel::whereIn('id', $gradeIds)->orderBy('sort_order')->pluck('name');
        $eligibilityRule = $selectedGrades->isNotEmpty() ? $selectedGrades->join(', ') : 'Semua Tingkat';

        $competition->update([
            'name' => $data['name'],
            'format' => $data['format'],
            'eligibility_rule' => $eligibilityRule,
        ]);

        $competition->gradeLevels()->sync($gradeIds);

        return redirect()->back()->with('success', "Data cabang lomba '{$competition->name}' berhasil diperbarui.");
    }

    public function destroyCompetition(Competition $competition)
    {
        $name = $competition->name;

        // Check if there are active score submissions for this competition
        $entryIds = $competition->entries()->pluck('id');
        $hasScores = ScoreSubmission::whereIn('entry_id', $entryIds)->exists();

        if ($hasScores) {
            return redirect()->back()->with('error', "Gagal menghapus: Cabang lomba '{$name}' sudah memiliki data nilai dari dewan juri.");
        }

        DB::transaction(function () use ($competition) {
            $competition->gradeLevels()->detach();
            $competition->delete();
        });

        return redirect()->route('master.competitions')->with('success', "Cabang lomba '{$name}' berhasil dihapus.");
    }

    public function competitionDetail(Competition $competition)
    {
        $competition->load([
            'activeRubric.criteria',
            'activeRubric.ratingOptions',
            'judgeAssignments.user',
            'entries.participant.group',
            'entries.participant.gradeLevel',
            'entries.team.group',
            'entries.team.members',
            'entries.scoreSubmissions',
            'awards',
        ]);

        $availableJudges = User::where('role', 'judge')->where('status', 'active')->orderBy('name')->get();

        return view('master.competitions.detail', compact('competition', 'availableJudges'));
    }

    public function destroyEntry(Competition $competition, Entry $entry)
    {
        if ($entry->competition_id !== $competition->id) {
            abort(404);
        }

        $name = $entry->display_name;
        if ($entry->scoreSubmissions()->exists()) {
            return back()->with('error', "Gagal mengeluarkan: Peserta '{$name}' sudah memiliki nilai dari juri.");
        }

        $entry->delete();

        return back()->with('success', "Peserta '{$name}' berhasil dikeluarkan dari lomba {$competition->name}.");
    }

    public function updateRubricCriteria(Request $request, Competition $competition)
    {
        $rubric = $competition->activeRubric;
        if (!$rubric) {
            return back()->with('error', 'Rubrik tidak ditemukan.');
        }

        $criteriaData = $request->input('criteria', []);
        $totalWeight = 0;

        foreach ($criteriaData as $c) {
            $totalWeight += (float) ($c['weight_pct'] ?? 0);
        }

        if (round($totalWeight, 2) != 100.00) {
            return back()->with('error', "Gagal menyimpan: Total bobot kriteria harus tepat 100%. Saat ini: {$totalWeight}%.");
        }

        DB::transaction(function () use ($rubric, $criteriaData) {
            $rubric->criteria()->delete();

            $sort = 1;
            foreach ($criteriaData as $c) {
                if (!empty(trim($c['title'] ?? ''))) {
                    RubricCriterion::create([
                        'rubric_id' => $rubric->id,
                        'title' => trim($c['title']),
                        'weight_pct' => (float) $c['weight_pct'],
                        'sort_order' => $sort++,
                        'required' => true,
                    ]);
                }
            }
        });

        return back()->with('success', 'Kriteria rubrik penilaian berhasil diperbarui (Total Bobot: 100%).');
    }

    public function toggleLock(Request $request, Competition $competition)
    {
        $actor = Auth::user();
        $isLocking = !$competition->is_locked;
        $reason = $request->input('reason', $isLocking ? 'Kunci nilai oleh Master' : 'Buka kunci nilai untuk perbaikan');

        $competition->update([
            'is_locked' => $isLocking,
            'locked_at' => $isLocking ? now() : null,
            'status' => $isLocking ? 'locked' : 'ongoing',
        ]);

        ScoreAuditLog::create([
            'actor_id' => $actor->id,
            'action' => $isLocking ? 'lock' : 'unlock',
            'reason' => $reason,
            'after_json' => ['is_locked' => $isLocking, 'competition_id' => $competition->id],
        ]);

        $msg = $isLocking ? 'Penilaian lomba berhasil dikunci.' : 'Kunci penilaian lomba dibuka.';
        return back()->with('success', $msg);
    }

    public function publish(Competition $competition)
    {
        $publication = $this->rankingService->publish($competition, Auth::user());
        return back()->with('success', "Hasil {$competition->name} berhasil dipublikasikan (Versi {$publication->version})!");
    }

    /* -------------------------------------------------------------
     * Participants & CSV Import
     * ------------------------------------------------------------- */
    protected function evaluateParticipantEligibility(Participant $participant): array
    {
        $gradeId = $participant->grade_id;
        $gradeName = $participant->gradeLevel ? $participant->gradeLevel->name : 'Belum diisi';

        $competitions = $participant->entries->map(fn($e) => $e->competition)->filter()
            ->merge($participant->teams->map(fn($t) => $t->competition)->filter())
            ->unique('id')
            ->values();

        if ($competitions->isEmpty()) {
            return [
                'status' => 'empty',
                'label' => 'Belum Ada Lomba',
                'is_eligible' => true,
                'mismatched_competition_ids' => [],
                'reasons' => [],
                'keterangan' => 'Belum didaftarkan ke cabang lomba.',
            ];
        }

        $mismatchedIds = [];
        $reasons = [];
        $upwardNotes = [];
        $participantOrder = $participant->gradeLevel?->sort_order;

        foreach ($competitions as $comp) {
            $allowedGrades = $comp->gradeLevels->sortBy('sort_order')->values();
            if ($allowedGrades->isNotEmpty() && (!$gradeId || !$allowedGrades->contains('id', $gradeId))) {
                $allowedText = $this->formatAllowedGradesHuman($allowedGrades);

                if ($gradeId && $participantOrder !== null && $participantOrder < $allowedGrades->min('sort_order')) {
                    // Competing in a higher grade category is allowed -> passes
                    $upwardNotes[] = "Lolos (ikut lomba di atasnya: {$comp->name} untuk {$allowedText}, kelas peserta {$gradeName}).";
                    continue;
                }

                $mismatchedIds[] = $comp->id;
                if (!$gradeId) {
                    $reasons[] = "Lomba {$comp->name} khusus untuk {$allowedText}, sedangkan kelas peserta belum diisi.";
                } else {
                    $reasons[] = "Tidak boleh ikut lomba di bawahnya: {$comp->name} khusus {$allowedText}, sedangkan peserta sudah {$gradeName}.";
                }
            }
        }

        if ($participant->eligibility_override && $competitions->isNotEmpty()) {
            return [
                'status' => 'eligible',
                'is_override' => true,
                'label' => 'Lolos (Izin Khusus)',
                'is_eligible' => true,
                'mismatched_competition_ids' => [],
                'reasons' => [],
                'keterangan' => $participant->eligibility_note ?: 'Diloloskan panitia (izin khusus)',
            ];
        }

        if (!empty($reasons)) {
            return [
                'status' => 'mismatch',
                'is_override' => false,
                'label' => 'Tidak Sesuai',
                'is_eligible' => false,
                'mismatched_competition_ids' => $mismatchedIds,
                'reasons' => $reasons,
                'keterangan' => implode(' ', $reasons),
            ];
        }

        return [
            'status' => 'eligible',
            'is_override' => false,
            'label' => 'Lolos / Sesuai',
            'is_eligible' => true,
            'mismatched_competition_ids' => [],
            'reasons' => [],
            'keterangan' => !empty($upwardNotes) ? implode(' ', $upwardNotes) : 'Sudah sesuai dengan kelasnya',
        ];
    }

    protected function formatAllowedGradesHuman($allowedGrades): string
    {
        $names = $allowedGrades->pluck('name')->values();
        if ($names->count() >= 2 && $names->every(fn($n) => str_starts_with($n, 'Kelas ') && (str_ends_with($n, ' SD') || str_ends_with($n, ' SD/MI')))) {
            $nums = $names->map(fn($n) => (int) preg_replace('/\D+/', '', $n))->values();
            if ($nums->last() - $nums->first() === $nums->count() - 1) {
                return 'Kelas ' . $nums->first() . '–' . $nums->last() . ' SD';
            }
        }

        if ($names->count() === 2) {
            return $names[0] . ' & ' . $names[1];
        }

        return $names->join(', ');
    }

    protected function filteredParticipantsCollection(Request $request, Event $event)
    {
        $query = Participant::with([
            'group',
            'gradeLevel',
            'entries.competition.gradeLevels',
            'teams.competition.gradeLevels',
            'qrToken',
        ])->where('event_id', $event->id);

        if ($request->filled('search')) {
            $q = $request->input('search');
            $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('participant_code', 'like', "%{$q}%");
            });
        }

        if ($request->filled('group_id')) {
            $query->where('group_id', $request->input('group_id'));
        }

        if ($request->filled('competition_id')) {
            $compId = $request->input('competition_id');
            $query->where(function ($sub) use ($compId) {
                $sub->whereHas('entries', function ($eq) use ($compId) {
                    $eq->where('competition_id', $compId);
                })->orWhereHas('teams', function ($tq) use ($compId) {
                    $tq->where('competition_id', $compId);
                });
            });
        }

        $items = $query->latest('id')->get()->map(function (Participant $p) {
            $p->eligibility = $this->evaluateParticipantEligibility($p);
            return $p;
        });

        $eligibilityFilter = $request->input('eligibility');
        if ($eligibilityFilter === 'mismatch') {
            $items = $items->filter(fn($p) => $p->eligibility['status'] === 'mismatch')->values();
        } elseif ($eligibilityFilter === 'eligible') {
            $items = $items->filter(fn($p) => $p->eligibility['status'] === 'eligible')->values();
        } elseif ($eligibilityFilter === 'empty') {
            $items = $items->filter(fn($p) => $p->eligibility['status'] === 'empty')->values();
        }

        return $items;
    }

    public function participants(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();

        $allEventParticipants = Participant::with([
            'group',
            'gradeLevel',
            'entries.competition.gradeLevels',
            'teams.competition.gradeLevels',
        ])->where('event_id', $event->id)->get();

        $mismatchParticipants = $allEventParticipants->map(function (Participant $p) {
            $p->eligibility = $this->evaluateParticipantEligibility($p);
            return $p;
        })->filter(fn($p) => $p->eligibility['status'] === 'mismatch')->values();

        $filtered = $this->filteredParticipantsCollection($request, $event);
        $perPage = 20;
        $currentPage = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();
        $participants = new \Illuminate\Pagination\LengthAwarePaginator(
            $filtered->forPage($currentPage, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $groups = Group::where('event_id', $event->id)->orderBy('name')->get();
        $grades = GradeLevel::where('event_id', $event->id)->orderBy('sort_order')->get();
        $competitions = Competition::where('event_id', $event->id)
            ->where('format', 'individual')
            ->with('gradeLevels')
            ->orderBy('name')
            ->get();
        $teamCompetitions = Competition::where('event_id', $event->id)
            ->where('format', 'team')
            ->orderBy('name')
            ->get();
        $filterCompetitions = Competition::where('event_id', $event->id)
            ->orderBy('name')
            ->get();

        return view('master.participants.index', compact(
            'event',
            'participants',
            'mismatchParticipants',
            'groups',
            'grades',
            'competitions',
            'teamCompetitions',
            'filterCompetitions'
        ));
    }

    public function exportParticipantsPdf(Request $request)
    {
        @ini_set('memory_limit', '256M');

        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        $participants = $this->filteredParticipantsCollection($request, $event);

        $eligibleCount = $participants->filter(fn($p) => $p->eligibility['status'] === 'eligible')->count();
        $mismatchCount = $participants->filter(fn($p) => $p->eligibility['status'] === 'mismatch')->count();
        $emptyCount = $participants->filter(fn($p) => $p->eligibility['status'] === 'empty')->count();

        $filterParts = [];
        $selectedGroup = null;
        $selectedComp = null;
        if ($request->filled('group_id')) {
            $selectedGroup = Group::find($request->input('group_id'));
            if ($selectedGroup) {
                $groupDisplay = $selectedGroup->name . ($selectedGroup->area_name ? ' (' . $selectedGroup->area_name . ')' : '');
                $filterParts[] = 'Kelompok: ' . $groupDisplay;
            }
        }
        if ($request->filled('competition_id')) {
            $selectedComp = Competition::find($request->input('competition_id'));
            if ($selectedComp) $filterParts[] = 'Lomba: ' . $selectedComp->name;
        }
        if ($request->input('eligibility') === 'mismatch') {
            $filterParts[] = 'Status: Tidak Sesuai';
        } elseif ($request->input('eligibility') === 'eligible') {
            $filterParts[] = 'Status: Lolos / Sesuai';
        } elseif ($request->input('eligibility') === 'empty') {
            $filterParts[] = 'Status: Belum Pilih Lomba';
        }
        if ($request->filled('search')) {
            $filterParts[] = 'Cari: "' . $request->input('search') . '"';
        }
        $filterSummary = implode(' | ', $filterParts);

        $groupByTpq = $request->boolean('group_by_tpq');

        $sections = $groupByTpq
            ? $participants->groupBy(fn($p) => $p->group_id ?? 0)
                ->sortBy(fn($items) => $items->first()?->group?->name ?? 'ZZZ')
                ->map(function ($items) {
                    $grp = $items->first()?->group;
                    $title = $grp
                        ? ($grp->name . ($grp->area_name ? ' (' . $grp->area_name . ')' : ''))
                        : 'Tanpa Kelompok / TPQ';

                    return [
                        'title' => $title,
                        'items' => $items->values(),
                        'eligibleCount' => $items->filter(fn($p) => $p->eligibility['status'] === 'eligible')->count(),
                        'mismatchCount' => $items->filter(fn($p) => $p->eligibility['status'] === 'mismatch')->count(),
                        'emptyCount' => $items->filter(fn($p) => $p->eligibility['status'] === 'empty')->count(),
                    ];
                })->values()
            : collect([[
                'title' => null,
                'items' => $participants->values(),
                'eligibleCount' => $eligibleCount,
                'mismatchCount' => $mismatchCount,
                'emptyCount' => $emptyCount,
            ]]);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('master.participants.pdf', compact(
            'event',
            'sections',
            'groupByTpq',
            'filterSummary'
        ))->setPaper('a4', 'landscape');

        $nameParts = ['Data_Peserta'];
        if ($request->input('eligibility') === 'mismatch') {
            $nameParts[] = 'Tidak_Sesuai';
        } elseif ($request->input('eligibility') === 'eligible') {
            $nameParts[] = 'Lolos_Sesuai';
        } elseif ($request->input('eligibility') === 'empty') {
            $nameParts[] = 'Belum_Pilih_Lomba';
        }

        $sanitize = fn(string $val): string => trim((string) preg_replace('/[^A-Za-z0-9()_-]+/', '_', $val), '_');

        if ($selectedGroup) {
            $label = $selectedGroup->name . ($selectedGroup->area_name ? ' (' . $selectedGroup->area_name . ')' : '');
            $nameParts[] = $sanitize($label);
        } elseif ($groupByTpq) {
            $nameParts[] = 'Semua_TPQ_dan_Kelompok';
        } else {
            $nameParts[] = 'Semua_TPQ';
        }

        if ($selectedComp) {
            $nameParts[] = $sanitize($selectedComp->name);
        }

        $filename = implode('_', array_filter($nameParts)) . '.pdf';

        return $pdf->download($filename);
    }

    public function storeParticipant(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'group_id' => ['required', 'exists:groups,id'],
            'grade_id' => ['nullable', 'exists:grade_levels,id'],
            'gender' => ['required', 'in:L,P'],
            'competitions' => ['nullable', 'array'],
            'team_competitions' => ['nullable', 'array'],
        ]);

        $nextCodeNum = Participant::where('event_id', $event->id)->count() + 1;
        do {
            $code = sprintf('FAS-%s-%04d', $event->year, $nextCodeNum++);
        } while (Participant::where('event_id', $event->id)->where('participant_code', $code)->exists());

        $participant = Participant::create([
            'event_id' => $event->id,
            'group_id' => $data['group_id'],
            'grade_id' => $data['grade_id'],
            'participant_code' => $code,
            'name' => $data['name'],
            'gender' => $data['gender'],
            'active' => true,
        ]);

        // Generate QR
        $this->qrService->getOrCreateForParticipant($participant);

        // Assign to competitions
        if (!empty($data['competitions'])) {
            foreach ($data['competitions'] as $compId) {
                $queue = Entry::where('competition_id', $compId)->count() + 1;
                Entry::create([
                    'event_id' => $event->id,
                    'competition_id' => $compId,
                    'participant_id' => $participant->id,
                    'queue_number' => $queue,
                    'status' => 'registered',
                ]);
            }
        }

        if (!empty($data['team_competitions'])) {
            $this->syncParticipantTeamCompetitions($participant, $data['team_competitions']);
        }

        return redirect()->route('master.participants')->with('success', "Peserta {$participant->name} ({$participant->participant_code}) berhasil didaftarkan.");
    }

    public function toggleParticipantEligibility(Request $request, Participant $participant)
    {
        $newState = !$participant->eligibility_override;
        $participant->update([
            'eligibility_override' => $newState,
            'eligibility_note' => $newState
                ? ($request->input('note') ?: 'Diloloskan panitia (izin khusus)')
                : null,
        ]);

        $msg = $newState
            ? "Peserta {$participant->name} berhasil diloloskan (Izin Khusus)."
            : "Status izin khusus untuk {$participant->name} dibatalkan.";

        return back()->with('success', $msg);
    }

    public function updateParticipant(Request $request, Participant $participant)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'group_id' => ['required', 'exists:groups,id'],
            'grade_id' => ['nullable', 'exists:grade_levels,id'],
            'gender' => ['required', 'in:L,P'],
            'active' => ['nullable', 'boolean'],
            'competitions' => ['nullable', 'array'],
            'team_competitions' => ['nullable', 'array'],
        ]);

        DB::transaction(function () use ($participant, $data, $request) {
            $participant->update([
                'name' => $data['name'],
                'group_id' => $data['group_id'],
                'grade_id' => $data['grade_id'] ?? null,
                'gender' => $data['gender'],
                'active' => $request->boolean('active', true),
            ]);

            // Sync competitions
            $selectedCompIds = $data['competitions'] ?? [];
            $existingEntries = $participant->entries()->get()->keyBy('competition_id');

            // Add new entries
            foreach ($selectedCompIds as $compId) {
                if (!$existingEntries->has($compId)) {
                    $queue = Entry::where('competition_id', $compId)->count() + 1;
                    Entry::create([
                        'event_id' => $participant->event_id,
                        'competition_id' => $compId,
                        'participant_id' => $participant->id,
                        'queue_number' => $queue,
                        'status' => 'registered',
                    ]);
                }
            }

            // Remove unselected entries if no scores yet
            foreach ($existingEntries as $compId => $entry) {
                if (!in_array($compId, $selectedCompIds)) {
                    if ($entry->scoreSubmissions()->count() === 0) {
                        $entry->delete();
                    }
                }
            }

            $this->syncParticipantTeamCompetitions($participant->fresh(), $data['team_competitions'] ?? []);
        });

        return redirect()->route('master.participants')->with('success', "Data peserta {$participant->name} ({$participant->participant_code}) berhasil diperbarui.");
    }

    protected function syncParticipantTeamCompetitions(Participant $participant, array $selectedTeamCompIds): void
    {
        $selectedIds = array_map('intval', $selectedTeamCompIds);

        // Detach from teams in unselected competitions or outdated groups
        $existingLinks = TeamMember::with('team')->where('participant_id', $participant->id)->get();
        foreach ($existingLinks as $link) {
            if (!$link->team || !in_array((int) $link->team->competition_id, $selectedIds, true) || (int) $link->team->group_id !== (int) $participant->group_id) {
                $link->delete();
            }
        }

        if (empty($selectedIds)) {
            return;
        }

        $group = Group::find($participant->group_id);
        foreach ($selectedIds as $compId) {
            $comp = Competition::where('id', $compId)->where('format', 'team')->first();
            if (!$comp || !$group) {
                continue;
            }

            $team = Team::where('event_id', $participant->event_id)
                ->where('competition_id', $comp->id)
                ->where('group_id', $group->id)
                ->first();

            if (!$team) {
                $prefix = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $comp->name), 0, 3));
                $num = Team::where('competition_id', $comp->id)->count() + 1;
                do {
                    $code = sprintf('TIM-%s-%02d', $prefix ?: 'TIM', $num++);
                } while (Team::where('event_id', $participant->event_id)->where('team_code', $code)->exists());

                $team = Team::create([
                    'event_id' => $participant->event_id,
                    'competition_id' => $comp->id,
                    'group_id' => $group->id,
                    'team_code' => $code,
                    'name' => 'Tim ' . $comp->name . ' ' . $group->name,
                ]);
                $this->qrService->getOrCreateForTeam($team);
            }

            TeamMember::firstOrCreate(
                ['team_id' => $team->id, 'participant_id' => $participant->id],
                ['membership_status' => 'active']
            );

            Entry::firstOrCreate(
                ['competition_id' => $comp->id, 'team_id' => $team->id],
                [
                    'event_id' => $participant->event_id,
                    'queue_number' => Entry::where('competition_id', $comp->id)->count() + 1,
                    'status' => 'registered',
                ]
            );
        }
    }

    public function destroyParticipant(Participant $participant)
    {
        $name = $participant->name;
        $code = $participant->participant_code;

        $participant->delete();

        return redirect()->route('master.participants')->with('success', "Peserta {$name} ({$code}) berhasil dihapus.");
    }

    /* -------------------------------------------------------------
     * Kelompok / TPQ Management
     * ------------------------------------------------------------- */
    public function storeGroup(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
        ]);

        $code = !empty($data['code']) 
            ? strtoupper(trim($data['code'])) 
            : strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $data['name']), 0, 4) . '-' . rand(10, 99));

        Group::create([
            'event_id' => $event->id,
            'name' => trim($data['name']),
            'code' => $code,
        ]);

        return redirect()->back()->with('success', "Kelompok / TPQ '{$data['name']}' berhasil ditambahkan.");
    }

    public function updateGroup(Request $request, Group $group)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
        ]);

        $group->update([
            'name' => trim($data['name']),
            'code' => !empty($data['code']) ? strtoupper(trim($data['code'])) : $group->code,
        ]);

        return redirect()->back()->with('success', "Kelompok / TPQ '{$group->name}' berhasil diperbarui.");
    }

    public function destroyGroup(Group $group)
    {
        $participantCount = $group->participants()->count();
        $teamCount = $group->teams()->count();

        if ($participantCount > 0 || $teamCount > 0) {
            return redirect()->back()->with('error', "Gagal menghapus: Kelompok / TPQ '{$group->name}' masih memiliki {$participantCount} peserta dan {$teamCount} tim terdaftar.");
        }

        $name = $group->name;
        $group->delete();

        return redirect()->back()->with('success', "Kelompok / TPQ '{$name}' berhasil dihapus.");
    }

    /* -------------------------------------------------------------
     * Tingkat Kelas Management
     * ------------------------------------------------------------- */
    public function storeGradeLevel(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $code = !empty($data['code']) 
            ? strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', str_replace([' ', '-'], '_', $data['code'])))
            : strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', str_replace([' ', '-'], '_', $data['name'])));

        $maxSort = GradeLevel::where('event_id', $event->id)->max('sort_order') ?? 0;

        GradeLevel::create([
            'event_id' => $event->id,
            'name' => trim($data['name']),
            'code' => $code,
            'sort_order' => $data['sort_order'] ?? ($maxSort + 1),
        ]);

        return redirect()->back()->with('success', "Tingkat Kelas '{$data['name']}' berhasil ditambahkan.");
    }

    public function updateGradeLevel(Request $request, GradeLevel $gradeLevel)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $gradeLevel->update([
            'name' => trim($data['name']),
            'code' => !empty($data['code']) ? strtoupper(trim($data['code'])) : $gradeLevel->code,
            'sort_order' => $data['sort_order'] ?? $gradeLevel->sort_order,
        ]);

        return redirect()->back()->with('success', "Tingkat Kelas '{$gradeLevel->name}' berhasil diperbarui.");
    }

    public function destroyGradeLevel(GradeLevel $gradeLevel)
    {
        $participantCount = $gradeLevel->participants()->count();
        if ($participantCount > 0) {
            return redirect()->back()->with('error', "Gagal menghapus: Tingkat Kelas '{$gradeLevel->name}' masih digunakan oleh {$participantCount} peserta.");
        }

        $name = $gradeLevel->name;
        $gradeLevel->delete();

        return redirect()->back()->with('success', "Tingkat Kelas '{$name}' berhasil dihapus.");
    }

    public function importParticipants(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();

        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt'],
        ]);

        $content = file_get_contents($request->file('file')->getRealPath());
        $rows = $this->importExportService->parseCsv($content);

        if (empty($rows)) {
            return back()->with('error', 'File CSV kosong atau format tidak sesuai.');
        }

        $res = $this->importExportService->importParticipants($event, $rows);

        if (!$res['success']) {
            return back()->with('error', $res['message']);
        }

        $msg = "Impor selesai: {$res['created']} peserta baru dibuat, {$res['updated']} peserta diperbarui, {$res['entries_created']} pendaftaran lomba ditambahkan.";
        return redirect()->route('master.participants')->with('success', $msg);
    }

    /* -------------------------------------------------------------
     * Print QR Badges / ID Cards
     * ------------------------------------------------------------- */
    public function printQr(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();

        $groups = Group::where('event_id', $event->id)
            ->withCount(['participants' => function ($q) {
                $q->where('active', true);
            }])
            ->orderBy('name')
            ->get();

        $selectedGroupId = $request->filled('group_id') ? (int) $request->input('group_id') : null;
        $selectedGroup = $selectedGroupId ? $groups->firstWhere('id', $selectedGroupId) : null;
        $selectedParticipantId = $request->filled('participant_id') ? (int) $request->input('participant_id') : null;

        $sizePresets = [
            '95x65' => ['label' => '9,5 × 6,5 cm (Plastik A2 / BIG-802 • 8/A4)', 'w' => 95, 'h' => 65],
            '90x55' => ['label' => '9 × 5,5 cm (Name Tag Peniti • 8/A4)', 'w' => 90, 'h' => 55],
            '95x60' => ['label' => '9,5 × 6 cm (Name Tag Sedang • 8/A4)', 'w' => 95, 'h' => 60],
            '85x54' => ['label' => '8,5 × 5,4 cm (ID Card / KTP • 8/A4)', 'w' => 85, 'h' => 54],
        ];
        $selectedSize = array_key_exists((string) $request->input('size'), $sizePresets)
            ? (string) $request->input('size')
            : '95x65';

        $query = Participant::with(['group', 'gradeLevel', 'entries.competition'])
            ->where('event_id', $event->id)
            ->where('active', true)
            ->orderBy('participant_code')
            ->orderBy('name');

        if ($selectedGroupId) {
            $query->where('group_id', $selectedGroupId);
        }

        if ($selectedParticipantId) {
            $query->where('id', $selectedParticipantId);
        }

        $participants = $query->get()->map(function ($p) {
            $qrToken = $this->qrService->getOrCreateForParticipant($p);
            return [
                'type' => 'participant',
                'name' => $p->name,
                'code' => $p->participant_code,
                'group' => $p->group ? $p->group->name : '-',
                'grade' => $p->gradeLevel ? $p->gradeLevel->name : '-',
                'comps' => $p->entries->pluck('competition.name')->filter()->implode(', '),
                'qr_svg' => $this->qrService->renderSvg($qrToken->token_plain, 140),
            ];
        });

        // Teams: honor group filter and omit unrelated teams when printing a single participant
        $teams = collect();
        if (!$selectedParticipantId) {
            $teamQuery = Team::with(['group', 'competition', 'members'])
                ->where('event_id', $event->id)
                ->orderBy('team_code');

            if ($selectedGroupId) {
                $teamQuery->where('group_id', $selectedGroupId);
            }

            $teams = $teamQuery->get()->map(function ($t) {
                $qrToken = $this->qrService->getOrCreateForTeam($t);
                return [
                    'type' => 'team',
                    'name' => $t->name,
                    'code' => $t->team_code,
                    'group' => $t->group ? $t->group->name : '-',
                    'grade' => 'Beregu',
                    'comps' => $t->competition ? $t->competition->name : '-',
                    'qr_svg' => $this->qrService->renderSvg($qrToken->token_plain, 140),
                ];
            });
        }

        $badges = $participants->concat($teams)->values();

        return view('master.print-qr', compact(
            'event',
            'badges',
            'groups',
            'selectedGroupId',
            'selectedGroup',
            'selectedParticipantId',
            'sizePresets',
            'selectedSize'
        ));
    }

    /* -------------------------------------------------------------
     * Judges & Assignments
     * ------------------------------------------------------------- */
    public function judges()
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        $judges = User::where('role', 'judge')
            ->with(['judgeAssignments.competition'])
            ->orderBy('name')
            ->get();
        $competitions = Competition::where('event_id', $event->id)->orderBy('name')->get();

        return view('master.judges.index', compact('event', 'judges', 'competitions'));
    }

    protected function normalizePhone(string $raw): string
    {
        $phone = preg_replace('/[\s-]+/', '', trim($raw));
        if (str_starts_with($phone, '+62')) {
            $phone = '0' . substr($phone, 3);
        }
        return $phone;
    }

    public function storeJudge(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();

        $normalizedPhone = $this->normalizePhone((string) $request->input('phone', ''));
        $request->merge(['phone' => $normalizedPhone]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'unique:users,phone'],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        // Jika password dikosongkan, gunakan Nomor HP sebagai username & password default
        $rawPassword = !empty($data['password']) ? $data['password'] : $data['phone'];

        $judge = User::create([
            'name' => trim($data['name']),
            'phone' => $data['phone'],
            'password' => Hash::make($rawPassword),
            'role' => 'judge',
            'status' => 'active',
        ]);

        if ($event) {
            \App\Models\EventUser::firstOrCreate(
                ['event_id' => $event->id, 'user_id' => $judge->id],
                ['event_role' => 'judge']
            );
        }

        return redirect()->route('master.judges')->with('success', "Akun juri '{$judge->name}' berhasil dibuat (Login & Password: {$judge->phone}).");
    }

    public function updateJudge(Request $request, User $judge)
    {
        if ($judge->role !== 'judge') {
            abort(403, 'Hanya akun juri yang dapat diubah di menu ini.');
        }

        $normalizedPhone = $this->normalizePhone((string) $request->input('phone', ''));
        $request->merge(['phone' => $normalizedPhone]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'unique:users,phone,' . $judge->id],
            'password' => ['nullable', 'string', 'min:6'],
            'status' => ['required', 'in:active,inactive'],
        ]);

        $updatePayload = [
            'name' => trim($data['name']),
            'phone' => $data['phone'],
            'status' => $data['status'],
        ];

        $syncedToPhone = false;
        if (!empty($data['password'])) {
            $updatePayload['password'] = Hash::make($data['password']);
        } elseif ($request->boolean('sync_password_phone')) {
            $updatePayload['password'] = Hash::make($data['phone']);
            $syncedToPhone = true;
        }

        $judge->update($updatePayload);

        $msg = "Data juri '{$judge->name}' berhasil diperbarui.";
        if ($syncedToPhone) {
            $msg .= " Password otomatis disamakan dengan Nomor HP ({$judge->phone}).";
        }

        return redirect()->route('master.judges')->with('success', $msg);
    }

    public function destroyJudge(User $judge)
    {
        if ($judge->role !== 'judge') {
            abort(403, 'Hanya akun juri yang dapat dihapus di menu ini.');
        }

        $assignmentIds = $judge->judgeAssignments()->pluck('id');
        $hasScores = ScoreSubmission::whereIn('assignment_id', $assignmentIds)->exists();

        if ($hasScores) {
            return redirect()->back()->with('error', "Gagal menghapus: Juri '{$judge->name}' sudah menginput nilai peserta. Anda bisa menonaktifkan akun melalui Edit Juri.");
        }

        $name = $judge->name;
        DB::transaction(function () use ($judge) {
            $judge->judgeAssignments()->delete();
            $judge->eventUsers()->delete();
            $judge->delete();
        });

        return redirect()->route('master.judges')->with('success', "Akun juri '{$name}' berhasil dihapus.");
    }

    public function assignJudge(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();

        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'competition_id' => ['required', 'exists:competitions,id'],
            'can_score' => ['nullable', 'boolean'],
            'can_view_peer_scores' => ['nullable', 'boolean'],
            'required_for_completion' => ['nullable', 'boolean'],
        ]);

        JudgeAssignment::updateOrCreate(
            [
                'event_id' => $event->id,
                'user_id' => $data['user_id'],
                'competition_id' => $data['competition_id'],
            ],
            [
                'can_view_participants' => true,
                'can_view_scores' => true,
                'can_score' => $request->boolean('can_score', true),
                'can_view_peer_scores' => $request->boolean('can_view_peer_scores', false),
                'required_for_completion' => $request->boolean('required_for_completion', true),
                'active' => true,
            ]
        );

        return back()->with('success', 'Penugasan dan izin juri berhasil disimpan.');
    }

    public function revokeJudgeAssignment(JudgeAssignment $assignment)
    {
        $assignment->delete();
        return back()->with('success', 'Penugasan juri berhasil dicabut.');
    }

    /* -------------------------------------------------------------
     * Queue & Status Management
     * ------------------------------------------------------------- */
    public function queue(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        $competitions = Competition::where('event_id', $event->id)->get();

        $selectedComp = null;
        $entries = collect();

        if ($request->filled('competition_id')) {
            $selectedComp = Competition::find($request->input('competition_id'));
            if ($selectedComp) {
                $entries = $selectedComp->entries()
                    ->with(['participant.group', 'team.group'])
                    ->orderByRaw("CASE 
                        WHEN status = 'performing' THEN 1 
                        WHEN status = 'called' THEN 2 
                        WHEN status = 'queued' THEN 3 
                        WHEN status = 'registered' THEN 4 
                        ELSE 5 END")
                    ->orderBy('queue_number')
                    ->get();
            }
        } elseif ($competitions->isNotEmpty()) {
            return redirect()->route('master.queue', ['competition_id' => $competitions->first()->id]);
        }

        return view('master.queue.index', compact('event', 'competitions', 'selectedComp', 'entries'));
    }

    public function updateQueueStatus(Request $request, Entry $entry)
    {
        $request->validate([
            'status' => ['required', 'in:registered,queued,called,performing,completed,disqualified,no_show'],
        ]);

        $entry->update(['status' => $request->input('status')]);

        return back()->with('success', "Status {$entry->display_name} diubah menjadi {$entry->status}.");
    }

    /* -------------------------------------------------------------
     * Score Monitoring Matrix & Audit Logs
     * ------------------------------------------------------------- */
    public function scoresMonitoring(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        $competitions = Competition::where('event_id', $event->id)->get();

        $selectedComp = null;
        $matrix = [];
        $judges = collect();

        if ($request->filled('competition_id')) {
            $selectedComp = Competition::with(['judgeAssignments.user', 'activeRubric.criteria', 'activeRubric.ratingOptions'])->find($request->input('competition_id'));
            if ($selectedComp) {
                $judges = $selectedComp->judgeAssignments()->where('active', true)->with('user')->get();
                $entries = $selectedComp->entries()->with([
                    'participant.group', 
                    'team.group', 
                    'scoreSubmissions.items.criterion',
                    'scoreSubmissions.items.ratingOption',
                    'scoreSubmissions.assignment.user'
                ])->get();

                foreach ($entries as $entry) {
                    $finalScore = $this->scoringService->getFinalScore($entry);
                    $judgeScores = [];
                    foreach ($judges as $ja) {
                        $sub = $entry->scoreSubmissions->firstWhere('assignment_id', $ja->id);
                        $judgeScores[$ja->id] = $sub ? [
                            'submission_id' => $sub->id,
                            'judge_name' => $ja->user->name,
                            'score_total' => (float) $sub->score_total,
                            'status' => $sub->status,
                            'notes' => $sub->notes,
                            'submitted_at' => ($submittedWita = \App\Models\Event::formatWita($sub->submitted_at)) ? $submittedWita . ' WITA' : null,
                            'items' => $sub->items->map(function ($it) {
                                return [
                                    'title' => $it->criterion ? $it->criterion->title : '-',
                                    'weight_pct' => $it->criterion ? (float)$it->criterion->weight_pct : 0,
                                    'rating_label' => $it->ratingOption ? $it->ratingOption->label : '-',
                                    'numeric_value' => (float)$it->numeric_value,
                                    'weighted_score' => (float)$it->weighted_score,
                                    'comment' => $it->comment,
                                ];
                            })->values()->toArray(),
                        ] : null;
                    }

                    $matrix[] = [
                        'entry' => $entry,
                        'name' => $entry->display_name,
                        'code' => $entry->entity_code,
                        'group' => $entry->group ? $entry->group->name : '-',
                        'status' => $entry->status,
                        'final_score' => $finalScore['final_score'],
                        'is_complete' => $finalScore['is_complete'],
                        'judge_scores' => $judgeScores,
                    ];
                }
            }
        } elseif ($competitions->isNotEmpty()) {
            return redirect()->route('master.scores', ['competition_id' => $competitions->first()->id]);
        }

        return view('master.scores.monitoring', compact('event', 'competitions', 'selectedComp', 'judges', 'matrix'));
    }

    /* -------------------------------------------------------------
     * Reports & Exports
     * ------------------------------------------------------------- */
    public function reports(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        $competitions = Competition::where('event_id', $event->id)->with('latestPublication')->get();
        $groupStandings = $this->rankingService->getGroupChampionStandings($event);

        return view('master.reports.index', compact('event', 'competitions', 'groupStandings'));
    }

    public function exportCompetitionCsv(Competition $competition)
    {
        $leaderboard = $this->rankingService->getLeaderboard($competition);

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"Rekap_Nilai_{$competition->name}.csv\"",
        ];

        $callback = function () use ($leaderboard, $competition) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Cabang Lomba:', $competition->name]);
            fputcsv($handle, ['Tanggal Cetak:', now()->format('Y-m-d H:i:s')]);
            fputcsv($handle, []);
            fputcsv($handle, ['Peringkat', 'Penghargaan', 'Kode Peserta/Tim', 'Nama', 'Kelompok / Kafilah', 'Status', 'Total Nilai', 'Poin Kafilah']);

            foreach ($leaderboard as $row) {
                fputcsv($handle, [
                    $row['rank'] ?? '-',
                    $row['award_label'] ?? '-',
                    $row['code'],
                    $row['name'],
                    $row['group'],
                    $row['status'],
                    $row['final_score'],
                    $row['group_points'],
                ]);
            }
            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /* -------------------------------------------------------------
     * Certificate / Piagam Penghargaan
     * ------------------------------------------------------------- */
    public function certificates(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        $setting = EventSetting::firstOrCreate(['event_id' => $event->id]);
        $template = $setting->getCertificateTemplate();

        $competitions = Competition::where('event_id', $event->id)->get();
        $groups = Group::where('event_id', $event->id)->get();

        $selectedCompId = $request->input('competition_id');
        $recipientType = $request->input('type', 'all');
        $search = $request->input('search');

        $recipients = $this->collectCertificateRecipients($event, $selectedCompId, $recipientType, $search);

        return view('master.certificates.index', compact(
            'event',
            'setting',
            'template',
            'competitions',
            'groups',
            'recipients',
            'selectedCompId',
            'recipientType',
            'search'
        ));
    }

    public function saveCertificateTemplate(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        $setting = EventSetting::firstOrCreate(['event_id' => $event->id]);

        $raw = $request->has('template') ? $request->input('template') : $request->all();

        $validator = validator($raw, [
            'background_image' => 'nullable|string',
            'paper_size' => 'nullable|string',
            'orientation' => 'nullable|string',
            'fields' => 'required|array',
        ]);

        $data = $validator->validate();

        $defaults = EventSetting::defaultCertificateTemplate();
        $normalizedFields = [];
        foreach ($data['fields'] as $key => $field) {
            $base = $defaults['fields'][$key] ?? [];
            $normalizedFields[$key] = array_merge($base, $field, [
                'x' => (float) ($field['x'] ?? ($base['x'] ?? 50)),
                'y' => (float) ($field['y'] ?? ($base['y'] ?? 50)),
                'font_size' => (int) ($field['font_size'] ?? ($base['font_size'] ?? 24)),
                'font_style' => (string) ($field['font_style'] ?? ($base['font_style'] ?? 'normal')),
                'stroke_color' => (string) ($field['stroke_color'] ?? ($base['stroke_color'] ?? '')),
                'stroke_width' => (float) ($field['stroke_width'] ?? ($base['stroke_width'] ?? 0)),
                'prefix' => (string) ($field['prefix'] ?? ''),
                'enabled' => filter_var($field['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ]);
        }

        $currentConfig = $setting->config_json ?? [];
        $currentConfig['certificate_template'] = [
            'background_image' => $data['background_image'] ?? ($currentConfig['certificate_template']['background_image'] ?? $defaults['background_image']),
            'paper_size' => $data['paper_size'] ?? 'a4',
            'orientation' => $data['orientation'] ?? 'landscape',
            'fields' => $normalizedFields,
        ];

        $setting->config_json = $currentConfig;
        $setting->save();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Template dan posisi area sertifikat berhasil disimpan.']);
        }

        return redirect()->back()->with('success', 'Template dan posisi area sertifikat berhasil disimpan.');
    }

    public function uploadCertificateBackground(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        $setting = EventSetting::firstOrCreate(['event_id' => $event->id]);

        $request->validate([
            'background' => 'required|image|mimes:jpeg,png,jpg|max:10240',
        ]);

        $file = $request->file('background');
        $uploadDir = public_path('uploads/certificates');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($uploadDir);
        $filename = 'cert_bg_' . time() . '_' . Str::random(8) . '.' . $file->getClientOriginalExtension();
        $file->move($uploadDir, $filename);

        $bgUrl = '/uploads/certificates/' . $filename;

        $currentConfig = $setting->config_json ?? [];
        $certTemplate = $currentConfig['certificate_template'] ?? EventSetting::defaultCertificateTemplate();
        $certTemplate['background_image'] = $bgUrl;
        $currentConfig['certificate_template'] = $certTemplate;

        $setting->config_json = $currentConfig;
        $setting->save();

        return redirect()->back()->with('success', 'Gambar template sertifikat baru berhasil diunggah.');
    }

    public function resetCertificateTemplate(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        $setting = EventSetting::firstOrCreate(['event_id' => $event->id]);

        $currentConfig = $setting->config_json ?? [];
        $currentConfig['certificate_template'] = EventSetting::defaultCertificateTemplate();
        $setting->config_json = $currentConfig;
        $setting->save();

        return redirect()->back()->with('success', 'Template sertifikat berhasil di-reset ke contoh bawaan resmi A4 FAS 2026.');
    }

    public function printCertificates(Request $request)
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        $setting = EventSetting::firstOrCreate(['event_id' => $event->id]);
        $template = $setting->getCertificateTemplate();

        $selectedCompId = $request->input('competition_id');
        $recipientType = $request->input('type', 'all');
        $search = $request->input('search');
        $singleEntryId = $request->input('entry_id');
        $singleParticipantId = $request->input('participant_id');

        $recipients = $this->collectCertificateRecipients($event, $selectedCompId, $recipientType, $search);

        if ($singleEntryId) {
            $recipients = array_values(array_filter($recipients, fn($r) => ($r['entry_id'] ?? null) == $singleEntryId));
        } elseif ($singleParticipantId) {
            $recipients = array_values(array_filter($recipients, fn($r) => ($r['participant_id'] ?? null) == $singleParticipantId));
        }

        return view('master.certificates.print', compact('event', 'template', 'recipients'));
    }

    protected function collectCertificateRecipients($event, $competitionId = null, $type = 'all', $search = null): array
    {
        $compQuery = Competition::where('event_id', $event->id);
        if ($competitionId) {
            $compQuery->where('id', $competitionId);
        }
        $competitions = $compQuery->get();

        $recipients = [];
        $certNum = 1;

        foreach ($competitions as $comp) {
            $leaderboard = $this->rankingService->getLeaderboard($comp);

            foreach ($leaderboard as $row) {
                $isWinner = !empty($row['rank']) && $row['rank'] <= 6 && !empty($row['award_label']);

                if ($type === 'winners' && !$isWinner) {
                    continue;
                }
                if ($type === 'participants' && $isWinner) {
                    continue;
                }

                $name = $row['name'] ?? '-';
                $groupName = $row['group'] ?? $row['group_name'] ?? '-';

                if ($search) {
                    $s = strtolower($search);
                    if (strpos(strtolower($name), $s) === false && strpos(strtolower($groupName), $s) === false) {
                        continue;
                    }
                }

                $awardText = $isWinner ? strtoupper($row['award_label']) : 'PESERTA';

                $recipients[] = [
                    'id' => 'entry_' . $row['entry']->id,
                    'entry_id' => $row['entry']->id,
                    'participant_id' => $row['entry']->participant_id,
                    'team_id' => $row['entry']->team_id,
                    'name' => $name,
                    'award' => $awardText,
                    'is_winner' => $isWinner,
                    'rank' => $row['rank'] ?? null,
                    'competition' => $comp->name,
                    'group' => $groupName,
                    'code' => $row['entry']->participant ? $row['entry']->participant->participant_code : ($row['entry']->team ? $row['entry']->team->team_code : '-'),
                    'certificate_number' => sprintf('%03d/FAS-LBK/XII/2026', $certNum++),
                ];
            }
        }

        if (!$competitionId && $type !== 'winners') {
            $unregisteredParticipants = Participant::where('event_id', $event->id)
                ->whereDoesntHave('entries')
                ->with('group')
                ->get();

            foreach ($unregisteredParticipants as $p) {
                if ($search) {
                    $s = strtolower($search);
                    if (strpos(strtolower($p->name), $s) === false && (!$p->group || strpos(strtolower($p->group->name), $s) === false)) {
                        continue;
                    }
                }

                $recipients[] = [
                    'id' => 'part_' . $p->id,
                    'entry_id' => null,
                    'participant_id' => $p->id,
                    'team_id' => null,
                    'name' => $p->name,
                    'award' => 'PESERTA',
                    'is_winner' => false,
                    'rank' => null,
                    'competition' => 'Festival Anak Sholeh 2026',
                    'group' => $p->group ? $p->group->name : '-',
                    'code' => $p->participant_code,
                    'certificate_number' => sprintf('%03d/FAS-LBK/XII/2026', $certNum++),
                ];
            }
        }

        return $recipients;
    }
}
