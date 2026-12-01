@extends('layouts.app')
@section('title', 'Ringkasan laporan')
@section('home', route('laporan.summary'))
@section('nav') @include('laporan._nav') @endsection

@section('content')
@php
    use App\Services\SurveyReport;
    $people = $r['people'];
    $flagsByPerson = collect($r['flags'])->groupBy('code');
    $toneStyle = [
        'bad' => ['bg-red-500', 'text-slate-900'],
        'mid' => ['bg-amber-400', 'text-slate-900'],
        'good' => ['bg-emerald-500', 'text-slate-900'],
        'info' => ['bg-slate-400', 'text-slate-700'],
    ];
@endphp

<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Hasil Survei Kesehatan Mental</h1>
        <p class="mt-1 text-sm text-slate-500">Per {{ now()->translatedFormat('d F Y, H:i') }}</p>
    </div>
    @include('laporan._legend')
</div>

@if (empty($people))
    <div class="mt-8 rounded-2xl border border-stone-200 bg-white p-8 text-center text-slate-500">Belum ada jawaban yang masuk.</div>
@else

{{-- 1. Kesimpulan --}}
<section class="mt-6 break-inside-avoid rounded-2xl border border-teal-200 bg-white p-5 shadow-sm sm:p-6">
    <h2 class="text-lg font-bold text-teal-900">Kesimpulan</h2>
    <ul class="mt-3 space-y-2.5">
        @foreach ($r['conclusion'] as $item)
            <li class="flex gap-3 text-[15px] leading-relaxed {{ $toneStyle[$item['tone']][1] }}">
                <span class="mt-2 size-2.5 shrink-0 rounded-full {{ $toneStyle[$item['tone']][0] }}"></span>
                <span>{{ $item['text'] }}</span>
            </li>
        @endforeach
    </ul>
</section>

{{-- 2. Skor per topik (ringkas, 6 kotak) --}}
<section class="mt-6 break-inside-avoid">
    <h2 class="text-lg font-bold text-slate-900">Kondisi per topik</h2>
    <div class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-3">
        @foreach ($r['days'] as $d => $s)
            @php $lvl = SurveyReport::level($s['avg']); @endphp
            <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm">
                <div class="flex items-start justify-between gap-2">
                    <p class="font-semibold text-slate-900">{{ $s['short'] }}</p>
                    <span class="text-xs text-slate-400">{{ $s['count'] }} orang</span>
                </div>
                <x-score :value="$s['avg']" :label="true" class="mt-2" />
                <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-stone-100">
                    @if ($s['avg'] !== null)
                        <div class="h-full rounded-full {{ $lvl['bar'] }}" style="width: {{ ($s['avg'] - 1) / 4 * 100 }}%"></div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</section>

{{-- 3. Lampu merah (tabel ringkas; 5 teratas, sisanya dilipat) --}}
@if ($flagsByPerson->isNotEmpty())
@php
    $flagRow = function ($code, $flags) {
        return ['code' => $code, 'first' => $flags->first(), 'flags' => $flags];
    };
    $flagRows = $flagsByPerson->sortByDesc(fn ($f) => $f->count())->map(fn ($f, $c) => $flagRow($c, $f))->values();
@endphp
<section class="mt-6 break-inside-avoid">
    <h2 class="text-lg font-bold text-slate-900">Perlu ditindaklanjuti segera <span class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-sm text-red-800">{{ $flagRows->count() }} orang</span></h2>
    <div class="mt-3 overflow-hidden rounded-2xl border border-red-200 bg-white shadow-sm">
        @foreach ($flagRows as $i => $row)
            @if ($i === 5)
                <details class="group border-t border-stone-200" data-print-open>
                    <summary class="cursor-pointer list-none px-4 py-3 text-center text-sm font-medium text-teal-700 hover:bg-stone-50 print:hidden">
                        <span class="group-open:hidden">Tampilkan {{ $flagRows->count() - 5 }} orang lainnya</span>
                        <span class="hidden group-open:inline">Sembunyikan</span>
                    </summary>
            @endif
            <a href="{{ route('laporan.person', $row['code']) }}" class="flex flex-col gap-2 px-4 py-3 hover:bg-stone-50 sm:flex-row sm:items-center sm:gap-4 {{ $i > 0 ? 'border-t border-stone-100' : '' }}">
                <div class="w-48 shrink-0">
                    <p class="font-semibold text-slate-900">{{ $row['first']['name'] ?? 'Anonim' }}</p>
                    <p class="text-xs text-slate-500">{{ $row['first']['division'] }}</p>
                    @if ($c = SurveyReport::consentBadge($row['first']['consent'] ?? null))
                        <span class="mt-1 inline-block rounded px-1.5 py-0.5 text-[11px] font-medium {{ $c['class'] }}">{{ $c['label'] }}</span>
                    @endif
                </div>
                <div class="flex flex-1 flex-wrap gap-1.5">
                    @foreach ($row['flags'] as $f)
                        <span class="rounded-md bg-red-50 px-2 py-0.5 text-xs text-red-800">{{ $f['label'] }}: <strong>{{ $f['answer'] }}</strong></span>
                    @endforeach
                </div>
                <span class="hidden text-sm text-teal-700 sm:inline print:hidden">Lihat &rarr;</span>
            </a>
            @if ($i >= 5 && $loop->last)
                </details>
            @endif
        @endforeach
    </div>
</section>
@endif

{{-- 4. Per divisi --}}
<section class="mt-6 break-inside-avoid">
    <h2 class="text-lg font-bold text-slate-900">Kondisi per divisi</h2>
    <p class="mt-1 text-sm text-slate-500">Diurutkan dari skor terendah. Angka adalah skor 1–5, warna menunjukkan kategori.</p>
    <div class="mt-3 overflow-x-auto rounded-2xl border border-stone-200 bg-white shadow-sm">
        <table class="w-full min-w-[760px] text-left text-sm">
            <thead class="bg-stone-100 text-slate-600">
                <tr>
                    <th class="px-4 py-3 font-medium">Divisi</th>
                    <th class="px-3 py-3 text-right font-medium">Orang</th>
                    @foreach ($r['days'] as $s) <th class="px-2 py-3 text-center font-medium">{{ $s['short'] }}</th> @endforeach
                    <th class="px-3 py-3 text-center font-semibold text-slate-800">Keseluruhan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-200">
                @foreach (collect($r['divisions'])->sortBy(fn ($d) => $d['avg'] ?? 99) as $name => $div)
                    <tr>
                        <td class="px-4 py-2 font-medium">{{ $name }}</td>
                        <td class="px-3 py-2 text-right tabular-nums text-slate-500">{{ $div['count'] }}</td>
                        @foreach ($div['days'] as $v) <td class="px-2 py-2 text-center"><x-score :value="$v" /></td> @endforeach
                        <td class="px-3 py-2 text-center"><x-score :value="$div['avg']" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

{{-- 5. Detail (dilipat) --}}
<section class="mt-8 space-y-3 print:hidden">
    @if ($r['contacts'])
    <details class="group rounded-2xl border border-stone-200 bg-white shadow-sm">
        <summary class="flex cursor-pointer list-none items-center justify-between px-5 py-4 font-semibold text-slate-900">
            Bersedia dihubungi langsung ({{ count($r['contacts']) }} orang)
            <span class="text-sm font-normal text-teal-700 group-open:hidden">Tampilkan</span><span class="hidden text-sm font-normal text-teal-700 group-open:inline">Sembunyikan</span>
        </summary>
        <div class="divide-y divide-stone-100 border-t border-stone-200">
            @foreach ($r['contacts'] as $p)
                <a href="{{ route('laporan.person', $p['code']) }}" class="flex flex-wrap justify-between gap-x-4 px-5 py-2.5 text-sm hover:bg-stone-50">
                    <span><span class="font-semibold text-slate-900">{{ $p['name'] ?? 'Anonim' }}</span> <span class="text-slate-500">· {{ $p['division'] }}</span></span>
                    <span class="text-slate-600">{{ $p['contact'] ?: '' }}</span>
                </a>
            @endforeach
        </div>
    </details>
    @endif

    <details class="group rounded-2xl border border-stone-200 bg-white shadow-sm">
        <summary class="flex cursor-pointer list-none items-center justify-between px-5 py-4 font-semibold text-slate-900">
            Masukan dan saran dari karyawan
            <span class="text-sm font-normal text-teal-700 group-open:hidden">Tampilkan</span><span class="hidden text-sm font-normal text-teal-700 group-open:inline">Sembunyikan</span>
        </summary>
        <div class="space-y-4 border-t border-stone-200 px-5 py-4">
            @foreach ($r['open'] as $d => $o)
                <div>
                    <p class="text-sm font-medium text-slate-900">{{ $o['question'] }}</p>
                    @if (empty($o['items']))
                        <p class="mt-1 text-sm text-slate-400">Belum ada jawaban.</p>
                    @else
                        <ul class="mt-2 space-y-2">
                            @foreach ($o['items'] as $item)
                                <li class="rounded-lg bg-stone-50 px-3 py-2 text-sm">
                                    <p><span class="whitespace-pre-line">{{ $item['text'] }}</span> <a href="{{ route('laporan.person', $item['code']) }}" class="text-xs text-slate-500 hover:text-teal-700 hover:underline">· {{ $item['name'] ?? 'Anonim' }} · {{ $item['division'] }}</a></p>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>
    </details>

    <details class="group rounded-2xl border border-stone-200 bg-white shadow-sm">
        <summary class="flex cursor-pointer list-none items-center justify-between px-5 py-4 font-semibold text-slate-900">
            Rincian jawaban pilihan ganda
            <span class="text-sm font-normal text-teal-700 group-open:hidden">Tampilkan</span><span class="hidden text-sm font-normal text-teal-700 group-open:inline">Sembunyikan</span>
        </summary>
        <div class="grid gap-4 border-t border-stone-200 px-5 py-4 md:grid-cols-2">
            @foreach ($r['choices'] as $c)
                @php $total = max(1, array_sum($c['counts'])); @endphp
                <div>
                    <p class="text-sm font-medium">{{ $c['question']['text'] }}</p>
                    <div class="mt-2 space-y-1.5">
                        @foreach ($c['counts'] as $opt => $n)
                            @php $flag = in_array($opt, $c['question']['flag'] ?? [], true); @endphp
                            <div class="text-sm">
                                <div class="flex justify-between gap-2"><span class="{{ $flag ? 'text-red-700' : '' }}">{{ $opt }}</span><span class="tabular-nums text-slate-500">{{ $n }}</span></div>
                                <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-stone-100"><div class="h-full rounded-full {{ $flag ? 'bg-red-500' : 'bg-teal-600' }}" style="width: {{ $n / $total * 100 }}%"></div></div>
                            </div>
                        @endforeach
                    </div>
                    @if (! empty($c['others']))
                        <div class="mt-3 rounded-lg bg-stone-50 px-3 py-2 text-sm">
                            <p class="text-xs font-medium text-slate-500">Isian "Lainnya":</p>
                            <ul class="mt-1 space-y-1">
                                @foreach ($c['others'] as $o)
                                    <li>“{{ $o['text'] }}” <a href="{{ route('laporan.person', $o['code']) }}" class="text-xs text-slate-400 hover:text-teal-700 hover:underline">· {{ $o['name'] ?? 'Anonim' }} · {{ $o['division'] }}</a></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </details>
</section>
@endif
@endsection
