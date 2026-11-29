<?php

use App\Models\GradeLevel;
use App\Models\Participant;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $grades = GradeLevel::pluck('id', 'code');

        $updates = [
            'FAS-2026-0110' => ['name' => 'Annisa Mahira Triawarsa', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0068' => ['name' => 'Azka Putri Febrilian', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0071' => ['name' => 'Pradipta Fahri Widiyanto', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0054' => ['name' => 'Hanum Khoirul Azzahra', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0060' => ['name' => 'Abimanyu Galih S', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0085' => ['name' => 'Sista Millanefisa Putri', 'grade_code' => 'KELAS_3'],
            'FAS-2026-0043' => ['name' => 'Aisyah Nur Zahira', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0047' => ['name' => 'Fatkhan Tanju Huda', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0124' => ['name' => 'Habibah Khoirun Najwa', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0121' => ['name' => 'Zulfa Malihatun Najwa', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0095' => ['name' => 'Alika Nisa Febriana', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0201' => ['name' => 'Digdaya Erlangga Ganesha Abiasih', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0207' => ['name' => 'Jasi Adnan Yuzarsif', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0206' => ['name' => 'Ozil Arsenaditya Lesmana', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0107' => ['name' => 'Alimah Nur Azizah', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0101' => ['name' => 'M. Furqon Islahuddin', 'grade_code' => 'KELAS_2'],
        ];

        foreach ($updates as $code => $info) {
            $participant = Participant::where('participant_code', $code)->first();
            if ($participant && isset($grades[$info['grade_code']])) {
                $participant->name = $info['name'];
                $participant->grade_id = $grades[$info['grade_code']];
                $participant->save();
            }
        }
    }

    public function down(): void
    {
        // Keep participant corrections intact
    }
};
