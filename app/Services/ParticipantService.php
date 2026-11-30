<?php

namespace App\Services;

use App\Models\Competition;
use App\Models\Entry;
use App\Models\Event;
use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\Participant;
use App\Models\Team;
use App\Models\TeamMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ParticipantService
{
    public function __construct(protected QrService $qrService)
    {
    }

    /**
     * Evaluate a participant's competition eligibility against grade rules.
     */
    public function evaluateEligibility(Participant $participant): array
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

    public function formatAllowedGradesHuman($allowedGrades): string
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

    /**
     * Check whether a grade level may join a competition (exact match, open, or higher category allowed; downward rejected).
     */
    public function classifyCompetitionForGrade(Competition $competition, ?GradeLevel $grade): array
    {
        $allowedGrades = $competition->gradeLevels->sortBy('sort_order')->values();

        if ($allowedGrades->isEmpty()) {
            return ['allowed' => true, 'relation' => 'open', 'reason' => null];
        }

        $allowedText = $this->formatAllowedGradesHuman($allowedGrades);

        if (!$grade) {
            return [
                'allowed' => false,
                'relation' => 'no_grade',
                'reason' => "Lomba {$competition->name} khusus untuk {$allowedText}, silakan pilih tingkat kelas peserta.",
            ];
        }

        if ($allowedGrades->contains('id', $grade->id)) {
            return ['allowed' => true, 'relation' => 'match', 'reason' => null];
        }

        if ($grade->sort_order < $allowedGrades->min('sort_order')) {
            return ['allowed' => true, 'relation' => 'upward', 'reason' => null];
        }

        return [
            'allowed' => false,
            'relation' => 'downward',
            'reason' => "Tidak boleh ikut lomba di bawahnya: {$competition->name} khusus {$allowedText}, sedangkan peserta {$grade->name}.",
        ];
    }

    /**
     * Enforce grade-level competition rules for teacher submissions.
     *
     * @throws ValidationException
     */
    public function validateCompetitionsForTeacher(
        Event $event,
        ?GradeLevel $grade,
        array $individualCompIds,
        array $teamCompIds,
        ?Participant $existingParticipant = null
    ): void {
        $competitions = Competition::with('gradeLevels')
            ->where('event_id', $event->id)
            ->get()
            ->keyBy('id');

        $existingCompIds = collect();
        $scoredCompIds = collect();
        if ($existingParticipant) {
            $existingParticipant->loadMissing(['entries.scoreSubmissions', 'teams']);
            $existingCompIds = $existingParticipant->entries->pluck('competition_id')
                ->merge($existingParticipant->teams->pluck('competition_id'))
                ->filter()
                ->map(fn($id) => (int) $id)
                ->unique()
                ->values();
            $scoredCompIds = $existingParticipant->entries
                ->filter(fn($entry) => $entry->scoreSubmissions->isNotEmpty())
                ->pluck('competition_id')
                ->map(fn($id) => (int) $id);
        }

        $errors = [];

        foreach (array_unique(array_map('intval', $individualCompIds)) as $compId) {
            $comp = $competitions->get($compId);
            if (!$comp || $comp->format !== 'individual') {
                $errors[] = 'Cabang lomba individu yang dipilih tidak valid untuk event ini.';
                continue;
            }
            $this->checkTeacherCompetitionRule($comp, $grade, $existingParticipant, $existingCompIds, $scoredCompIds, $errors);
        }

        foreach (array_unique(array_map('intval', $teamCompIds)) as $compId) {
            $comp = $competitions->get($compId);
            if (!$comp || $comp->format !== 'team') {
                $errors[] = 'Cabang lomba beregu yang dipilih tidak valid untuk event ini.';
                continue;
            }
            $this->checkTeacherCompetitionRule($comp, $grade, $existingParticipant, $existingCompIds, $scoredCompIds, $errors);
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages(['competitions' => $errors]);
        }
    }

    protected function checkTeacherCompetitionRule(
        Competition $comp,
        ?GradeLevel $grade,
        ?Participant $existingParticipant,
        Collection $existingCompIds,
        Collection $scoredCompIds,
        array &$errors
    ): void {
        $check = $this->classifyCompetitionForGrade($comp, $grade);
        if ($check['allowed']) {
            return;
        }

        // Preserve existing Master special approval or already-scored entries if already attached
        $alreadyAttached = $existingCompIds->contains($comp->id);
        $hasMasterOverride = $existingParticipant && $existingParticipant->eligibility_override;
        if ($alreadyAttached && ($hasMasterOverride || $scoredCompIds->contains($comp->id))) {
            return;
        }

        $errors[] = $check['reason'];
    }

    public function createParticipant(Event $event, array $data): Participant
    {
        return DB::transaction(function () use ($event, $data) {
            $nextCodeNum = Participant::where('event_id', $event->id)->count() + 1;
            do {
                $code = sprintf('FAS-%s-%04d', $event->year, $nextCodeNum++);
            } while (Participant::where('event_id', $event->id)->where('participant_code', $code)->exists());

            $participant = Participant::create([
                'event_id' => $event->id,
                'group_id' => $data['group_id'],
                'grade_id' => $data['grade_id'] ?? null,
                'participant_code' => $code,
                'name' => $data['name'],
                'gender' => $data['gender'],
                'active' => true,
            ]);

            $this->qrService->getOrCreateForParticipant($participant);

            $individualCompIds = array_unique(array_map('intval', $data['competitions'] ?? []));
            foreach ($individualCompIds as $compId) {
                $queue = Entry::where('competition_id', $compId)->count() + 1;
                Entry::create([
                    'event_id' => $event->id,
                    'competition_id' => $compId,
                    'participant_id' => $participant->id,
                    'queue_number' => $queue,
                    'status' => 'registered',
                ]);
            }

            if (!empty($data['team_competitions'])) {
                $this->syncTeamCompetitions($participant, $data['team_competitions']);
            }

            return $participant;
        });
    }

    public function updateParticipant(Participant $participant, array $data, ?bool $activeStatus = null): Participant
    {
        return DB::transaction(function () use ($participant, $data, $activeStatus) {
            $participant->update([
                'name' => $data['name'],
                'group_id' => $data['group_id'],
                'grade_id' => $data['grade_id'] ?? null,
                'gender' => $data['gender'],
                'active' => $activeStatus ?? $participant->active,
            ]);

            $selectedCompIds = array_values(array_unique(array_map('intval', $data['competitions'] ?? [])));
            $existingEntries = $participant->entries()->get()->keyBy('competition_id');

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

            foreach ($existingEntries as $compId => $entry) {
                if (!in_array((int) $compId, $selectedCompIds, true) && $entry->scoreSubmissions()->count() === 0) {
                    $entry->delete();
                }
            }

            $this->syncTeamCompetitions($participant->fresh(), $data['team_competitions'] ?? []);

            return $participant->fresh();
        });
    }

    public function syncTeamCompetitions(Participant $participant, array $selectedTeamCompIds): void
    {
        $selectedIds = array_values(array_unique(array_map('intval', $selectedTeamCompIds)));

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
}
