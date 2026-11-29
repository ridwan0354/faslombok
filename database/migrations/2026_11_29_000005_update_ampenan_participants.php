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
            'FAS-2026-0077' => ['name' => 'Rafasya Dzikri Hamadan', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0026' => ['name' => 'Wening Ratri Widywrini', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0034' => ['name' => 'Dede Meysha Azena', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0038' => ['name' => 'Muhammad Alfaris', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0103' => ['name' => 'Muhammad Alfatih', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0169' => ['name' => 'Aisha Nadira Bunga Ranum', 'grade_code' => 'PAUD'],
            'FAS-2026-0171' => ['name' => 'Farzan Akhtar Mirza', 'grade_code' => 'PAUD'],
            'FAS-2026-0172' => ['name' => 'Azra Gidda Farsya', 'grade_code' => 'PAUD'],
            'FAS-2026-0174' => ['name' => 'Calissta Azzhara', 'grade_code' => 'PAUD'],
            'FAS-2026-0173' => ['name' => 'Alesha Mauzhuraa Shezanni', 'grade_code' => 'PAUD'],
            'FAS-2026-0177' => ['name' => 'Muhammad Ikhrasya Rayyanza', 'grade_code' => 'TK_B'],
            'FAS-2026-0176' => ['name' => 'Muhammad Ikhrasya Rafasya', 'grade_code' => 'TK_A'],
            'FAS-2026-0208' => ['name' => 'Muhammad Ammar Asyraf', 'grade_code' => 'KELAS_4'],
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
