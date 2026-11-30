<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Group;
use App\Models\Participant;
use App\Models\Team;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;

class BadgeCardService
{
    public function __construct(protected QrService $qrService)
    {
    }

    public function cardSizePresets(): array
    {
        return [
            '95x65' => ['label' => '9,5 × 6,5 cm (Plastik A2 / BIG-802)', 'w' => 95, 'h' => 65],
            '90x55' => ['label' => '9 × 5,5 cm (Name Tag Peniti)', 'w' => 90, 'h' => 55],
            '95x60' => ['label' => '9,5 × 6 cm (Name Tag Sedang)', 'w' => 95, 'h' => 60],
            '85x54' => ['label' => '8,5 × 5,4 cm (ID Card / KTP)', 'w' => 85, 'h' => 54],
        ];
    }

    public function paperPresets(): array
    {
        return [
            'a4' => [
                'label' => 'A4 (21 × 29,7 cm)',
                'short' => 'A4',
                'w' => 210,
                'h' => 297,
                'margin_x' => 6,
                'margin_y' => 8,
                'gap_x' => 4,
                'gap_y' => 4,
            ],
            'f4' => [
                'label' => 'F4 / Folio (21,5 × 33 cm)',
                'short' => 'F4',
                'w' => 215,
                'h' => 330,
                'margin_x' => 6,
                'margin_y' => 8,
                'gap_x' => 4,
                'gap_y' => 3,
            ],
            'legal' => [
                'label' => 'Legal (21,6 × 35,6 cm)',
                'short' => 'Legal',
                'w' => 216,
                'h' => 356,
                'margin_x' => 6,
                'margin_y' => 6,
                'gap_x' => 4,
                'gap_y' => 3,
            ],
            'letter' => [
                'label' => 'Letter / Quarto (21,6 × 27,9 cm)',
                'short' => 'Letter',
                'w' => 216,
                'h' => 279,
                'margin_x' => 6,
                'margin_y' => 8,
                'gap_x' => 4,
                'gap_y' => 4,
            ],
            'a3' => [
                'label' => 'A3 Landscape (42 × 29,7 cm)',
                'short' => 'A3',
                'w' => 420,
                'h' => 297,
                'margin_x' => 8,
                'margin_y' => 8,
                'gap_x' => 4,
                'gap_y' => 4,
            ],
            'card' => [
                'label' => 'Ukuran Kartu Langsung (1 Kartu / Hal)',
                'short' => 'Ukuran Kartu',
                'w' => null,
                'h' => null,
                'margin_x' => 2,
                'margin_y' => 2,
                'gap_x' => 0,
                'gap_y' => 0,
            ],
        ];
    }

    public function resolveLayout(?string $sizeKey, ?string $paperKey): array
    {
        $sizePresets = $this->cardSizePresets();
        $paperPresets = $this->paperPresets();

        $selectedSize = array_key_exists((string) $sizeKey, $sizePresets) ? (string) $sizeKey : '95x65';
        $selectedPaper = array_key_exists((string) $paperKey, $paperPresets) ? (string) $paperKey : 'a4';

        $card = $sizePresets[$selectedSize];
        $paper = $paperPresets[$selectedPaper];

        if ($selectedPaper === 'card') {
            $paperW = $card['w'] + 4;
            $paperH = $card['h'] + 4;
            $cols = 1;
            $rows = 1;
        } else {
            $paperW = $paper['w'];
            $paperH = $paper['h'];
            $usableW = $paperW - (2 * $paper['margin_x']);
            $usableH = $paperH - (2 * $paper['margin_y']);
            $cols = max(1, (int) floor(($usableW + $paper['gap_x']) / ($card['w'] + $paper['gap_x'])));
            $rows = max(1, (int) floor(($usableH + $paper['gap_y']) / ($card['h'] + $paper['gap_y'])));
        }

        return [
            'size_key' => $selectedSize,
            'paper_key' => $selectedPaper,
            'size' => $card,
            'paper' => $paper,
            'card_w' => $card['w'],
            'card_h' => $card['h'],
            'paper_w' => $paperW,
            'paper_h' => $paperH,
            'margin_x' => $paper['margin_x'],
            'margin_y' => $paper['margin_y'],
            'gap_x' => $paper['gap_x'],
            'gap_y' => $paper['gap_y'],
            'cols' => $cols,
            'rows' => $rows,
            'per_page' => $cols * $rows,
            'css_page_size' => "{$paperW}mm {$paperH}mm",
        ];
    }

    public function collectBadges(Event $event, ?int $groupId = null, ?int $participantId = null, bool $forPdf = false): Collection
    {
        $duplicateGroupNames = Group::where('event_id', $event->id)
            ->get(['name'])
            ->countBy('name')
            ->filter(fn($count) => $count > 1)
            ->keys()
            ->all();

        $formatTpqBadge = function (?Group $group) use ($duplicateGroupNames): string {
            if (!$group) {
                return '-';
            }
            $short = trim((string) preg_replace('/^TPQ\s+/i', '', $group->name));
            if (in_array($group->name, $duplicateGroupNames, true) && $group->area_name) {
                return $short . ' (' . $group->area_name . ')';
            }
            return $short;
        };

        $query = Participant::with(['group', 'gradeLevel', 'entries.competition'])
            ->where('event_id', $event->id)
            ->where('active', true)
            ->orderBy('participant_code')
            ->orderBy('name');

        if ($groupId) {
            $query->where('group_id', $groupId);
        }

        if ($participantId) {
            $query->where('id', $participantId);
        }

        $participants = $query->get()->map(function (Participant $p) use ($forPdf, $formatTpqBadge) {
            $qrToken = $this->qrService->getOrCreateForParticipant($p);

            return [
                'id' => $p->id,
                'type' => 'participant',
                'name' => $p->name,
                'code' => $p->participant_code,
                'group' => $p->group ? $p->group->name : '-',
                'tpq_badge' => $formatTpqBadge($p->group),
                'grade' => $p->gradeLevel ? $p->gradeLevel->name : '-',
                'comps' => $p->entries->pluck('competition.name')->filter()->implode(', '),
                'qr_svg' => $forPdf ? null : $this->qrService->renderSvg($qrToken->token_plain, 140),
                'qr_png' => $forPdf ? $this->qrService->renderPngDataUri($qrToken->token_plain, 5) : null,
            ];
        });

        $teams = collect();
        if (!$participantId) {
            $teamQuery = Team::with(['group', 'competition', 'members'])
                ->where('event_id', $event->id)
                ->orderBy('team_code');

            if ($groupId) {
                $teamQuery->where('group_id', $groupId);
            }

            $teams = $teamQuery->get()->map(function (Team $t) use ($forPdf, $formatTpqBadge) {
                $qrToken = $this->qrService->getOrCreateForTeam($t);

                return [
                    'id' => $t->id,
                    'type' => 'team',
                    'name' => $t->name,
                    'code' => $t->team_code,
                    'group' => $t->group ? $t->group->name : '-',
                    'tpq_badge' => $formatTpqBadge($t->group),
                    'grade' => 'Beregu',
                    'comps' => $t->competition ? $t->competition->name : '-',
                    'qr_svg' => $forPdf ? null : $this->qrService->renderSvg($qrToken->token_plain, 140),
                    'qr_png' => $forPdf ? $this->qrService->renderPngDataUri($qrToken->token_plain, 5) : null,
                ];
            });
        }

        return $participants->concat($teams)->values();
    }

    public function buildPdfDownload(
        Event $event,
        Collection $badges,
        array $layout,
        ?Group $group = null,
        ?Participant $singleParticipant = null
    ) {
        @ini_set('memory_limit', '256M');

        $bgPath = public_path('images/nametag-peserta-bg.jpg');
        $bgDataUri = is_file($bgPath)
            ? 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($bgPath))
            : null;

        $pages = $badges->chunk($layout['per_page']);

        // Convert mm to PDF points (1 inch = 25.4 mm = 72 pt)
        $ptPerMm = 72 / 25.4;
        $widthPt = $layout['paper_w'] * $ptPerMm;
        $heightPt = $layout['paper_h'] * $ptPerMm;

        $pdf = Pdf::loadView('badges.pdf', compact(
            'event',
            'badges',
            'pages',
            'layout',
            'bgDataUri'
        ))->setPaper([0, 0, $widthPt, $heightPt]);

        $sanitize = fn(string $val): string => trim((string) preg_replace('/[^A-Za-z0-9()_-]+/', '_', $val), '_');

        $parts = ['ID_Card'];
        if ($singleParticipant) {
            $parts[] = $sanitize($singleParticipant->participant_code . '_' . $singleParticipant->name);
        } elseif ($group) {
            $label = $group->name . ($group->area_name ? ' (' . $group->area_name . ')' : '');
            $parts[] = $sanitize($label);
        } else {
            $parts[] = 'Semua_Peserta';
        }
        $parts[] = strtoupper($layout['paper']['short']);
        $parts[] = $layout['size_key'];

        return $pdf->download(implode('_', array_filter($parts)) . '.pdf');
    }
}
