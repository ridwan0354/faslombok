<?php

use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\Participant;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $group = Group::where('code', 'CKR')
            ->orWhere('name', 'Cakranegara')
            ->first();

        if ($group) {
            $group->name = 'TPQ Nasrullah';
            $group->save();
        }

        $grades = GradeLevel::pluck('id', 'code');

        $updates = [
            'FAS-2026-0005' => ['name' => 'Fayollah Mecca Kurniawan', 'grade_code' => 'TK_B'],
            'FAS-2026-0031' => ['name' => 'Azraf Ghozi Alfarizi', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0062' => ['name' => 'Prigel Azkia Kurniawan', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0070' => ['name' => 'Ismail Alfarizi', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0075' => ['name' => 'Aslam Athabarani', 'grade_code' => 'TK_B'],
            'FAS-2026-0092' => ['name' => 'Raditya Sigit Pratama', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0097' => ['name' => 'Fadli Syahidun', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0105' => ['name' => 'Bilal Zahri Al Baihaqi', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0116' => ['name' => 'Zahwa Haura', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0119' => ['name' => 'Muhammad Arjuna', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0191' => ['name' => 'Lintang Zanzabila', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0192' => ['name' => 'Atharazka Sigit Ramadhan', 'grade_code' => 'PAUD'],
            'FAS-2026-0196' => ['name' => 'Amira Khanza', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0014' => ['name' => 'Azka Maudya Qolbi', 'grade_code' => 'PAUD'],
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
        // Non-destructive data correction
    }
};
