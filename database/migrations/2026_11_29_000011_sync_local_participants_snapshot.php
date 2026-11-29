<?php

use App\Models\Competition;
use App\Models\Entry;
use App\Models\Event;
use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\Participant;
use App\Models\Team;
use App\Services\QrService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        if (!$event || GradeLevel::count() === 0 || Competition::count() === 0) {
            return;
        }

        $path = database_path('seeders/data/local_participants_snapshot.json');
        if (!file_exists($path)) {
            return;
        }

        $snapshot = json_decode(file_get_contents($path), true);
        if (!is_array($snapshot)) {
            return;
        }

        // 1. Sync Groups
        $groupsByCode = [];
        foreach ($snapshot['groups'] ?? [] as $gRow) {
            $group = Group::where('event_id', $event->id)->where('code', $gRow['code'])->first();
            if ($group) {
                $group->name = $gRow['name'];
                $group->save();
                $groupsByCode[$gRow['code']] = $group;
            }
        }

        $gradesByCode = GradeLevel::where('event_id', $event->id)->pluck('id', 'code');
        $compsByName = Competition::where('event_id', $event->id)->get()->keyBy('name');
        $qrService = app(QrService::class);

        $snapshotCodes = [];

        // 2. Sync Participants, Entries, and Team Memberships
        foreach ($snapshot['participants'] ?? [] as $pRow) {
            $code = $pRow['code'];
            $snapshotCodes[] = $code;

            $group = $groupsByCode[$pRow['group_code']] ?? null;
            $gradeId = $gradesByCode[$pRow['grade_code']] ?? null;

            $participant = Participant::firstOrNew([
                'event_id' => $event->id,
                'participant_code' => $code,
            ]);

            $participant->name = $pRow['name'];
            if ($group) {
                $participant->group_id = $group->id;
            }
            if ($gradeId) {
                $participant->grade_id = $gradeId;
            }
            $participant->gender = $pRow['gender'] ?? 'L';
            $participant->active = $pRow['active'] ?? true;
            $participant->save();

            $qrService->getOrCreateForParticipant($participant);

            // Sync individual entries
            $targetCompIds = collect($pRow['competitions'] ?? [])
                ->map(fn($name) => $compsByName[$name]->id ?? null)
                ->filter()
                ->values()
                ->all();

            foreach ($targetCompIds as $compId) {
                Entry::firstOrCreate(
                    [
                        'event_id' => $event->id,
                        'competition_id' => $compId,
                        'participant_id' => $participant->id,
                    ],
                    ['status' => 'registered']
                );
            }

            // Remove individual entries no longer in snapshot (only if they have no submitted scores)
            Entry::where('event_id', $event->id)
                ->where('participant_id', $participant->id)
                ->whereNotIn('competition_id', $targetCompIds)
                ->whereDoesntHave('scoreSubmissions')
                ->delete();

            // Sync team memberships
            $targetTeamIds = [];
            if ($group) {
                foreach ($pRow['team_competitions'] ?? [] as $tCompName) {
                    $tComp = $compsByName[$tCompName] ?? null;
                    if ($tComp) {
                        $team = Team::where('event_id', $event->id)
                            ->where('competition_id', $tComp->id)
                            ->where('group_id', $group->id)
                            ->first();
                        if ($team) {
                            $targetTeamIds[] = $team->id;
                        }
                    }
                }
            }
            $participant->teams()->sync($targetTeamIds);
        }

        // Clean up participants deleted in local (only if they have no entries with scores)
        Participant::where('event_id', $event->id)
            ->whereNotIn('participant_code', $snapshotCodes)
            ->whereDoesntHave('entries', fn($q) => $q->whereHas('scoreSubmissions'))
            ->delete();
    }

    public function down(): void
    {
        // Snapshot sync is non-destructive
    }
};
