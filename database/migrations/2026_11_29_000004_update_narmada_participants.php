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
            'FAS-2026-0032' => ['name' => 'Haliza Zakkiya Putri', 'grade_code' => 'KELAS_3'],
            'FAS-2026-0028' => ['name' => 'Aria Saputra', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0049' => ['name' => 'Helena Putri', 'grade_code' => 'KELAS_5'],
            'FAS-2026-0063' => ['name' => 'Sulthon Khasani', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0113' => ['name' => 'Riskia Sahlatun Nisa', 'grade_code' => 'KELAS_5'],
            'FAS-2026-0195' => ['name' => 'Hana Aulia Putri', 'grade_code' => null],
        ];

        foreach ($updates as $code => $info) {
            $participant = Participant::where('participant_code', $code)->first();
            if ($participant) {
                $participant->name = $info['name'];
                if ($info['grade_code'] && isset($grades[$info['grade_code']])) {
                    $participant->grade_id = $grades[$info['grade_code']];
                }
                $participant->save();
            }
        }
    }

    public function down(): void
    {
        // Keep participant corrections intact
    }
};
