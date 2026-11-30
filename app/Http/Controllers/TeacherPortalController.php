<?php

namespace App\Http\Controllers;

use App\Models\Competition;
use App\Models\Event;
use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\Participant;
use App\Services\ParticipantService;
use Illuminate\Http\Request;

class TeacherPortalController extends Controller
{
    public function __construct(protected ParticipantService $participantService)
    {
    }

    protected function resolveGroupOrFail(string $token): Group
    {
        $group = Group::with('event')->where('teacher_access_token', $token)->first();
        if (!$group) {
            abort(404, 'Link akses guru tidak ditemukan atau sudah tidak berlaku.');
        }

        return $group;
    }

    public function index(string $token)
    {
        $group = $this->resolveGroupOrFail($token);
        $event = $group->event ?? (Event::where('status', 'active')->first() ?? Event::latest()->first());

        $participants = Participant::with([
            'gradeLevel',
            'entries.competition.gradeLevels',
            'teams.competition.gradeLevels',
        ])
            ->where('event_id', $event->id)
            ->where('group_id', $group->id)
            ->orderBy('name')
            ->get()
            ->map(function (Participant $p) {
                $p->eligibility = $this->participantService->evaluateEligibility($p);
                return $p;
            });

        $grades = GradeLevel::where('event_id', $event->id)
            ->orderBy('sort_order')
            ->get();

        $competitions = Competition::where('event_id', $event->id)
            ->with('gradeLevels')
            ->orderBy('name')
            ->get()
            ->map(function (Competition $c) {
                $sortedGrades = $c->gradeLevels->sortBy('sort_order')->values();

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'format' => $c->format,
                    'grade_ids' => $sortedGrades->pluck('id')->map(fn($id) => (int) $id)->values()->all(),
                    'min_order' => $sortedGrades->isNotEmpty() ? (int) $sortedGrades->min('sort_order') : null,
                    'max_order' => $sortedGrades->isNotEmpty() ? (int) $sortedGrades->max('sort_order') : null,
                    'grade_label' => $sortedGrades->isNotEmpty()
                        ? $this->participantService->formatAllowedGradesHuman($sortedGrades)
                        : 'Semua Tingkat Kelas',
                ];
            })
            ->values();

        $stats = [
            'total' => $participants->count(),
            'eligible' => $participants->filter(fn($p) => $p->eligibility['status'] === 'eligible')->count(),
            'mismatch' => $participants->filter(fn($p) => $p->eligibility['status'] === 'mismatch')->count(),
            'empty' => $participants->filter(fn($p) => $p->eligibility['status'] === 'empty')->count(),
        ];

        return view('teacher.portal', compact(
            'event',
            'group',
            'participants',
            'grades',
            'competitions',
            'stats'
        ));
    }

    public function storeParticipant(Request $request, string $token)
    {
        $group = $this->resolveGroupOrFail($token);
        if (!$group->teacher_can_edit) {
            return redirect()
                ->route('teacher.portal', $token)
                ->with('error', 'Akses tambah/ubah murid untuk kelompok ini sedang dikunci oleh Master Admin.');
        }

        $event = $group->event ?? (Event::where('status', 'active')->first() ?? Event::latest()->first());

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'grade_id' => ['required', 'exists:grade_levels,id'],
            'gender' => ['required', 'in:L,P'],
            'competitions' => ['nullable', 'array'],
            'team_competitions' => ['nullable', 'array'],
        ], [
            'name.required' => 'Nama lengkap murid wajib diisi.',
            'grade_id.required' => 'Tingkat kelas murid wajib dipilih agar aturan lomba dapat diterapkan.',
        ]);

        $grade = GradeLevel::where('event_id', $event->id)->findOrFail($data['grade_id']);

        $this->participantService->validateCompetitionsForTeacher(
            $event,
            $grade,
            $data['competitions'] ?? [],
            $data['team_competitions'] ?? []
        );

        $participant = $this->participantService->createParticipant($event, [
            'name' => trim($data['name']),
            'group_id' => $group->id,
            'grade_id' => $grade->id,
            'gender' => $data['gender'],
            'competitions' => $data['competitions'] ?? [],
            'team_competitions' => $data['team_competitions'] ?? [],
        ]);

        return redirect()
            ->route('teacher.portal', $token)
            ->with('success', "Murid {$participant->name} ({$participant->participant_code}) berhasil ditambahkan ke {$group->name}.");
    }

    public function updateParticipant(Request $request, string $token, Participant $participant)
    {
        $group = $this->resolveGroupOrFail($token);

        if ((int) $participant->group_id !== (int) $group->id) {
            abort(403, 'Peserta ini bukan termasuk kelompok / TPQ Anda.');
        }

        if (!$group->teacher_can_edit) {
            return redirect()
                ->route('teacher.portal', $token)
                ->with('error', 'Akses tambah/ubah murid untuk kelompok ini sedang dikunci oleh Master Admin.');
        }

        $event = $group->event ?? (Event::where('status', 'active')->first() ?? Event::latest()->first());

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'grade_id' => ['required', 'exists:grade_levels,id'],
            'gender' => ['required', 'in:L,P'],
            'competitions' => ['nullable', 'array'],
            'team_competitions' => ['nullable', 'array'],
        ], [
            'name.required' => 'Nama lengkap murid wajib diisi.',
            'grade_id.required' => 'Tingkat kelas murid wajib dipilih agar aturan lomba dapat diterapkan.',
        ]);

        $grade = GradeLevel::where('event_id', $event->id)->findOrFail($data['grade_id']);

        $this->participantService->validateCompetitionsForTeacher(
            $event,
            $grade,
            $data['competitions'] ?? [],
            $data['team_competitions'] ?? [],
            $participant
        );

        $updated = $this->participantService->updateParticipant($participant, [
            'name' => trim($data['name']),
            'group_id' => $group->id,
            'grade_id' => $grade->id,
            'gender' => $data['gender'],
            'competitions' => $data['competitions'] ?? [],
            'team_competitions' => $data['team_competitions'] ?? [],
        ], $participant->active);

        return redirect()
            ->route('teacher.portal', $token)
            ->with('success', "Data murid {$updated->name} ({$updated->participant_code}) berhasil diperbarui.");
    }
}
