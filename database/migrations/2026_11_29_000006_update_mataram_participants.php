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
        $mtr = Group::where('code', 'MTR')->first();

        $updates = [
            'FAS-2026-0145' => ['name' => 'Ayuna Silvana Azizah', 'grade_code' => 'PAUD'],
            'FAS-2026-0146' => ['name' => 'Mufidatul Aulia', 'grade_code' => 'TK_A'],
            'FAS-2026-0147' => ['name' => 'Kirana Prameswari', 'grade_code' => 'TK_B'],
            'FAS-2026-0148' => ['name' => 'Mahardika Syauqi Izzuddin', 'grade_code' => 'PAUD'],
            'FAS-2026-0149' => ['name' => 'Azka Rangga Purnama', 'grade_code' => 'PAUD'],
            'FAS-2026-0150' => ['name' => 'Arsya Rangga Purnama', 'grade_code' => 'PAUD'],
            'FAS-2026-0151' => ['name' => 'Nayanika Eunoia Arunika', 'grade_code' => 'TK_B'],
            'FAS-2026-0152' => ['name' => 'Binar Aruna Khanzabbya', 'grade_code' => 'PAUD'],
            'FAS-2026-0156' => ['name' => 'Felinta Agish Maheswari Dayana', 'grade_code' => 'PAUD'],
            'FAS-2026-0157' => ['name' => 'Kanaya Ramadhani Sofyan', 'grade_code' => 'PAUD'],
            'FAS-2026-0160' => ['name' => 'Nayra Cahya Ningsih', 'grade_code' => 'PAUD'],
            'FAS-2026-0155' => ['name' => 'Kesatria Paramarta', 'grade_code' => 'PAUD'],
            'FAS-2026-0158' => ['name' => 'Zalina Mecca Madina', 'grade_code' => 'PAUD'],
            'FAS-2026-0159' => ['name' => 'Muhammad Alsaki Bhara Wiradika', 'grade_code' => 'PAUD'],
            'FAS-2026-0153' => ['name' => 'Muhammad Kholifa Firdaus', 'grade_code' => 'PAUD'],
            'FAS-2026-0161' => ['name' => 'Ezra Niskala N.', 'grade_code' => 'PAUD'],
            'FAS-2026-0051' => ['name' => 'Fathan Izza Mahendra', 'grade_code' => 'KELAS_1'],
            'FAS-2026-0109' => ['name' => 'Alesha Azzahra Alfathunnisa', 'grade_code' => 'KELAS_1'],
            'FAS-2026-0002' => ['name' => 'Utari Hamida Hariyanti', 'grade_code' => 'TK_B'],
            'FAS-2026-0154' => ['name' => 'Cantika Khoirunnisa', 'grade_code' => 'TK_B'],
            'FAS-2026-0162' => ['name' => 'Gavin Zavier Ahtar', 'grade_code' => 'TK_B'],
            'FAS-2026-0117' => ['name' => 'Azmi Al Hafidzi', 'grade_code' => 'KELAS_3'],
            'FAS-2026-0018' => ['name' => 'Chelyn Afreen Althafia', 'grade_code' => 'KELAS_1'],
            'FAS-2026-0064' => ['name' => 'Cendayam Maharani', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0057' => ['name' => 'Azzura Vania Azizia', 'grade_code' => 'KELAS_2'],
            'FAS-2026-0081' => ['name' => 'Bhara Abizar Alfarizqi', 'grade_code' => 'KELAS_3'],
            'FAS-2026-0086' => ['name' => 'Ashalina Rahma Rumaiza', 'grade_code' => 'KELAS_4'],
            'FAS-2026-0096' => ['name' => 'Bunga Rojabia', 'grade_code' => 'KELAS_5'],
            'FAS-2026-0044' => ['name' => 'Sabila Rahma Agnia', 'grade_code' => 'KELAS_3'],
            'FAS-2026-0108' => ['name' => 'Dean Afsheen Myesha', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0205' => ['name' => 'Muhammad Galif Suradi', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0100' => ['name' => 'Habib Abdurrahman', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0114' => ['name' => 'Afdan Khoirussabit', 'grade_code' => 'KELAS_6'],
            'FAS-2026-0198' => ['name' => 'Muhammad Ubaydillah Alfarizy', 'grade_code' => 'KELAS_6'],
        ];

        foreach ($updates as $code => $info) {
            $participant = Participant::where('participant_code', $code)->first();
            if ($participant && isset($grades[$info['grade_code']])) {
                $participant->name = $info['name'];
                $participant->grade_id = $grades[$info['grade_code']];
                $participant->save();
            }
        }

        // Add 7 new Mataram participants
        $event = Event::where('status', 'active')->first() ?? Event::latest()->first();
        if ($event && $mtr) {
            $qrService = app(QrService::class);
            $nextNumber = Participant::where('event_id', $event->id)->count() + 1;
            $newOnes = [
                ['name' => 'Bhara Arshaka Wiratama', 'grade' => 'PAUD', 'gender' => 'L'],
                ['name' => 'Faza Aulia Mahendra', 'grade' => 'PAUD', 'gender' => 'P'],
                ['name' => 'Riona Abbyanka Assalamy', 'grade' => 'PAUD', 'gender' => 'P'],
                ['name' => 'Kaeyla Dwi Putri', 'grade' => 'KELAS_1', 'gender' => 'P'],
                ['name' => 'Muhammad Auliya Firdaus', 'grade' => 'KELAS_2', 'gender' => 'L'],
                ['name' => 'Zaidan Altaf Brian. E', 'grade' => 'KELAS_2', 'gender' => 'L'],
                ['name' => 'Muhammad Almalik Firdaus', 'grade' => 'KELAS_5', 'gender' => 'L'],
            ];

            foreach ($newOnes as $row) {
                if (!isset($grades[$row['grade']])) continue;
                $created = Participant::firstOrCreate(
                    ['event_id' => $event->id, 'name' => $row['name'], 'group_id' => $mtr->id],
                    [
                        'grade_id' => $grades[$row['grade']],
                        'participant_code' => sprintf('FAS-2026-%04d', $nextNumber++),
                        'gender' => $row['gender'],
                        'active' => true,
                    ]
                );
                $qrService->getOrCreateForParticipant($created);
            }
        }
    }

    public function down(): void
    {
        // Keep participant corrections intact
    }
};
