<?php

use App\Models\Event;
use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\Participant;
use App\Services\QrService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $grades = GradeLevel::pluck('id', 'code');
        $praya = Group::where('code', 'PRY')->first();

        $updates = [
            'FAS-2026-0050' => ['name' => 'Nadhira Alfatunnisa', 'grade_code' => 'KELAS_1'],
            'FAS-2026-0199' => ['name' => 'Niswatin Sidkia Alkindi', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0203' => ['name' => 'Isna Rodhotul Jannah Al Kindi', 'grade_code' => 'KELAS_5'],
            'FAS-2026-0035' => ['name' => 'Vina Aprilia Putri', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0087' => ['name' => 'Dita Yufina Zulfa', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0065' => ['name' => 'Amar Zaydan Al Haqi', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0098' => ['name' => 'Athalla Hamizan', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0056' => ['name' => 'L. Hafiz Radeva Alfjr', 'grade_code' => 'KELAS_1'],
            'FAS-2026-0001' => ['name' => 'Nirmala Nur Hafidzah', 'grade_code' => 'PAUD'],
            'FAS-2026-0179' => ['name' => 'Aqila Agnia Aurynnisa', 'grade_code' => 'PAUD'],
            'FAS-2026-0099' => ['name' => 'Ahmad Shifarrijal', 'grade_code' => 'KELAS_5'],
            'FAS-2026-0123' => ['name' => 'Anita Shifaunnisa', 'grade_code' => 'KELAS_5'],
            'FAS-2026-0090' => ['name' => 'Diva Julianda', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0045' => ['name' => 'Syahrul Huda', 'grade_code' => 'KELAS_3'],
            'FAS-2026-0023' => ['name' => 'Baiq Halwa', 'grade_code' => 'KELAS_3'],
            'FAS-2026-0072' => ['name' => 'Eliza Permata', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0209' => ['name' => 'Irsyad Zaidan Khoiri', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0061' => ['name' => 'Hanifa Naurotul Azizah', 'grade_code' => 'KELAS_1'],
            'FAS-2026-0180' => ['name' => 'Ahsan Ziyad Ramadhan', 'grade_code' => 'PAUD'],
            'FAS-2026-0039' => ['name' => 'Muhammad Rizky Akvin', 'grade_code' => 'KELAS_3'],
            'FAS-2026-0083' => ['name' => 'Rohil Aulia Husna', 'grade_code' => 'KELAS_3'],
            'FAS-2026-0027' => ['name' => 'Fadhila Nurrohmah', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0181' => ['name' => 'Muhammad Kholid Sabililah', 'grade_code' => 'PAUD'],
            'FAS-2026-0182' => ['name' => 'Muhammad Adzan Dzuhuri', 'grade_code' => 'PAUD'],
            'FAS-2026-0016' => ['name' => 'Lalu Rahardean Haryatama', 'grade_code' => 'KELAS_1'],
            'FAS-2026-0006' => ['name' => 'M. Bilal Firdaus', 'grade_code' => 'PAUD'],
            'FAS-2026-0010' => ['name' => 'Alfian Rafansa Suryadi', 'grade_code' => 'PAUD'],
        ];

        foreach ($updates as $code => $info) {
            $participant = Participant::where('participant_code', $code)->first();
            if ($participant && isset($grades[$info['grade_code']])) {
                $participant->name = $info['name'];
                $participant->grade_id = $grades[$info['grade_code']];
                $participant->save();
            }
        }

        // Add new participant #21: Zidan Raziq Athazaky (PAUD)
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        if ($event && $praya && isset($grades['PAUD'])) {
            $nextNumber = Participant::where('event_id', $event->id)->count() + 1;
            $zidan = Participant::firstOrCreate(
                ['event_id' => $event->id, 'name' => 'Zidan Raziq Athazaky', 'group_id' => $praya->id],
                [
                    'grade_id' => $grades['PAUD'],
                    'participant_code' => sprintf('FAS-2026-%04d', $nextNumber),
                    'gender' => 'L',
                    'active' => true,
                ]
            );
            app(QrService::class)->getOrCreateForParticipant($zidan);
        }
    }

    public function down(): void
    {
        // Keep participant corrections intact
    }
};
