@extends('layouts.app')
@section('title', 'Per pertanyaan')
@section('home', route('laporan.summary'))
@section('nav') @include('laporan._nav') @endsection

@section('content')
@php
    $days = config('survei.days');
    $link = fn (array $params) => route('laporan.questions', array_filter(array_merge(
        ['hari' => $dayNumber, 'divisi' => $division, 'kelompok' => $grouped ? 1 : null], $params
    ), fn ($v) => $v !== null && $v !== ''));
    $person = fn ($w) => ($w['name'] ?? 'Anonim').' · '.$w['division'];
@endphp

<h1 class="text-2xl font-bold text-slate-900">Jawaban per pertanyaan</h1>
<p class="mt-1 text-sm text-slate-500">Pilih topik, lalu lihat jawaban setiap soal. Klik jumlah orang (atau arahkan kursor ke angka saat dikelompokkan per divisi) untuk melihat siapa saja yang menjawab.</p>

{{-- Pilih topik (hari) --}}
<div class="mt-5 flex flex-wrap gap-2 print:hidden">
    @foreach ($days as $d => $day)
        <a href="{{ $link(['hari' => $d]) }}"
           class="rounded-xl border px-3 py-2 text-sm {{ $d === $dayNumber ? 'border-teal-700 bg-teal-700 font-semibold text-white' : 'border-stone-300 bg-white text-slate-700 hover:border-teal-500' }}">
            Hari {{ $d }} · {{ $day['short'] ?? $day['title'] }}
        </a>
    @endforeach
</div>

{{-- Filter divisi --}}
<form method="GET" class="mt-3 flex flex-wrap items-center gap-3 rounded-2xl border border-stone-200 bg-white px-4 py-3 text-sm print:hidden">
    <input type="hidden" name="hari" value="{{ $dayNumber }}">
    <label class="flex items-center gap-2">
        <span class="text-slate-600">Divisi:</span>
        <select name="divisi" onchange="this.form.submit()" class="rounded-lg border border-stone-300 bg-white px-3 py-1.5">
            <option value="">Semua divisi</option>
            @foreach (array_keys($r['divisions']) as $div)
                <option value="{{ $div }}" @selected($division === $div)>{{ $div }}</option>
            @endforeach
        </select>
    </label>
    @if ($division === null)
        <label class="flex cursor-pointer items-center gap-2">
            <input type="checkbox" name="kelompok" value="1" onchange="this.form.submit()" class="size-4 accent-teal-700" @checked($grouped)>
            <span class="text-slate-700">Kelompokkan per divisi</span>
        </label>
    @endif
</form>

<div class="mt-5 flex flex-wrap items-baseline justify-between gap-2">
    <h2 class="text-lg font-bold text-slate-900">Hari {{ $dayNumber }}: {{ $days[$dayNumber]['title'] }}</h2>
    <p class="text-sm text-slate-500">{{ $items[0]['answered'] ?? 0 }} orang menjawab{{ $division ? ' · '.$division : '' }}</p>
</div>

@if (($items[0]['answered'] ?? 0) === 0)
    <div class="mt-4 rounded-2xl border border-stone-200 bg-white p-8 text-center text-slate-500">Belum ada jawaban untuk hari ini.</div>
@else
<div class="mt-3 space-y-4">
    @foreach ($items as $item)
        @php $q = $item['question']; $total = max(1, $item['answered']); @endphp
        <section class="break-inside-avoid rounded-2xl border border-stone-200 bg-white p-5 shadow-sm">
            <p class="font-semibold text-slate-900">
                <span class="text-teal-700">Soal {{ $item['no'] }}.</span> {{ $q['text'] }}
                @if (! empty($q['reverse'])) <span class="text-xs font-normal text-amber-700">(pernyataan negatif: makin setuju makin buruk)</span> @endif
            </p>

            @if (in_array($q['type'], ['text', 'identity'], true))
                {{-- Jawaban terbuka --}}
                @php $texts = collect($item['texts']); @endphp
                @if ($texts->isEmpty())
                    <p class="mt-3 text-sm text-slate-400">Tidak ada yang mengisi.</p>
                @elseif ($grouped)
                    @foreach ($texts->groupBy('division')->sortKeys() as $div => $group)
                        <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $div }}</p>
                        <ul class="mt-1 space-y-1.5">
                            @foreach ($group as $t)
                                <li class="rounded-lg bg-stone-50 px-3 py-2 text-sm"><span class="whitespace-pre-line">{{ $t['text'] }}</span>
                                    <a href="{{ route('laporan.person', $t['code']) }}" class="text-xs text-slate-500 hover:text-teal-700 hover:underline">· {{ $q['type'] === 'identity' ? 'kode '.$t['code'] : ($t['name'] ?? 'Anonim') }}</a></li>
                            @endforeach
                        </ul>
                    @endforeach
                @else
                    <ul class="mt-3 space-y-1.5">
                        @foreach ($texts as $t)
                            <li class="rounded-lg bg-stone-50 px-3 py-2 text-sm"><span class="whitespace-pre-line">{{ $t['text'] }}</span>
                                {{-- Untuk soal identitas, isinya sudah nama & divisi; cukup tampilkan kodenya agar tidak dobel. --}}
                                <a href="{{ route('laporan.person', $t['code']) }}" class="text-xs text-slate-500 hover:text-teal-700 hover:underline">· {{ $q['type'] === 'identity' ? 'kode '.$t['code'] : $person($t) }}</a></li>
                        @endforeach
                    </ul>
                @endif

            @elseif ($grouped)
                {{-- Jumlah jawaban per divisi --}}
                <div class="mt-3 overflow-x-auto md:overflow-visible">
                    <table class="w-full min-w-[560px] text-left text-sm">
                        <thead class="text-xs text-slate-500">
                            <tr class="border-b border-stone-200">
                                <th class="py-2 pr-3 font-medium">Divisi</th>
                                @foreach ($item['options'] as $label)
                                    <th class="px-2 py-2 text-center font-medium">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            @foreach ($item['byDivision'] as $div => $whoByOption)
                                @php $max = max(array_map('count', $whoByOption) ?: [0]); @endphp
                                <tr class="align-top">
                                    <td class="py-2 pr-3 font-medium text-slate-800">{{ $div }}</td>
                                    @foreach (array_keys($item['options']) as $key)
                                        @php $list = $whoByOption[$key] ?? []; $n = count($list); $flag = in_array($key, $q['flag'] ?? [], true); @endphp
                                        <td class="px-2 py-2 text-center">
                                            @if ($n)
                                                {{-- Nama muncul saat angka diarahkan kursor (atau disentuh di HP). --}}
                                                <span class="group relative inline-block" tabindex="0">
                                                    <span class="inline-block min-w-7 cursor-default rounded-md px-1.5 py-0.5 tabular-nums underline decoration-dotted underline-offset-2 {{ $flag ? 'bg-red-100 font-semibold text-red-800' : ($n === $max ? 'bg-teal-100 font-semibold text-teal-900' : 'text-slate-700') }}">{{ $n }}</span>
                                                    <span class="absolute top-full z-20 hidden w-72 pt-1 group-hover:block group-focus-within:block print:hidden {{ $loop->remaining < 2 ? 'right-0' : 'left-1/2 -translate-x-1/2' }}">
                                                        <span class="block max-h-56 overflow-y-auto rounded-lg border border-stone-200 bg-white p-2 text-left text-xs shadow-lg">
                                                            @foreach ($list as $w)
                                                                <a href="{{ route('laporan.person', $w['code']) }}" class="block rounded px-1.5 py-0.5 {{ $flag ? 'text-red-700' : 'text-slate-700' }} hover:bg-stone-100 hover:text-teal-700">{{ $w['name'] ?? 'Anonim' }}@if ($w['note'] !== '')<span class="text-[11px] italic text-slate-500"> · “{{ $w['note'] }}”</span>@endif</a>
                                                            @endforeach
                                                        </span>
                                                    </span>
                                                </span>
                                            @else
                                                <span class="text-slate-300">–</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

            @else
                {{-- Jumlah per pilihan + nama yang menjawab --}}
                <div class="mt-3 space-y-1">
                    @foreach ($item['options'] as $key => $label)
                        @php $list = $item['rows'][$key] ?? []; $n = count($list); $flag = in_array($key, $q['flag'] ?? [], true); @endphp
                        <details class="group rounded-lg" @if (! $n) inert @endif>
                            <summary class="grid list-none items-center gap-x-3 gap-y-1 rounded-lg px-2 py-1.5 text-sm sm:grid-cols-[15rem_1fr_6rem] {{ $n ? 'cursor-pointer hover:bg-stone-50' : '' }}">
                                <span class="{{ $flag ? 'font-medium text-red-700' : 'text-slate-700' }}">{{ $label }}</span>
                                <span class="block h-2 overflow-hidden rounded-full bg-stone-100">
                                    <span class="block h-full rounded-full {{ $flag ? 'bg-red-500' : 'bg-teal-600' }}" style="width: {{ $n / $total * 100 }}%"></span>
                                </span>
                                <span class="tabular-nums sm:text-right {{ $n ? 'text-teal-700 group-open:font-semibold' : 'text-slate-300' }}">{{ $n }} orang</span>
                            </summary>
                            @if ($n)
                                <ul class="mb-2 ml-2 mt-1 grid gap-x-6 gap-y-0.5 border-l-2 border-teal-100 pl-3 text-xs text-slate-600 sm:grid-cols-2">
                                    @foreach ($list as $w)
                                        <li><a href="{{ route('laporan.person', $w['code']) }}" class="hover:text-teal-700 hover:underline">{{ $person($w) }}</a>@if ($w['note'] !== '') <span class="text-slate-400">: “{{ $w['note'] }}”</span>@endif</li>
                                    @endforeach
                                </ul>
                            @endif
                        </details>
                    @endforeach
                </div>
            @endif
        </section>
    @endforeach
</div>
@endif
@endsection
