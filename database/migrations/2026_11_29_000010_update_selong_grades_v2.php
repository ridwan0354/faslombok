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
            'FAS-2026-0183' => 'PAUD',
            'FAS-2026-0184' => 'PAUD',
            'FAS-2026-0185' => 'PAUD',
            'FAS-2026-0186' => 'PAUD',
            'FAS-2026-0187' => 'PAUD',
            'FAS-2026-0188' => 'TK_B',
            'FAS-2026-0189' => 'TK_B',
            'FAS-2026-0190' => 'TK_B',
            'FAS-2026-0003' => 'TK_B',
            'FAS-2026-0007' => 'TK_B',
            'FAS-2026-0011' => 'TK_B',
            'FAS-2026-0047' => 'KELAS_3',
            'FAS-2026-0201' => 'KELAS_5',
            'FAS-2026-0107' => 'KELAS_5',
        ];

        foreach ($updates as $code => $gradeCode) {
            $participant = Participant::where('participant_code', $code)->first();
            if ($participant && isset($grades[$gradeCode])) {
                $participant->grade_id = $grades[$gradeCode];
                $participant->save();
            }
        }
    }

    public function down(): void
    {
        // Keep participant corrections intact
    }
};
