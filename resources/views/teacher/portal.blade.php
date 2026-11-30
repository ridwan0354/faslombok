@extends('layouts.app')

@section('title', "Portal Guru {$group->name}" . ($group->area_name ? " ({$group->area_name})" : '') . " - FAS Lombok 2026")

@push('meta')
@php
    $ogGroupLabel = $group->name . ($group->area_name ? " (Kelompok {$group->area_name})" : '');
    $ogTitle = "Portal Guru — {$ogGroupLabel} | FAS Lombok 2026";
    $ogDesc = "Daftar murid & cabang lomba {$ogGroupLabel} untuk Festival Anak Sholeh & Bazar Remaja Lombok 2026.";
    $thumbVersion = substr(md5($group->name . '|' . $group->area_name . '|' . $stats['total']), 0, 8);
    $ogImage = route('teacher.thumbnail', $group->teacher_access_token) . '?v=' . $thumbVersion;
@endphp
<meta name="description" content="{{ $ogDesc }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Festival Anak Sholeh & Bazar Remaja Lombok 2026">
<meta property="og:title" content="{{ $ogTitle }}">
<meta property="og:description" content="{{ $ogDesc }}">
<meta property="og:url" content="{{ route('teacher.portal', $group->teacher_access_token) }}">
<meta property="og:image" content="{{ $ogImage }}">
<meta property="og:image:type" content="image/png">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $ogTitle }}">
<meta name="twitter:description" content="{{ $ogDesc }}">
<meta name="twitter:image" content="{{ $ogImage }}">
@endpush

@push('styles')
<style>
    [x-cloak] { display: none !important; }
</style>
@endpush

@section('body')
<script>
function teacherPortal(config) {
    return {
        grades: config.grades || [],
        competitions: config.competitions || [],
        canEdit: Boolean(config.canEdit),
        search: '',
        statusFilter: 'all',
        showAddModal: false,
        showEditModal: false,
        showUpwardAdd: false,
        showUpwardEdit: false,
        addForm: {
            name: '',
            gender: 'L',
            grade_id: '',
            competitions: [],
            team_competitions: [],
        },
        editForm: {
            id: '',
            code: '',
            name: '',
            gender: 'L',
            grade_id: '',
            is_override: false,
            competitions: [],
            team_competitions: [],
            existing_comp_ids: [],
        },
        gradeOrder(gradeId) {
            if (!gradeId) return null;
            const g = this.grades.find(item => Number(item.id) === Number(gradeId));
            return g ? Number(g.sort_order) : null;
        },
        classifyCompetition(comp, gradeId) {
            if (!comp.grade_ids || comp.grade_ids.length === 0) {
                return 'open';
            }
            if (!gradeId) {
                return 'no_grade';
            }
            const gid = Number(gradeId);
            if (comp.grade_ids.includes(gid)) {
                return 'match';
            }
            const order = this.gradeOrder(gid);
            if (order !== null && comp.min_order !== null && order < comp.min_order) {
                return 'upward';
            }
            return 'downward';
        },
        matchingIndividual(gradeId) {
            if (!gradeId) return [];
            return this.competitions.filter(c =>
                c.format === 'individual' && ['match', 'open'].includes(this.classifyCompetition(c, gradeId))
            );
        },
        upwardIndividual(gradeId) {
            if (!gradeId) return [];
            return this.competitions.filter(c =>
                c.format === 'individual' && this.classifyCompetition(c, gradeId) === 'upward'
            );
        },
        eligibleTeams(gradeId) {
            if (!gradeId) return [];
            return this.competitions.filter(c =>
                c.format === 'team' && ['match', 'open', 'upward'].includes(this.classifyCompetition(c, gradeId))
            );
        },
        preservedOverrideComps(form) {
            if (!form.is_override || !form.grade_id) return [];
            const selectedAll = [...form.competitions, ...form.team_competitions];
            return this.competitions.filter(c =>
                selectedAll.includes(Number(c.id))
                && (form.existing_comp_ids || []).includes(Number(c.id))
                && this.classifyCompetition(c, form.grade_id) === 'downward'
            );
        },
        legacyDownwardComps(form) {
            if (form.is_override || !form.grade_id) return [];
            return this.competitions.filter(c =>
                (form.existing_comp_ids || []).includes(Number(c.id))
                && this.classifyCompetition(c, form.grade_id) === 'downward'
            );
        },
        pruneDisallowedSelections(form, keepOverride = false) {
            const gid = form.grade_id;
            const keepIds = keepOverride && form.is_override ? (form.existing_comp_ids || []) : [];
            form.competitions = form.competitions.filter(cid => {
                const comp = this.competitions.find(c => Number(c.id) === Number(cid));
                if (!comp) return false;
                if (keepIds.includes(Number(cid))) return true;
                return ['match', 'open', 'upward'].includes(this.classifyCompetition(comp, gid));
            });
            form.team_competitions = form.team_competitions.filter(cid => {
                const comp = this.competitions.find(c => Number(c.id) === Number(cid));
                if (!comp) return false;
                if (keepIds.includes(Number(cid))) return true;
                return ['match', 'open', 'upward'].includes(this.classifyCompetition(comp, gid));
            });
        },
        toggleComp(list, id, checked) {
            const numId = Number(id);
            if (checked) {
                if (!list.includes(numId)) list.push(numId);
            } else {
                const idx = list.indexOf(numId);
                if (idx > -1) list.splice(idx, 1);
            }
        },
        openAdd() {
            this.addForm = {
                name: '',
                gender: 'L',
                grade_id: '',
                competitions: [],
                team_competitions: [],
            };
            this.showUpwardAdd = false;
            this.showAddModal = true;
        },
        openEdit(p) {
            const indIds = (p.comp_ids || []).map(Number);
            const teamIds = (p.team_comp_ids || []).map(Number);
            const gid = p.grade_id ? String(p.grade_id) : '';
            this.editForm = {
                id: p.id,
                code: p.code,
                name: p.name,
                gender: p.gender || 'L',
                grade_id: gid,
                is_override: Boolean(p.is_override),
                competitions: [...indIds],
                team_competitions: [...teamIds],
                existing_comp_ids: [...indIds, ...teamIds],
            };
            // Expand upward section automatically if student already has any upward competition
            this.showUpwardEdit = indIds.some(cid => {
                const comp = this.competitions.find(c => Number(c.id) === cid);
                return comp && this.classifyCompetition(comp, gid) === 'upward';
            });
            this.pruneDisallowedSelections(this.editForm, true);
            this.showEditModal = true;
        },
        matchesRow(name, code, status) {
            const q = this.search.trim().toLowerCase();
            const matchText = !q || name.toLowerCase().includes(q) || code.toLowerCase().includes(q);
            const matchStatus = this.statusFilter === 'all' || status === this.statusFilter;
            return matchText && matchStatus;
        }
    };
}
</script>

<div class="min-h-screen flex flex-col bg-slate-100/80"
     x-data="teacherPortal({
         grades: @js($grades->map(fn($g) => ['id' => $g->id, 'name' => $g->name, 'sort_order' => $g->sort_order])->values()->all()),
         competitions: @js($competitions->values()->all()),
         canEdit: @js((bool) $group->teacher_can_edit),
     })">
    <!-- Top Header -->
    <header class="bg-gradient-to-r from-purple-950 via-purple-900 to-pink-950 text-white sticky top-0 z-30 shadow-md border-b border-amber-400/30">
        <div class="max-w-5xl mx-auto px-4 py-3.5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center space-x-3">
                <img src="/images/logo.png" alt="FAS Lombok 2026" class="w-9 h-9 object-contain drop-shadow-sm">
                <div>
                    <div class="text-[11px] text-amber-300 font-bold uppercase tracking-wider">Portal Guru TPQ / Kelompok</div>
                    <h1 class="text-sm sm:text-base font-black leading-tight">
                        {{ $group->name }}@if($group->area_name) <span class="font-semibold text-purple-200">({{ $group->area_name }})</span>@endif
                    </h1>
                </div>
            </div>

            <div class="flex items-center gap-2">
                @if($group->teacher_can_edit)
                    <span class="px-3 py-1 rounded-full text-[11px] font-bold bg-emerald-500/20 text-emerald-200 border border-emerald-400/40">
                        ✓ Izin Tambah &amp; Ubah Aktif
                    </span>
                @else
                    <span class="px-3 py-1 rounded-full text-[11px] font-bold bg-rose-500/25 text-rose-100 border border-rose-300/40">
                        🔒 Mode Hanya Lihat
                    </span>
                @endif
            </div>
        </div>
    </header>

    <main class="flex-1 max-w-5xl w-full mx-auto px-4 py-6 space-y-5">
        <!-- Flash & Validation Alerts -->
        @if(session('success'))
            <div class="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-900 flex items-start space-x-3 shadow-xs">
                <svg class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div class="text-xs sm:text-sm font-semibold">{{ session('success') }}</div>
            </div>
        @endif

        @if(session('error'))
            <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-900 flex items-start space-x-3 shadow-xs">
                <svg class="w-5 h-5 text-rose-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div class="text-xs sm:text-sm font-semibold">{{ session('error') }}</div>
            </div>
        @endif

        @if($errors->any())
            <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-300 text-rose-900 space-y-1 shadow-xs">
                <div class="text-xs sm:text-sm font-extrabold">Gagal menyimpan data murid:</div>
                <ul class="list-disc list-inside text-xs space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Hero Info & Add Button -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200 shadow-xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-lg sm:text-xl font-black text-purple-950">Daftar Murid &amp; Cabang Lomba</h2>
                    <p class="text-xs text-slate-600 mt-1">
                        Kelompok / TPQ: <span class="font-bold text-slate-900">{{ $group->name }}</span>
                        @if($group->area_name) • Wilayah {{ $group->area_name }} @endif
                        • {{ $event?->name ?? 'Festival Anak Sholeh 2026' }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a href="{{ route('teacher.id-cards', $group->teacher_access_token) }}"
                       class="px-4 py-2.5 rounded-xl bg-white hover:bg-indigo-50 text-indigo-900 border border-indigo-200 font-bold text-xs shadow-xs flex items-center justify-center space-x-1.5 transition-colors">
                        <svg class="w-4 h-4 text-indigo-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/></svg>
                        <span>Download ID Card (Sekaligus)</span>
                    </a>
                    @if($group->teacher_can_edit)
                        <button type="button" @click="openAdd()"
                                class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-purple-800 to-pink-700 hover:from-purple-900 hover:to-pink-800 text-white font-bold text-xs shadow-sm flex items-center justify-center space-x-1.5 cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            <span>Tambah Murid Baru</span>
                        </button>
                    @endif
                </div>
            </div>

            @if(!$group->teacher_can_edit)
                <div class="p-3 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-start space-x-2.5">
                    <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    <span>
                        <strong>Mode Hanya Lihat:</strong> Panitia Master Admin saat ini mengunci penambahan dan pengubahan data untuk TPQ ini. Anda tetap dapat memantau daftar murid dan lomba yang diikuti.
                    </span>
                </div>
            @endif

            <div class="p-3 rounded-2xl bg-indigo-50/70 border border-indigo-200 text-[11px] sm:text-xs text-indigo-950">
                <span class="font-extrabold">Aturan Pemilihan Lomba Berdasarkan Tingkat Kelas:</span>
                Murid diperbolehkan mengikuti lomba <strong class="text-emerald-800">sesuai tingkat kelasnya</strong> atau lomba di <strong class="text-indigo-800">tingkat kelas di atasnya</strong>, dan <strong class="text-rose-700">tidak boleh mengikuti lomba di bawah tingkat kelasnya</strong>.
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="bg-white rounded-2xl p-3.5 border border-slate-200 shadow-xs">
                <div class="text-[11px] font-bold text-slate-500">Total Murid</div>
                <div class="text-xl font-black text-slate-900 mt-0.5">{{ $stats['total'] }}</div>
            </div>
            <div class="bg-white rounded-2xl p-3.5 border border-emerald-200 shadow-xs">
                <div class="text-[11px] font-bold text-emerald-700">Sudah Sesuai / Lolos</div>
                <div class="text-xl font-black text-emerald-800 mt-0.5">{{ $stats['eligible'] }}</div>
            </div>
            <div class="bg-white rounded-2xl p-3.5 border border-slate-200 shadow-xs">
                <div class="text-[11px] font-bold text-slate-500">Belum Pilih Lomba</div>
                <div class="text-xl font-black text-slate-700 mt-0.5">{{ $stats['empty'] }}</div>
            </div>
            <div class="bg-white rounded-2xl p-3.5 border {{ $stats['mismatch'] > 0 ? 'border-rose-300 bg-rose-50/40' : 'border-slate-200' }} shadow-xs">
                <div class="text-[11px] font-bold {{ $stats['mismatch'] > 0 ? 'text-rose-700' : 'text-slate-500' }}">Tidak Sesuai Kelas</div>
                <div class="text-xl font-black {{ $stats['mismatch'] > 0 ? 'text-rose-700' : 'text-slate-700' }} mt-0.5">{{ $stats['mismatch'] }}</div>
            </div>
        </div>

        <!-- Search & Filter -->
        <div class="bg-white rounded-2xl p-3.5 border border-slate-200 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="relative flex-1">
                <input type="text" x-model="search" placeholder="Cari nama murid atau kode peserta..."
                       class="w-full pl-9 pr-3.5 py-2 text-xs border border-slate-300 rounded-xl focus:ring-1 focus:ring-purple-600 focus:outline-none">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-bold">
                <button type="button" @click="statusFilter = 'all'"
                        :class="statusFilter === 'all' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                        class="px-3 py-1.5 rounded-xl transition-colors cursor-pointer">Semua</button>
                <button type="button" @click="statusFilter = 'eligible'"
                        :class="statusFilter === 'eligible' ? 'bg-emerald-700 text-white' : 'bg-emerald-50 text-emerald-800 hover:bg-emerald-100'"
                        class="px-3 py-1.5 rounded-xl transition-colors cursor-pointer">Lolos</button>
                <button type="button" @click="statusFilter = 'empty'"
                        :class="statusFilter === 'empty' ? 'bg-slate-700 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                        class="px-3 py-1.5 rounded-xl transition-colors cursor-pointer">Belum Ada Lomba</button>
                @if($stats['mismatch'] > 0)
                <button type="button" @click="statusFilter = 'mismatch'"
                        :class="statusFilter === 'mismatch' ? 'bg-rose-700 text-white' : 'bg-rose-50 text-rose-800 hover:bg-rose-100'"
                        class="px-3 py-1.5 rounded-xl transition-colors cursor-pointer">Tidak Sesuai ({{ $stats['mismatch'] }})</button>
                @endif
            </div>
        </div>

        <!-- Desktop Table View -->
        <div class="hidden md:block bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs sm:text-sm">
                    <thead class="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200">
                        <tr>
                            <th class="py-3 px-4">Kode</th>
                            <th class="py-3 px-4">Nama Murid</th>
                            <th class="py-3 px-4 text-center">L/P</th>
                            <th class="py-3 px-4">Tingkat Kelas</th>
                            <th class="py-3 px-4">Cabang Lomba Diikuti</th>
                            <th class="py-3 px-4">Status Kesesuaian</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        @forelse($participants as $p)
                        @php
                            $rowPayload = [
                                'id' => $p->id,
                                'code' => $p->participant_code,
                                'name' => $p->name,
                                'gender' => $p->gender,
                                'grade_id' => $p->grade_id,
                                'is_override' => (bool) $p->eligibility_override,
                                'comp_ids' => $p->entries->pluck('competition_id')->values()->all(),
                                'team_comp_ids' => $p->teams->pluck('competition_id')->filter()->values()->all(),
                            ];
                        @endphp
                        <tr x-show="matchesRow(@js($p->name), @js($p->participant_code), @js($p->eligibility['status']))"
                            class="transition-colors {{ $p->eligibility['status'] === 'mismatch' ? 'bg-rose-50/50 hover:bg-rose-50' : 'hover:bg-slate-50' }}">
                            <td class="py-3.5 px-4 font-mono font-bold text-emerald-800 text-xs whitespace-nowrap">{{ $p->participant_code }}</td>
                            <td class="py-3.5 px-4 font-bold text-slate-900">{{ $p->name }}</td>
                            <td class="py-3.5 px-4 text-center">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $p->gender === 'L' ? 'bg-blue-100 text-blue-800' : 'bg-pink-100 text-pink-800' }}">
                                    {{ $p->gender }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-slate-600 font-semibold whitespace-nowrap">
                                {{ $p->gradeLevel ? $p->gradeLevel->name : 'Belum diisi' }}
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="flex flex-wrap gap-1">
                                    @foreach($p->entries as $entry)
                                        @php $isMismatch = in_array($entry->competition_id, $p->eligibility['mismatched_competition_ids']); @endphp
                                        <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold border {{ $isMismatch ? 'bg-rose-100 text-rose-900 border-rose-300' : 'bg-emerald-50 text-emerald-800 border-emerald-200' }}">
                                            {{ $isMismatch ? '⚠ ' : '' }}{{ $entry->competition->name }}
                                        </span>
                                    @endforeach
                                    @foreach($p->teams as $team)
                                        @if($team->competition)
                                            @php $isTeamMismatch = in_array($team->competition_id, $p->eligibility['mismatched_competition_ids']); @endphp
                                            <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold border {{ $isTeamMismatch ? 'bg-rose-100 text-rose-900 border-rose-300' : 'bg-purple-50 text-purple-800 border-purple-200' }}">
                                                {{ $isTeamMismatch ? '⚠ ' : '' }}{{ $team->competition->name }} (Tim)
                                            </span>
                                        @endif
                                    @endforeach
                                    @if($p->entries->isEmpty() && $p->teams->isEmpty())
                                        <span class="text-slate-400 text-xs">Belum ada lomba</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3.5 px-4">
                                @if($p->eligibility['status'] === 'mismatch')
                                    <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-300">
                                        Tidak Sesuai
                                    </span>
                                    <p class="text-[11px] text-rose-700 mt-1 leading-snug max-w-[230px]">{{ $p->eligibility['keterangan'] }}</p>
                                @elseif($p->eligibility['status'] === 'eligible')
                                    <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold {{ !empty($p->eligibility['is_override']) ? 'bg-teal-100 text-teal-800 border border-teal-300' : 'bg-emerald-100 text-emerald-800' }}">
                                        {{ $p->eligibility['label'] }}
                                    </span>
                                    @if(!empty($p->eligibility['is_override']) || \Illuminate\Support\Str::startsWith($p->eligibility['keterangan'], 'Lolos ('))
                                        <p class="text-[11px] {{ !empty($p->eligibility['is_override']) ? 'text-teal-700' : 'text-emerald-700' }} mt-1 leading-snug max-w-[230px]">{{ $p->eligibility['keterangan'] }}</p>
                                    @endif
                                @else
                                    <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">
                                        Belum Ada Lomba
                                    </span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <a href="{{ route('teacher.id-cards', ['token' => $group->teacher_access_token, 'participant_id' => $p->id]) }}"
                                       title="Pilih ukuran &amp; cetak ID Card murid ini"
                                       class="px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-bold text-xs border border-indigo-200 transition-colors inline-flex items-center space-x-1">
                                        <svg class="w-3.5 h-3.5 text-indigo-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/></svg>
                                        <span>ID Card</span>
                                    </a>
                                    <a href="{{ route('teacher.id-cards.pdf', ['token' => $group->teacher_access_token, 'participant_id' => $p->id, 'paper' => 'card']) }}"
                                       title="Download langsung PDF ID Card 1 kartu"
                                       class="px-2 py-1.5 rounded-lg bg-purple-50 hover:bg-purple-100 text-purple-800 font-bold text-xs border border-purple-200 transition-colors inline-flex items-center space-x-1">
                                        <svg class="w-3.5 h-3.5 text-purple-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                        <span>PDF</span>
                                    </a>
                                    @if($group->teacher_can_edit)
                                    <button type="button" @click="openEdit(@js($rowPayload))"
                                            class="px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold text-xs border border-emerald-200 transition-colors inline-flex items-center space-x-1 cursor-pointer">
                                        <svg class="w-3.5 h-3.5 text-emerald-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        <span>Edit</span>
                                    </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-400">
                                Belum ada murid terdaftar untuk {{ $group->name }}.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Mobile Card List View -->
        <div class="md:hidden space-y-3">
            @forelse($participants as $p)
            @php
                $rowPayload = [
                    'id' => $p->id,
                    'code' => $p->participant_code,
                    'name' => $p->name,
                    'gender' => $p->gender,
                    'grade_id' => $p->grade_id,
                    'is_override' => (bool) $p->eligibility_override,
                    'comp_ids' => $p->entries->pluck('competition_id')->values()->all(),
                    'team_comp_ids' => $p->teams->pluck('competition_id')->filter()->values()->all(),
                ];
            @endphp
            <div x-show="matchesRow(@js($p->name), @js($p->participant_code), @js($p->eligibility['status']))"
                 class="bg-white rounded-2xl p-4 border shadow-xs space-y-3 {{ $p->eligibility['status'] === 'mismatch' ? 'border-rose-300 bg-rose-50/40' : 'border-slate-200' }}">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="font-mono text-[11px] font-bold text-emerald-800">{{ $p->participant_code }}</span>
                        <h3 class="text-sm font-extrabold text-slate-900">{{ $p->name }}</h3>
                        <div class="text-xs text-slate-600 mt-0.5">
                            {{ $p->gender === 'L' ? 'Laki-laki' : 'Perempuan' }} • <span class="font-semibold">{{ $p->gradeLevel ? $p->gradeLevel->name : 'Kelas belum diisi' }}</span>
                        </div>
                    </div>
                    @if($p->eligibility['status'] === 'mismatch')
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-300 shrink-0">Tidak Sesuai</span>
                    @elseif($p->eligibility['status'] === 'eligible')
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0 {{ !empty($p->eligibility['is_override']) ? 'bg-teal-100 text-teal-800 border border-teal-300' : 'bg-emerald-100 text-emerald-800' }}">
                            {{ $p->eligibility['label'] }}
                        </span>
                    @else
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 shrink-0">Belum Ada Lomba</span>
                    @endif
                </div>

                <div class="flex flex-wrap gap-1">
                    @foreach($p->entries as $entry)
                        @php $isMismatch = in_array($entry->competition_id, $p->eligibility['mismatched_competition_ids']); @endphp
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold border {{ $isMismatch ? 'bg-rose-100 text-rose-900 border-rose-300' : 'bg-emerald-50 text-emerald-800 border-emerald-200' }}">
                            {{ $isMismatch ? '⚠ ' : '' }}{{ $entry->competition->name }}
                        </span>
                    @endforeach
                    @foreach($p->teams as $team)
                        @if($team->competition)
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold border bg-purple-50 text-purple-800 border-purple-200">
                                {{ $team->competition->name }} (Tim)
                            </span>
                        @endif
                    @endforeach
                    @if($p->entries->isEmpty() && $p->teams->isEmpty())
                        <span class="text-slate-400 text-xs">Belum didaftarkan lomba</span>
                    @endif
                </div>

                @if($p->eligibility['status'] === 'mismatch' || !empty($p->eligibility['is_override']) || \Illuminate\Support\Str::startsWith($p->eligibility['keterangan'], 'Lolos ('))
                    <p class="text-[11px] leading-snug {{ $p->eligibility['status'] === 'mismatch' ? 'text-rose-700' : (!empty($p->eligibility['is_override']) ? 'text-teal-700' : 'text-emerald-700') }}">
                        {{ $p->eligibility['keterangan'] }}
                    </p>
                @endif

                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <a href="{{ route('teacher.id-cards', ['token' => $group->teacher_access_token, 'participant_id' => $p->id]) }}"
                       class="flex-1 py-2 px-3 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-bold text-xs border border-indigo-200 transition-colors text-center">
                        Atur &amp; Cetak ID Card
                    </a>
                    <a href="{{ route('teacher.id-cards.pdf', ['token' => $group->teacher_access_token, 'participant_id' => $p->id, 'paper' => 'card']) }}"
                       class="py-2 px-3 rounded-xl bg-purple-50 hover:bg-purple-100 text-purple-800 font-bold text-xs border border-purple-200 transition-colors text-center">
                        Download PDF
                    </a>
                    @if($group->teacher_can_edit)
                    <button type="button" @click="openEdit(@js($rowPayload))"
                            class="flex-1 py-2 px-3 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold text-xs border border-emerald-200 transition-colors cursor-pointer">
                        Edit Data &amp; Lomba
                    </button>
                    @endif
                </div>
            </div>
            @empty
            <div class="bg-white rounded-2xl p-6 border border-slate-200 text-center text-xs text-slate-400">
                Belum ada murid terdaftar untuk {{ $group->name }}.
            </div>
            @endforelse
        </div>
    </main>

    @if($group->teacher_can_edit)
    <!-- Modal Tambah Murid Baru -->
    <div x-show="showAddModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl p-6 max-w-lg w-full shadow-2xl space-y-4 max-h-[92vh] overflow-y-auto" @click.away="showAddModal = false">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <h3 class="text-base font-extrabold text-slate-900">Tambah Murid Baru</h3>
                    <p class="text-[11px] text-slate-500">{{ $group->name }}@if($group->area_name) ({{ $group->area_name }})@endif</p>
                </div>
                <button type="button" @click="showAddModal = false" class="text-slate-400 hover:text-slate-600">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form action="{{ route('teacher.participants.store', $group->teacher_access_token) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Nama Lengkap Murid</label>
                    <input type="text" name="name" x-model="addForm.name" required placeholder="Contoh: Muhammad Ali"
                           class="w-full px-3.5 py-2 text-xs border border-slate-300 rounded-xl focus:ring-1 focus:ring-purple-600">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Jenis Kelamin</label>
                        <select name="gender" x-model="addForm.gender" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl focus:ring-1 focus:ring-purple-600 font-medium">
                            <option value="L">Laki-laki (L)</option>
                            <option value="P">Perempuan (P)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Tingkat Kelas</label>
                        <select name="grade_id" x-model="addForm.grade_id" @change="pruneDisallowedSelections(addForm, false)" required
                                class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl focus:ring-1 focus:ring-purple-600 font-medium">
                            <option value="">-- Pilih Kelas --</option>
                            @foreach($grades as $gr)
                                <option value="{{ $gr->id }}">{{ $gr->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                @include('teacher.partials.competition-fields', [
                    'formVar' => 'addForm',
                    'upwardVar' => 'showUpwardAdd',
                    'prefix' => 'add',
                ])

                <div class="pt-2 flex justify-end space-x-2">
                    <button type="button" @click="showAddModal = false" class="px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-gradient-to-r from-purple-800 to-pink-700 hover:from-purple-900 hover:to-pink-800 text-white text-xs font-bold rounded-xl shadow-xs cursor-pointer">Simpan Murid</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Murid & Lomba -->
    <div x-show="showEditModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl p-6 max-w-lg w-full shadow-2xl space-y-4 max-h-[92vh] overflow-y-auto" @click.away="showEditModal = false">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <h3 class="text-base font-extrabold text-slate-900">Edit Murid &amp; Cabang Lomba</h3>
                    <p class="text-[11px] font-mono text-emerald-700 font-bold" x-text="editForm.code"></p>
                </div>
                <button type="button" @click="showEditModal = false" class="text-slate-400 hover:text-slate-600">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <form :action="'/akses-guru/{{ $group->teacher_access_token }}/peserta/' + editForm.id" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Nama Lengkap Murid</label>
                    <input type="text" name="name" x-model="editForm.name" required
                           class="w-full px-3.5 py-2 text-xs border border-slate-300 rounded-xl focus:ring-1 focus:ring-purple-600">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Jenis Kelamin</label>
                        <select name="gender" x-model="editForm.gender" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl focus:ring-1 focus:ring-purple-600 font-medium">
                            <option value="L">Laki-laki (L)</option>
                            <option value="P">Perempuan (P)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Tingkat Kelas</label>
                        <select name="grade_id" x-model="editForm.grade_id" @change="pruneDisallowedSelections(editForm, false)" required
                                class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl focus:ring-1 focus:ring-purple-600 font-medium">
                            <option value="">-- Pilih Kelas --</option>
                            @foreach($grades as $gr)
                                <option value="{{ $gr->id }}">{{ $gr->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <template x-if="legacyDownwardComps(editForm).length > 0">
                    <div class="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-[11px] text-rose-800">
                        <strong>Perhatian:</strong> Lomba berikut berada di bawah tingkat kelas murid (<span class="font-bold" x-text="legacyDownwardComps(editForm).map(c => c.name).join(', ')"></span>) sehingga tidak dapat dipilih lagi dan akan dilepas saat disimpan.
                    </div>
                </template>

                <template x-if="preservedOverrideComps(editForm).length > 0">
                    <div class="p-2.5 rounded-xl bg-teal-50 border border-teal-200 space-y-1.5 text-xs">
                        <div class="text-[11px] font-bold text-teal-900">Izin Khusus Master Admin (Dipertahankan):</div>
                        <template x-for="c in preservedOverrideComps(editForm)" :key="'ov-' + c.id">
                            <label class="flex items-center space-x-2 cursor-pointer">
                                <input type="checkbox" :name="c.format === 'team' ? 'team_competitions[]' : 'competitions[]'" :value="c.id"
                                       :checked="(c.format === 'team' ? editForm.team_competitions : editForm.competitions).includes(c.id)"
                                       @change="toggleComp(c.format === 'team' ? editForm.team_competitions : editForm.competitions, c.id, $event.target.checked)"
                                       class="rounded text-teal-600">
                                <span class="text-teal-950 font-semibold" x-text="c.name"></span>
                            </label>
                        </template>
                    </div>
                </template>

                @include('teacher.partials.competition-fields', [
                    'formVar' => 'editForm',
                    'upwardVar' => 'showUpwardEdit',
                    'prefix' => 'edit',
                ])

                <div class="pt-2 flex justify-end space-x-2">
                    <button type="button" @click="showEditModal = false" class="px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-gradient-to-r from-purple-800 to-pink-700 hover:from-purple-900 hover:to-pink-800 text-white text-xs font-bold rounded-xl shadow-xs cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection
