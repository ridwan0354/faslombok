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
            'FAS-2026-0058' => ['name' => 'Andara Mehri Erinka Shani', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0102' => ['name' => 'Ahmad Al Azzazi Syaher', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0168' => ['name' => 'Mohammad Atta Faris Hidayatullah', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0111' => ['name' => 'Fairuz Naufalin Maritsa', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0125' => ['name' => 'Zahira Kayisahrin', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0163' => ['name' => 'Alexei Asshauqi Mukhtar Alfakhri', 'grade_code' => 'PAUD'],
            'FAS-2026-0164' => ['name' => 'Jaisy Husnu Mufiz Alhasaniy', 'grade_code' => 'PAUD'],
            'FAS-2026-0166' => ['name' => 'Jasmine Almahyra Putri', 'grade_code' => 'TK_B'],
            'FAS-2026-0167' => ['name' => 'Muhammad Daffa Wardhana', 'grade_code' => 'TK_B'],
            'FAS-2026-0078' => ['name' => 'Ainun Adiba Kusumah', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0033' => ['name' => 'Keenan Athaya Zayne', 'grade_code' => 'TK_A'],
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
