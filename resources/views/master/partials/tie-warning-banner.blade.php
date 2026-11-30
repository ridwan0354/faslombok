@if(isset($ties) && $ties->isNotEmpty())
<div class="bg-amber-50 border border-amber-300 rounded-2xl p-4 shadow-xs space-y-2.5">
    <div class="flex items-start space-x-2.5">
        <svg class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <div class="space-y-1">
            <h3 class="text-xs sm:text-sm font-extrabold text-amber-950">
                Perhatian: Ditemukan Nilai Seri / Sama di Posisi Juara (Top 6)
            </h3>
            <p class="text-[11px] text-amber-900 leading-relaxed">
                Sistem otomatis mengurutkan sementara berdasarkan <strong>nilai kriteria bobot terbesar</strong>. Untuk membedakan skor secara resmi sebelum publikasi, panitia dapat menambahkan/mengurangi <strong>Poin Penentu (Tie-Break)</strong> (misal <code class="font-mono font-bold">+0.5</code> atau <code class="font-mono font-bold">+1</code>) pada tabel di bawah setelah musyawarah juri.
            </p>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
        @foreach($ties as $tie)
        <div class="bg-white/90 border border-amber-200 rounded-xl px-3 py-2 text-xs">
            <div class="font-extrabold text-amber-950">
                Nilai Sama: <span class="font-mono text-rose-700">{{ number_format($tie['score'], 1) }} Poin</span>
            </div>
            <ul class="mt-1 space-y-0.5 text-[11px] text-slate-700">
                @foreach($tie['entries'] as $te)
                    <li>
                        • <span class="font-bold">{{ $te['name'] }}</span>
                        <span class="text-slate-500">({{ $te['group'] }})</span>
                        — <span class="font-semibold text-emerald-800">{{ $te['award_label'] ?? 'Peringkat #' . $te['rank'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
        @endforeach
    </div>
</div>
@endif
