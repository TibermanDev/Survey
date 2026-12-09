@extends('layouts.app')
@section('title', 'Belum lengkap')
@section('home', route('laporan.summary'))
@section('nav') @include('laporan._nav') @endsection

@section('content')
@php
    use App\Services\SurveyReport;
    // Teks siap tempel ke WhatsApp: nama (atau kode disamarkan) lalu hari yang belum diisi.
    $list = collect($data['people'])
        ->map(fn ($p) => $p['label']."\n".SurveyReport::daysText($p['missing']).' belum diisi')
        ->implode("\n\n");
    $text = "Kepada Seluruh Superteam\n\n"
        ."Mengingatkan kembali, berikut rekan-rekan yang belum melengkapi Survei Kesehatan Mental:\n\n"
        .$list."\n\n"
        ."Kode yang tertulis adalah kode pribadi (2 karakter terakhir disamarkan). "
        ."Mohon dilengkapi melalui ".route('survei.index')." dengan memasukkan kode pribadi masing-masing.\n\n"
        ."Terima kasih.";
@endphp

<h1 class="text-2xl font-bold text-slate-900">Belum mengisi lengkap</h1>
<p class="mt-1 text-sm text-slate-500">
    Karyawan yang belum mengisi semua hari yang sudah dibuka
    ({{ $data['opened'] ? SurveyReport::daysText($data['opened']) : 'belum ada hari yang dibuka' }}).
    Nama ditampilkan jika diisi; jika tidak, kode disamarkan (2 huruf terakhir diganti XX).
</p>

@if (empty($data['people']))
    <div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-center text-emerald-900">Semua karyawan sudah mengisi lengkap hari-hari yang dibuka.</div>
@else
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        {{-- Teks untuk grup WhatsApp --}}
        <section>
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-semibold text-slate-900">Teks untuk grup ({{ count($data['people']) }} orang)</h2>
                <button type="button" data-copy="#teks-pengingat"
                        class="rounded-lg bg-teal-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-teal-800 print:hidden">Salin teks</button>
            </div>
            <textarea id="teks-pengingat" readonly rows="18"
                      class="mt-2 w-full rounded-2xl border border-stone-200 bg-white p-4 font-mono text-sm text-slate-800 shadow-sm">{{ $text }}</textarea>
        </section>

        {{-- Rincian untuk Direksi (dengan kode lengkap) --}}
        <section>
            <h2 class="font-semibold text-slate-900">Rincian <span class="text-sm font-normal text-slate-500">(hanya untuk Direksi)</span></h2>
            <div class="mt-2 divide-y divide-stone-100 rounded-2xl border border-stone-200 bg-white shadow-sm">
                @foreach ($data['people'] as $p)
                    <a href="{{ route('laporan.person', $p['code']) }}" class="flex items-start justify-between gap-3 px-4 py-2.5 text-sm hover:bg-stone-50">
                        <span>
                            <span class="font-semibold text-slate-900">{{ $p['name'] ?? 'Anonim' }}</span>
                            <span class="block text-xs text-slate-500"><span class="font-mono">{{ $p['code'] }}</span> · {{ $p['division'] }}</span>
                        </span>
                        <span class="shrink-0 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">{{ SurveyReport::daysText($p['missing']) }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    </div>
@endif
@endsection
