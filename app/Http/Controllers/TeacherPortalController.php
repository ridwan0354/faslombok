<?php

namespace App\Http\Controllers;

use App\Models\Competition;
use App\Models\Event;
use App\Models\GradeLevel;
use App\Models\Group;
use App\Models\Participant;
use App\Services\BadgeCardService;
use App\Services\ParticipantService;
use Illuminate\Http\Request;

class TeacherPortalController extends Controller
{
    public function __construct(
        protected ParticipantService $participantService,
        protected BadgeCardService $badgeCardService
    ) {
    }

    protected function resolveGroupOrFail(string $token): Group
    {
        $group = Group::with('event')->where('teacher_access_token', $token)->first();
        if (!$group) {
            abort(404, 'Link akses guru tidak ditemukan atau sudah tidak berlaku.');
        }

        return $group;
    }

    public function index(string $token)
    {
        $group = $this->resolveGroupOrFail($token);
        $event = $group->event ?? (Event::where('status', 'active')->first() ?? Event::latest()->first());

        $participants = Participant::with([
            'gradeLevel',
            'entries.competition.gradeLevels',
            'teams.competition.gradeLevels',
        ])
            ->where('event_id', $event->id)
            ->where('group_id', $group->id)
            ->orderBy('name')
            ->get()
            ->map(function (Participant $p) {
                $p->eligibility = $this->participantService->evaluateEligibility($p);
                return $p;
            });

        $grades = GradeLevel::where('event_id', $event->id)
            ->orderBy('sort_order')
            ->get();

        $competitions = Competition::where('event_id', $event->id)
            ->with('gradeLevels')
            ->orderBy('name')
            ->get()
            ->map(function (Competition $c) {
                $sortedGrades = $c->gradeLevels->sortBy('sort_order')->values();

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'format' => $c->format,
                    'grade_ids' => $sortedGrades->pluck('id')->map(fn($id) => (int) $id)->values()->all(),
                    'min_order' => $sortedGrades->isNotEmpty() ? (int) $sortedGrades->min('sort_order') : null,
                    'max_order' => $sortedGrades->isNotEmpty() ? (int) $sortedGrades->max('sort_order') : null,
                    'grade_label' => $sortedGrades->isNotEmpty()
                        ? $this->participantService->formatAllowedGradesHuman($sortedGrades)
                        : 'Semua Tingkat Kelas',
                ];
            })
            ->values();

        $stats = [
            'total' => $participants->count(),
            'eligible' => $participants->filter(fn($p) => $p->eligibility['status'] === 'eligible')->count(),
            'mismatch' => $participants->filter(fn($p) => $p->eligibility['status'] === 'mismatch')->count(),
            'empty' => $participants->filter(fn($p) => $p->eligibility['status'] === 'empty')->count(),
        ];

        return view('teacher.portal', compact(
            'event',
            'group',
            'participants',
            'grades',
            'competitions',
            'stats'
        ));
    }

    public function idCards(Request $request, string $token)
    {
        $group = $this->resolveGroupOrFail($token);
        $event = $group->event ?? (Event::where('status', 'active')->first() ?? Event::latest()->first());

        $selectedParticipantId = $request->filled('participant_id') ? (int) $request->input('participant_id') : null;
        if ($selectedParticipantId) {
            $belongs = Participant::where('event_id', $event->id)
                ->where('group_id', $group->id)
                ->where('id', $selectedParticipantId)
                ->exists();
            if (!$belongs) {
                abort(403, 'Peserta ini bukan termasuk kelompok / TPQ Anda.');
            }
        }

        $sizePresets = $this->badgeCardService->cardSizePresets();
        $paperPresets = $this->badgeCardService->paperPresets();
        $layout = $this->badgeCardService->resolveLayout($request->input('size'), $request->input('paper'));
        $badges = $this->badgeCardService->collectBadges($event, $group->id, $selectedParticipantId, false);

        $teacherParticipants = Participant::where('event_id', $event->id)
            ->where('group_id', $group->id)
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'participant_code']);

        return view('badges.sheet', [
            'mode' => 'teacher',
            'event' => $event,
            'badges' => $badges,
            'groups' => collect([$group]),
            'teacherParticipants' => $teacherParticipants,
            'selectedGroupId' => $group->id,
            'selectedGroup' => $group,
            'selectedParticipantId' => $selectedParticipantId,
            'sizePresets' => $sizePresets,
            'paperPresets' => $paperPresets,
            'layout' => $layout,
            'backUrl' => route('teacher.portal', $token),
            'backLabel' => '← Kembali ke Portal Guru',
            'filterAction' => route('teacher.id-cards', $token),
            'pdfDownloadUrl' => route('teacher.id-cards.pdf', array_merge(['token' => $token], $request->only(['participant_id', 'size', 'paper']))),
            'resetUrl' => route('teacher.id-cards', ['token' => $token, 'size' => $layout['size_key'], 'paper' => $layout['paper_key']]),
        ]);
    }

    public function idCardsPdf(Request $request, string $token)
    {
        $group = $this->resolveGroupOrFail($token);
        $event = $group->event ?? (Event::where('status', 'active')->first() ?? Event::latest()->first());

        $selectedParticipantId = $request->filled('participant_id') ? (int) $request->input('participant_id') : null;
        $singleParticipant = null;
        if ($selectedParticipantId) {
            $singleParticipant = Participant::where('event_id', $event->id)->findOrFail($selectedParticipantId);
            if ((int) $singleParticipant->group_id !== (int) $group->id) {
                abort(403, 'Peserta ini bukan termasuk kelompok / TPQ Anda.');
            }
        }

        $layout = $this->badgeCardService->resolveLayout($request->input('size'), $request->input('paper'));
        $badges = $this->badgeCardService->collectBadges($event, $group->id, $selectedParticipantId, true);

        return $this->badgeCardService->buildPdfDownload($event, $badges, $layout, $group, $singleParticipant);
    }

    /**
     * Generate dynamic 1200x630 Open Graph / WhatsApp thumbnail PNG showing the TPQ & Kelompok name.
     */
    public function thumbnail(string $token)
    {
        $group = $this->resolveGroupOrFail($token);
        $event = $group->event ?? (Event::where('status', 'active')->first() ?? Event::latest()->first());
        $participantCount = Participant::where('event_id', $event->id)
            ->where('group_id', $group->id)
            ->count();

        $width = 1200;
        $height = 630;
        $img = imagecreatetruecolor($width, $height);
        imagesavealpha($img, true);
        imagealphablending($img, true);

        // Rich FAS Lombok royal-purple to magenta gradient backdrop
        for ($y = 0; $y < $height; $y++) {
            $t = $y / ($height - 1);
            $r = (int) round(46 + (112 - 46) * $t);
            $g = (int) round(16 + (26 - 16) * $t);
            $b = (int) round(101 + (117 - 101) * $t);
            $lineColor = imagecolorallocate($img, $r, $g, $b);
            imageline($img, 0, $y, $width - 1, $y, $lineColor);
        }

        // Subtle decorative glow circles
        $glowPurple = imagecolorallocatealpha($img, 192, 132, 252, 112);
        $glowGold = imagecolorallocatealpha($img, 251, 191, 36, 114);
        imagefilledellipse($img, 1080, 110, 420, 420, $glowPurple);
        imagefilledellipse($img, 120, 560, 320, 320, $glowGold);

        // Gold inset border frame
        $goldBorder = imagecolorallocatealpha($img, 252, 211, 77, 65);
        imagerectangle($img, 24, 24, $width - 25, $height - 25, $goldBorder);

        // Logo top-left
        $logoPath = public_path('images/logo.png');
        if (is_file($logoPath) && ($logoImg = @imagecreatefrompng($logoPath))) {
            $lw = imagesx($logoImg);
            $lh = imagesy($logoImg);
            $targetH = 92;
            $targetW = (int) round(($lw / max(1, $lh)) * $targetH);
            imagecopyresampled($img, $logoImg, 72, 54, 0, 0, $targetW, $targetH, $lw, $lh);
            imagedestroy($logoImg);
        }

        $boldFont = $this->resolveThumbnailFont([
            base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf'),
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/System/Library/Fonts/Supplemental/Arial Bold.ttf',
        ]);
        $regularFont = $this->resolveThumbnailFont([
            base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf'),
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/System/Library/Fonts/Supplemental/Arial.ttf',
        ]) ?? $boldFont;

        $white = imagecolorallocate($img, 255, 255, 255);
        $gold = imagecolorallocate($img, 252, 211, 77);
        $softLavender = imagecolorallocate($img, 233, 213, 255);
        $mint = imagecolorallocate($img, 110, 231, 183);
        $dividerColor = imagecolorallocatealpha($img, 255, 255, 255, 95);
        $footerBg = imagecolorallocatealpha($img, 20, 6, 48, 35);
        $emeraldPill = imagecolorallocate($img, 5, 150, 105);

        $eventName = $event?->name ?: 'Festival Anak Sholeh & Bazar Remaja 2026';
        $tpqTitle = $group->name;
        $kelompokSubtitle = $group->area_name
            ? 'Kelompok ' . $group->area_name
            : 'Kelompok / TPQ ' . $group->name;

        if ($boldFont) {
            imagettftext($img, 21, 0, 184, 92, $gold, $boldFont, 'PORTAL GURU • FAS LOMBOK 2026');
            imagettftext($img, 16, 0, 184, 126, $softLavender, $regularFont, $eventName);

            imageline($img, 72, 168, $width - 72, 168, $dividerColor);

            imagettftext($img, 20, 0, 72, 224, $mint, $boldFont, 'AKSES DATA MURID & CABANG LOMBA');

            // Auto-fit TPQ name cleanly inside canvas width
            $titleSize = $this->fitFontSize($boldFont, $tpqTitle, 60, 34, $width - 144);
            imagettftext($img, $titleSize, 0, 72, 314, $white, $boldFont, $tpqTitle);

            $subSize = $this->fitFontSize($boldFont, $kelompokSubtitle, 36, 24, $width - 144);
            imagettftext($img, $subSize, 0, 72, 378, $gold, $boldFont, $kelompokSubtitle);

            // Bottom strip
            imagefilledrectangle($img, 72, 466, $width - 72, 554, $footerBg);
            imagerectangle($img, 72, 466, $width - 72, 554, $goldBorder);
            imagettftext($img, 18, 0, 96, 518, $white, $boldFont, 'Cek Lomba Murid • Tambah & Edit • Aturan Tingkat Kelas');

            // Right-side count pill
            $countText = $participantCount . ' Murid';
            $pillBox = imagettfbbox(18, 0, $boldFont, $countText);
            $pillW = max(120, abs($pillBox[2] - $pillBox[0]) + 44);
            $pillX2 = $width - 90;
            $pillX1 = $pillX2 - $pillW;
            imagefilledrectangle($img, $pillX1, 484, $pillX2, 536, $emeraldPill);
            $textX = (int) round($pillX1 + ($pillW - abs($pillBox[2] - $pillBox[0])) / 2);
            imagettftext($img, 18, 0, $textX, 518, $white, $boldFont, $countText);
        } else {
            imagestring($img, 5, 184, 80, 'PORTAL GURU - FAS LOMBOK 2026', $gold);
            imagestring($img, 5, 72, 260, $tpqTitle, $white);
            imagestring($img, 5, 72, 300, $kelompokSubtitle, $gold);
        }

        ob_start();
        imagepng($img, null, 6);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return response($bytes, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    protected function resolveThumbnailFont(array $candidates): ?string
    {
        foreach ($candidates as $path) {
            if ($path && is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    protected function fitFontSize(string $fontPath, string $text, int $maxSize, int $minSize, int $maxWidth): int
    {
        for ($size = $maxSize; $size >= $minSize; $size -= 2) {
            $box = imagettfbbox($size, 0, $fontPath, $text);
            if ($box && abs($box[2] - $box[0]) <= $maxWidth) {
                return $size;
            }
        }

        return $minSize;
    }

    public function storeParticipant(Request $request, string $token)
    {
        $group = $this->resolveGroupOrFail($token);
        if (!$group->teacher_can_edit) {
            return redirect()
                ->route('teacher.portal', $token)
                ->with('error', 'Akses tambah/ubah murid untuk kelompok ini sedang dikunci oleh Master Admin.');
        }

        $event = $group->event ?? (Event::where('status', 'active')->first() ?? Event::latest()->first());

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'grade_id' => ['required', 'exists:grade_levels,id'],
            'gender' => ['required', 'in:L,P'],
            'competitions' => ['nullable', 'array'],
            'team_competitions' => ['nullable', 'array'],
        ], [
            'name.required' => 'Nama lengkap murid wajib diisi.',
            'grade_id.required' => 'Tingkat kelas murid wajib dipilih agar aturan lomba dapat diterapkan.',
        ]);

        $grade = GradeLevel::where('event_id', $event->id)->findOrFail($data['grade_id']);

        $this->participantService->validateCompetitionsForTeacher(
            $event,
            $grade,
            $data['competitions'] ?? [],
            $data['team_competitions'] ?? []
        );

        $participant = $this->participantService->createParticipant($event, [
            'name' => trim($data['name']),
            'group_id' => $group->id,
            'grade_id' => $grade->id,
            'gender' => $data['gender'],
            'competitions' => $data['competitions'] ?? [],
            'team_competitions' => $data['team_competitions'] ?? [],
        ]);

        return redirect()
            ->route('teacher.portal', $token)
            ->with('success', "Murid {$participant->name} ({$participant->participant_code}) berhasil ditambahkan ke {$group->name}.");
    }

    public function updateParticipant(Request $request, string $token, Participant $participant)
    {
        $group = $this->resolveGroupOrFail($token);

        if ((int) $participant->group_id !== (int) $group->id) {
            abort(403, 'Peserta ini bukan termasuk kelompok / TPQ Anda.');
        }

        if (!$group->teacher_can_edit) {
            return redirect()
                ->route('teacher.portal', $token)
                ->with('error', 'Akses tambah/ubah murid untuk kelompok ini sedang dikunci oleh Master Admin.');
        }

        $event = $group->event ?? (Event::where('status', 'active')->first() ?? Event::latest()->first());

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'grade_id' => ['required', 'exists:grade_levels,id'],
            'gender' => ['required', 'in:L,P'],
            'competitions' => ['nullable', 'array'],
            'team_competitions' => ['nullable', 'array'],
        ], [
            'name.required' => 'Nama lengkap murid wajib diisi.',
            'grade_id.required' => 'Tingkat kelas murid wajib dipilih agar aturan lomba dapat diterapkan.',
        ]);

        $grade = GradeLevel::where('event_id', $event->id)->findOrFail($data['grade_id']);

        $this->participantService->validateCompetitionsForTeacher(
            $event,
            $grade,
            $data['competitions'] ?? [],
            $data['team_competitions'] ?? [],
            $participant
        );

        $updated = $this->participantService->updateParticipant($participant, [
            'name' => trim($data['name']),
            'group_id' => $group->id,
            'grade_id' => $grade->id,
            'gender' => $data['gender'],
            'competitions' => $data['competitions'] ?? [],
            'team_competitions' => $data['team_competitions'] ?? [],
        ], $participant->active);

        return redirect()
            ->route('teacher.portal', $token)
            ->with('success', "Data murid {$updated->name} ({$updated->participant_code}) berhasil diperbarui.");
    }
}
