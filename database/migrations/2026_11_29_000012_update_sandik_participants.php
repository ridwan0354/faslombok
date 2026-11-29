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
            'FAS-2026-0004' => ['name' => 'Assiyfa Ainul Qolby', 'grade_code' => 'TK_B'],
            'FAS-2026-0008' => ['name' => 'Giandra Saheel Arnafa', 'grade_code' => 'TK_B'],
            'FAS-2026-0013' => ['name' => 'Ayra Hafshah Mahabbah', 'grade_code' => 'TK_A'],
            'FAS-2026-0019' => ['name' => 'Jenahara Kheswari Hibatillah', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0025' => ['name' => 'Aisya Putri Melati', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0030' => ['name' => 'Putra Saba Maulana Rinjani', 'grade_code' => 'KELAS_1'],
            'FAS-2026-0037' => ['name' => 'Harumi Senja Yafsakhillah', 'grade_code' => 'KELAS_3'],
            'FAS-2026-0042' => ['name' => 'Nisa Adibah Shakila', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0052' => ['name' => 'Baiq Aiza Fariza', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0055' => ['name' => 'Kanza Forta Hayatul Hikam', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0059' => ['name' => 'Baiq Kiara Anadhita Aslam', 'grade_code' => 'KELAS_1'],
            'FAS-2026-0067' => ['name' => 'Mikaila Shofia Mahira', 'grade_code' => 'KELAS_1'],
            'FAS-2026-0069' => ['name' => 'Rinjani Rama Aprilio Sya’ban', 'grade_code' => 'KELAS_1'],
            'FAS-2026-0074' => ['name' => 'Hanania Aira Azzahwa', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0080' => ['name' => 'Maryam Najma Yumaira Hawa', 'grade_code' => 'KELAS_3'],
            'FAS-2026-0088' => ['name' => 'Maryam Karimah', 'grade_code' => 'KELAS_5'],
            'FAS-2026-0091' => ['name' => 'Keynara Jasmine Sabilarosyad', 'grade_code' => 'KELAS_5'],
            'FAS-2026-0093' => ['name' => 'Fara Devana Sob’ron Jameela', 'grade_code' => 'KELAS_5'],
            'FAS-2026-0104' => ['name' => 'Muhammad Alif Azhari', 'grade_code' => 'KELAS_5'],
            'FAS-2026-0106' => ['name' => 'Lion Hafes Rosidy', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0115' => ['name' => 'Baiq Reihana Aulia', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0118' => ['name' => 'Kanaya Zareen Ayudia', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0120' => ['name' => 'Maisha Kanza Kharira', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0126' => ['name' => 'Arsyla Husna Putri Melati', 'grade_code' => 'TK_B'],
            'FAS-2026-0127' => ['name' => 'Mecca Azzahra Queensha Bella', 'grade_code' => 'TK_B'],
            'FAS-2026-0128' => ['name' => 'Maryam Nakia Aurora Ramadhani', 'grade_code' => 'TK_A'],
            'FAS-2026-0129' => ['name' => 'Maryam Aleeta Alexandria', 'grade_code' => 'TK_B'],
            'FAS-2026-0130' => ['name' => 'Muhammad Segara Biru', 'grade_code' => 'TK_A'],
            'FAS-2026-0131' => ['name' => 'Aresa Paras Naimatu Soleha', 'grade_code' => 'TK_A'],
            'FAS-2026-0132' => ['name' => 'Davin Syawal Alfarezy', 'grade_code' => 'TK_B'],
            'FAS-2026-0133' => ['name' => 'Jericho Ahmad Abdillah', 'grade_code' => 'TK_B'],
            'FAS-2026-0134' => ['name' => 'Muhammad Hanan Ibrahim', 'grade_code' => 'TK_A'],
            'FAS-2026-0135' => ['name' => 'Aliyya Az Zahra', 'grade_code' => 'TK_B'],
            'FAS-2026-0136' => ['name' => 'Muhammad Salim Mulahelah', 'grade_code' => 'TK_A'],
            'FAS-2026-0137' => ['name' => 'Syaira Aryulanda Rengganis', 'grade_code' => 'TK_A'],
            'FAS-2026-0138' => ['name' => 'Tatjana Inara Florenti', 'grade_code' => 'TK_A'],
            'FAS-2026-0139' => ['name' => 'Fataya Maryam', 'grade_code' => 'TK_B'],
            'FAS-2026-0197' => ['name' => 'Dirgam Al Haidar', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0210' => ['name' => 'Muhammad Anas Abdul Rahman', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0211' => ['name' => 'Az Zakir Putra Sasaka Rinjani', 'grade_code' => 'KELAS_2'],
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
