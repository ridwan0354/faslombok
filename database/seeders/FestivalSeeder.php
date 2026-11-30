<?php

namespace Database\Seeders;

use App\Models\Competition;
use App\Models\CompetitionAward;
use App\Models\Entry;
use App\Models\Event;
use App\Models\EventSetting;
use App\Models\EventUser;
use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\JudgeAssignment;
use App\Models\Participant;
use App\Models\RatingOption;
use App\Models\Rubric;
use App\Models\RubricCriterion;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\QrService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class FestivalSeeder extends Seeder
{
    public function run(): void
    {
        $qrService = app(QrService::class);
        $defaultPasswordHash = Hash::make('password123');

        // 1. Master Admin Accounts
        $master = User::firstOrCreate(
            ['phone' => '081234567890'],
            [
                'name' => 'Master Panitia FAS 2026',
                'email' => 'admin@faslombok2026.id',
                'password' => $defaultPasswordHash,
                'role' => 'master',
                'status' => 'active',
            ]
        );

        $sayamaster = User::firstOrCreate(
            ['phone' => 'sayamaster'],
            [
                'name' => 'Master Admin FAS 2026',
                'email' => 'sayamaster@faslombok2026.id',
                'password' => Hash::make('master354'),
                'role' => 'master',
                'status' => 'active',
            ]
        );

        // 2. Active Event
        $event = Event::firstOrCreate(
            ['year' => 2026],
            [
                'name' => 'Festival Anak Sholeh Lombok 2026',
                'start_at' => '2026-12-20 08:00:00',
                'end_at' => '2026-12-20 17:00:00',
                'status' => 'active',
            ]
        );

        EventSetting::firstOrCreate(
            ['event_id' => $event->id],
            [
                'enable_group_champion' => true,
                'config_json' => [
                    'theme' => 'purple',
                    'location' => 'Masjid Uswatun Hasanah - LDII Lombok',
                ],
            ]
        );

        EventUser::firstOrCreate(
            ['event_id' => $event->id, 'user_id' => $master->id],
            ['event_role' => 'master']
        );
        EventUser::firstOrCreate(
            ['event_id' => $event->id, 'user_id' => $sayamaster->id],
            ['event_role' => 'master']
        );

        // 3. Grade Levels (9 tingkat)
        $gradesData = [
            ['code' => 'PAUD', 'name' => 'PAUD', 'sort_order' => 1],
            ['code' => 'TK_A', 'name' => 'TK A', 'sort_order' => 2],
            ['code' => 'TK_B', 'name' => 'TK B', 'sort_order' => 3],
            ['code' => 'KELAS_1', 'name' => 'Kelas 1 SD', 'sort_order' => 4],
            ['code' => 'KELAS_2', 'name' => 'Kelas 2 SD', 'sort_order' => 5],
            ['code' => 'KELAS_3', 'name' => 'Kelas 3 SD', 'sort_order' => 6],
            ['code' => 'KELAS_4', 'name' => 'Kelas 4 SD', 'sort_order' => 7],
            ['code' => 'KELAS_5', 'name' => 'Kelas 5 SD', 'sort_order' => 8],
            ['code' => 'KELAS_6', 'name' => 'Kelas 6 SD', 'sort_order' => 9],
        ];

        $grades = [];
        foreach ($gradesData as $g) {
            $grades[$g['code']] = GradeLevel::firstOrCreate(
                ['event_id' => $event->id, 'code' => $g['code']],
                ['name' => $g['name'], 'sort_order' => $g['sort_order']]
            );
        }

        // 4. Groups / Kelompok / TPQ (9 official groups)
        $groupsData = [
            ['name' => 'TPQ Uswatun Hasanah', 'code' => 'AMP', 'aliases' => ['Ampenan']],
            ['name' => 'TPQ Darrul Ilmi', 'code' => 'MTR', 'aliases' => ['Mataram']],
            ['name' => 'TPQ Baiturrahman', 'code' => 'SDK', 'aliases' => ['Sandik']],
            ['name' => 'TPQ Fatahillah', 'code' => 'PGT', 'aliases' => ['Pagutan', 'Fatahillah']],
            ['name' => 'TPQ Uswatun Hasanah', 'code' => 'PRM', 'aliases' => ['Prumnas', 'Perumnas']],
            ['name' => 'TPQ Nasrullah', 'code' => 'CKR', 'aliases' => ['Cakra', 'Cakranegara']],
            ['name' => 'TPQ Al-Hidayah', 'code' => 'NRM', 'aliases' => ['Narmada']],
            ['name' => 'TPQ Miftahul Khoir', 'code' => 'SLG', 'aliases' => ['Selong']],
            ['name' => 'TPQ Waker Cahaya Insani', 'code' => 'PRY', 'aliases' => ['Praya']],
        ];

        $groupsMap = [];
        foreach ($groupsData as $grp) {
            $groupModel = Group::firstOrCreate(
                ['event_id' => $event->id, 'code' => $grp['code']],
                ['name' => $grp['name']]
            );
            $groupsMap[$grp['code']] = $groupModel;
            if (!isset($groupsMap[$grp['name']])) {
                $groupsMap[$grp['name']] = $groupModel;
            }
            foreach ($grp['aliases'] as $alias) {
                $groupsMap[$alias] = $groupModel;
            }
        }

        // 5. Load Official 2026 Competitions, Judges, Participants & Teams (15 Competitions incl. Yel-Yel)
        $datasetPath = database_path('seeders/data/official_2026_competitions.json');
        $competitionsConfig = json_decode(file_get_contents($datasetPath), true);

        $judgeCounter = 1;
        $participantCounter = Participant::where('event_id', $event->id)->count() + 1;

        foreach ($competitionsConfig as $cData) {
            static::seedCompetitionFromConfig(
                $event,
                $cData,
                $qrService,
                $grades,
                $groupsMap,
                $judgeCounter,
                $participantCounter
            );
        }

        // Additional registered participants without individual/team competition assignment yet
        $extraParticipants = [
            ['name' => 'Zidan Raziq Athazaky', 'group' => 'TPQ Waker Cahaya Insani', 'grade' => 'PAUD', 'gender' => 'L'],
            ['name' => 'Bhara Arshaka Wiratama', 'group' => 'TPQ Darrul Ilmi', 'grade' => 'PAUD', 'gender' => 'L'],
            ['name' => 'Faza Aulia Mahendra', 'group' => 'TPQ Darrul Ilmi', 'grade' => 'PAUD', 'gender' => 'P'],
            ['name' => 'Riona Abbyanka Assalamy', 'group' => 'TPQ Darrul Ilmi', 'grade' => 'PAUD', 'gender' => 'P'],
            ['name' => 'Kaeyla Dwi Putri', 'group' => 'TPQ Darrul Ilmi', 'grade' => 'KELAS_1', 'gender' => 'P'],
            ['name' => 'Muhammad Auliya Firdaus', 'group' => 'TPQ Darrul Ilmi', 'grade' => 'KELAS_2', 'gender' => 'L'],
            ['name' => 'Zaidan Altaf Brian. E', 'group' => 'TPQ Darrul Ilmi', 'grade' => 'KELAS_2', 'gender' => 'L'],
            ['name' => 'Muhammad Almalik Firdaus', 'group' => 'TPQ Darrul Ilmi', 'grade' => 'KELAS_5', 'gender' => 'L'],
        ];

        foreach ($extraParticipants as $ep) {
            if (isset($groupsMap[$ep['group']]) && isset($grades[$ep['grade']])) {
                $created = Participant::firstOrCreate(
                    ['event_id' => $event->id, 'name' => $ep['name'], 'group_id' => $groupsMap[$ep['group']]->id],
                    [
                        'grade_id' => $grades[$ep['grade']]->id,
                        'participant_code' => sprintf('FAS-2026-%04d', $participantCounter++),
                        'gender' => $ep['gender'],
                        'active' => true,
                    ]
                );
                $qrService->getOrCreateForParticipant($created);
            }
        }
    }

    /**
     * Seed a single competition, its rubric, awards, judges, individual entries, and team entries idempotently.
     */
    public static function seedCompetitionFromConfig(
        Event $event,
        array $cData,
        QrService $qrService,
        array $grades,
        array $groupsMap,
        int &$judgeCounter,
        int &$participantCounter
    ): Competition {
        $comp = Competition::firstOrCreate(
            ['event_id' => $event->id, 'name' => $cData['name']],
            [
                'format' => $cData['format'],
                'eligibility_rule' => $cData['eligibility_rule'],
                'status' => 'ready',
                'is_locked' => false,
            ]
        );

        // Sync eligible grade levels
        $gradeIds = [];
        foreach ($cData['grades'] as $gCode) {
            if (isset($grades[$gCode])) {
                $gradeIds[] = $grades[$gCode]->id;
            }
        }
        $comp->gradeLevels()->sync($gradeIds);

        // Rubric v1
        $rubric = Rubric::firstOrCreate(
            ['competition_id' => $comp->id, 'version' => 1],
            ['status' => 'active']
        );

        // Quick Rating Options: Sangat Baik (100), Baik (85), Cukup (70), Kurang (50)
        $options = [
            ['label' => 'Sangat Baik', 'numeric_value' => 100.0, 'sort_order' => 1],
            ['label' => 'Baik', 'numeric_value' => 85.0, 'sort_order' => 2],
            ['label' => 'Cukup', 'numeric_value' => 70.0, 'sort_order' => 3],
            ['label' => 'Kurang', 'numeric_value' => 50.0, 'sort_order' => 4],
        ];
        foreach ($options as $opt) {
            RatingOption::firstOrCreate(
                ['rubric_id' => $rubric->id, 'label' => $opt['label']],
                ['numeric_value' => $opt['numeric_value'], 'sort_order' => $opt['sort_order']]
            );
        }

        // Criteria
        RubricCriterion::where('rubric_id', $rubric->id)->delete();
        $sort = 1;
        foreach ($cData['criteria'] as $crit) {
            RubricCriterion::create([
                'rubric_id' => $rubric->id,
                'title' => $crit['title'],
                'weight_pct' => $crit['weight_pct'],
                'sort_order' => $sort++,
                'required' => true,
            ]);
        }

        // Standard Awards
        $awards = [
            ['rank_position' => 1, 'rank_label' => 'Juara 1', 'points_for_group' => 10],
            ['rank_position' => 2, 'rank_label' => 'Juara 2', 'points_for_group' => 7],
            ['rank_position' => 3, 'rank_label' => 'Juara 3', 'points_for_group' => 5],
            ['rank_position' => 4, 'rank_label' => 'Juara Harapan 1', 'points_for_group' => 3],
            ['rank_position' => 5, 'rank_label' => 'Juara Harapan 2', 'points_for_group' => 2],
            ['rank_position' => 6, 'rank_label' => 'Juara Harapan 3', 'points_for_group' => 1],
        ];
        foreach ($awards as $aw) {
            CompetitionAward::firstOrCreate(
                ['competition_id' => $comp->id, 'rank_position' => $aw['rank_position']],
                ['rank_label' => $aw['rank_label'], 'points_for_group' => $aw['points_for_group']]
            );
        }

        // Create & Assign 3 Judges per Competition (Password default = Nomor HP masing-masing)
        foreach ($cData['judges'] as $judgeEntry) {
            $judgeName = is_array($judgeEntry) ? $judgeEntry['name'] : $judgeEntry;
            $preferredPhone = is_array($judgeEntry) ? ($judgeEntry['phone'] ?? null) : null;
            $legacyName = is_array($judgeEntry) ? ($judgeEntry['legacy_name'] ?? $judgeName) : $judgeName;
            $dummyPhone = is_array($judgeEntry) ? ($judgeEntry['dummy_phone'] ?? null) : null;

            $judge = User::where('role', 'judge')
                ->where(function ($q) use ($judgeName, $legacyName, $preferredPhone, $dummyPhone) {
                    $q->where('name', $judgeName)
                        ->orWhere('name', $legacyName);
                    if ($preferredPhone) {
                        $q->orWhere('phone', $preferredPhone);
                    }
                    if ($dummyPhone) {
                        $q->orWhere('phone', $dummyPhone);
                    }
                })
                ->first();

            if (!$judge) {
                $phone = $preferredPhone;
                if (!$phone || User::where('phone', $phone)->exists()) {
                    do {
                        $phone = sprintf('08520026%04d', $judgeCounter++);
                    } while (User::where('phone', $phone)->exists());
                } else {
                    $judgeCounter++;
                }

                $judge = User::create([
                    'name' => $judgeName,
                    'phone' => $phone,
                    'email' => "juri{$phone}@faslombok2026.id",
                    'password' => Hash::make($phone),
                    'role' => 'judge',
                    'status' => 'active',
                ]);
            } elseif ($preferredPhone && $judge->phone !== $preferredPhone && !User::where('phone', $preferredPhone)->where('id', '!=', $judge->id)->exists()) {
                $judge->update([
                    'name' => $judgeName,
                    'phone' => $preferredPhone,
                    'email' => "juri{$preferredPhone}@faslombok2026.id",
                    'password' => Hash::make($preferredPhone),
                ]);
            }

            EventUser::firstOrCreate(
                ['event_id' => $event->id, 'user_id' => $judge->id],
                ['event_role' => 'judge']
            );

            JudgeAssignment::firstOrCreate(
                [
                    'event_id' => $event->id,
                    'user_id' => $judge->id,
                    'competition_id' => $comp->id,
                ],
                [
                    'can_view_participants' => true,
                    'can_view_scores' => true,
                    'can_view_peer_scores' => true,
                    'can_score' => true,
                    'active' => true,
                    'required_for_completion' => true,
                ]
            );
        }

        $queueNumber = Entry::where('competition_id', $comp->id)->count() + 1;

        // Seed Individual Participants & Entries
        foreach ($cData['participants'] ?? [] as $pData) {
            $participant = static::findOrCreateParticipant(
                $event,
                $pData,
                $groupsMap,
                $grades,
                $qrService,
                $participantCounter
            );

            Entry::firstOrCreate(
                ['competition_id' => $comp->id, 'participant_id' => $participant->id],
                [
                    'event_id' => $event->id,
                    'queue_number' => $queueNumber++,
                    'status' => 'registered',
                ]
            );
        }

        // Seed Teams, Team Members & Team Entries (e.g., Yel-Yel Kls 1-6)
        foreach ($cData['teams'] ?? [] as $tData) {
            $group = static::resolveGroup($event, $tData['group'], $groupsMap);

            $team = Team::firstOrCreate(
                [
                    'event_id' => $event->id,
                    'competition_id' => $comp->id,
                    'team_code' => $tData['team_code'],
                ],
                [
                    'group_id' => $group->id,
                    'name' => $tData['name'],
                ]
            );

            $qrService->getOrCreateForTeam($team);

            foreach ($tData['members'] ?? [] as $mData) {
                $memberPayload = is_array($mData) ? $mData : ['name' => $mData];
                $memberPayload['group'] = $memberPayload['group'] ?? $group->code;
                $participant = static::findOrCreateParticipant(
                    $event,
                    $memberPayload,
                    $groupsMap,
                    $grades,
                    $qrService,
                    $participantCounter
                );

                TeamMember::firstOrCreate(
                    ['team_id' => $team->id, 'participant_id' => $participant->id],
                    ['membership_status' => 'active']
                );
            }

            Entry::firstOrCreate(
                ['competition_id' => $comp->id, 'team_id' => $team->id],
                [
                    'event_id' => $event->id,
                    'queue_number' => $queueNumber++,
                    'status' => 'registered',
                ]
            );
        }

        return $comp;
    }

    protected static function resolveGroup(Event $event, string $groupName, array &$groupsMap): Group
    {
        if (isset($groupsMap[$groupName])) {
            return $groupsMap[$groupName];
        }

        return $groupsMap[$groupName] = Group::firstOrCreate(
            ['event_id' => $event->id, 'name' => $groupName],
            ['code' => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $groupName), 0, 4))]
        );
    }

    protected static function findOrCreateParticipant(
        Event $event,
        array $pData,
        array &$groupsMap,
        array $grades,
        QrService $qrService,
        int &$participantCounter
    ): Participant {
        $group = static::resolveGroup($event, $pData['group'], $groupsMap);
        $grade = isset($pData['grade']) ? ($grades[$pData['grade']] ?? null) : null;

        $participant = Participant::where('event_id', $event->id)
            ->where('group_id', $group->id)
            ->where('name', $pData['name'])
            ->first();

        if (!$participant) {
            do {
                $code = sprintf('FAS-%s-%04d', $event->year, $participantCounter++);
            } while (Participant::where('event_id', $event->id)->where('participant_code', $code)->exists());

            $participant = Participant::create([
                'event_id' => $event->id,
                'group_id' => $group->id,
                'grade_id' => $grade?->id,
                'participant_code' => $code,
                'name' => $pData['name'],
                'gender' => $pData['gender'] ?? 'L',
                'active' => true,
            ]);

            $qrService->getOrCreateForParticipant($participant);
        }

        return $participant;
    }
}
