<div class="space-y-2">
    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Pilih Cabang Lomba Sesuai Kelas</label>
    <div class="space-y-1.5 max-h-48 overflow-y-auto p-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs">
        <template x-if="!{{ $formVar }}.grade_id">
            <p class="text-xs text-slate-400 italic py-2 text-center">
                Pilih tingkat kelas terlebih dahulu untuk melihat daftar lomba yang diperbolehkan.
            </p>
        </template>
        <template x-if="{{ $formVar }}.grade_id && matchingIndividual({{ $formVar }}.grade_id).length === 0">
            <p class="text-xs text-amber-700 py-2 text-center">
                Tidak ada lomba individu khusus kelas ini. Cek pilihan lomba tingkat di atasnya di bawah.
            </p>
        </template>
        <template x-for="c in matchingIndividual({{ $formVar }}.grade_id)" :key="'{{ $prefix }}-m-' + c.id">
            <label class="flex items-start space-x-2 py-1 px-1.5 rounded-lg hover:bg-white cursor-pointer transition-colors">
                <input type="checkbox" name="competitions[]" :value="c.id"
                       :checked="{{ $formVar }}.competitions.includes(c.id)"
                       @change="toggleComp({{ $formVar }}.competitions, c.id, $event.target.checked)"
                       class="rounded text-emerald-600 focus:ring-emerald-500 mt-0.5">
                <span class="text-slate-800 font-medium">
                    <span x-text="c.name"></span>
                    <span class="block text-[10px] text-emerald-700" x-text="'Syarat: ' + c.grade_label"></span>
                </span>
            </label>
        </template>
    </div>

    <template x-if="{{ $formVar }}.grade_id && upwardIndividual({{ $formVar }}.grade_id).length > 0">
        <div class="border border-indigo-200 rounded-xl bg-indigo-50/50 p-2.5 space-y-2">
            <button type="button" @click="{{ $upwardVar }} = !{{ $upwardVar }}"
                    class="w-full flex items-center justify-between text-[11px] font-bold text-indigo-900 cursor-pointer">
                <span>Lomba Tingkat di Atasnya (Diperbolehkan sesuai aturan)</span>
                <span x-text="{{ $upwardVar }} ? 'Tutup ▲' : 'Lihat (' + upwardIndividual({{ $formVar }}.grade_id).length + ') ▼'"></span>
            </button>
            <div x-show="{{ $upwardVar }}" class="space-y-1 max-h-36 overflow-y-auto pt-1 border-t border-indigo-200/70">
                <template x-for="c in upwardIndividual({{ $formVar }}.grade_id)" :key="'{{ $prefix }}-u-' + c.id">
                    <label class="flex items-start space-x-2 py-1 px-1.5 rounded-lg hover:bg-white cursor-pointer text-xs">
                        <input type="checkbox" name="competitions[]" :value="c.id"
                               :checked="{{ $formVar }}.competitions.includes(c.id)"
                               @change="toggleComp({{ $formVar }}.competitions, c.id, $event.target.checked)"
                               class="rounded text-indigo-600 focus:ring-indigo-500 mt-0.5">
                        <span class="text-slate-800 font-medium">
                            <span x-text="c.name"></span>
                            <span class="ml-1 px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-800 text-[9px] font-bold">Tingkat Atas (Boleh)</span>
                            <span class="block text-[10px] text-slate-500" x-text="'Syarat: ' + c.grade_label"></span>
                        </span>
                    </label>
                </template>
            </div>
        </div>
    </template>
</div>

<template x-if="{{ $formVar }}.grade_id && eligibleTeams({{ $formVar }}.grade_id).length > 0">
    <div>
        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">Lomba Beregu / Tim Kelompok</label>
        <div class="space-y-1 p-2.5 bg-purple-50/70 border border-purple-200 rounded-xl text-xs">
            <template x-for="tc in eligibleTeams({{ $formVar }}.grade_id)" :key="'{{ $prefix }}-t-' + tc.id">
                <label class="flex items-center space-x-2 py-1 px-1.5 rounded-lg hover:bg-white cursor-pointer">
                    <input type="checkbox" name="team_competitions[]" :value="tc.id"
                           :checked="{{ $formVar }}.team_competitions.includes(tc.id)"
                           @change="toggleComp({{ $formVar }}.team_competitions, tc.id, $event.target.checked)"
                           class="rounded text-purple-600 focus:ring-purple-500">
                    <span class="text-purple-950 font-semibold" x-text="tc.name + ' (Gabung Tim ' + @js($group->name) + ')'"></span>
                </label>
            </template>
        </div>
    </div>
</template>
