@extends('layouts.app')
@section('title', 'Jawaban saya')

@section('content')
@php
    $likert = config('survei.likert_labels');
    // Menampilkan satu jawaban dalam bentuk teks yang mudah dibaca.
    $show = function (array $q, array $answers) use ($likert) {
        $v = $answers[$q['id']] ?? null;

        return match ($q['type']) {
            'likert' => $v ? $v.' · '.($likert[$v] ?? '') : '—',
            'multi' => implode(', ', (array) $v).(($answers[$q['id'].'_lainnya'] ?? '') !== '' ? ' ("'.$answers[$q['id'].'_lainnya'].'")' : ''),
            'choice' => (string) $v.(($answers[$q['id'].'_lainnya'] ?? '') !== '' ? ' ("'.$answers[$q['id'].'_lainnya'].'")' : ''),
            'contact' => (string) $v.(($answers[$q['id'].'_kontak'] ?? '') !== '' ? ' · '.$answers[$q['id'].'_kontak'] : ''),
            'identity' => implode(' · ', array_filter([$answers[$q['id'].'_nama'] ?? '', $answers[$q['id'].'_divisi'] ?? ''])) ?: '(tidak diisi)',
            default => trim((string) $v) !== '' ? (string) $v : '(dikosongkan)',
        };
    };
@endphp

<div class="mx-auto max-w-2xl">
    <h1 class="text-2xl font-bold text-slate-900">Jawaban saya</h1>
    <p class="mt-1 text-slate-600">Kode: <span class="font-mono font-semibold text-slate-800">{{ $code }}</span></p>

    @if ($notice)
        <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ $notice }}</div>
    @endif

    <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Siapa pun yang mengetahui kode ini bisa melihat jawaban Anda. <strong>Jangan bagikan kode Anda</strong> kepada siapa pun.
    </div>

    <p class="mt-5 text-sm text-slate-500">Klik nama hari untuk melihat jawaban. Jawaban hanya bisa diubah selama hari tersebut masih dibuka panitia.</p>

    <div class="mt-3 space-y-3">
        @foreach ($days as $d => $info)
            <details class="group rounded-2xl border border-stone-200 bg-white shadow-sm" @if ($loop->first && $info['filled'] && ! $notice) open @endif>
                <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-2 px-5 py-4">
                    <span class="font-semibold text-slate-900">Hari {{ $d }}: {{ $info['day']['title'] }}</span>
                    <span class="flex items-center gap-2 text-xs">
                        @if (! $info['filled'])
                            <span class="rounded-full bg-stone-100 px-2.5 py-0.5 font-medium text-stone-500">Belum diisi</span>
                        @elseif ($info['revised_at'])
                            <span class="rounded-full bg-sky-100 px-2.5 py-0.5 font-medium text-sky-800">Diubah {{ $info['revised_at']->translatedFormat('d M, H:i') }}</span>
                        @else
                            <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 font-medium text-emerald-800">Sudah diisi</span>
                        @endif
                        <span class="text-teal-700 group-open:hidden">Lihat</span><span class="hidden text-teal-700 group-open:inline">Tutup</span>
                    </span>
                </summary>

                <div class="border-t border-stone-100 px-5 py-4">
                    @if (! $info['filled'])
                        <p class="text-sm text-slate-500">Hari ini belum Anda isi.</p>
                        @if ($nextDay === $d)
                            <form method="POST" action="{{ route('survei.start') }}" class="mt-3">
                                <input type="hidden" name="mode" value="lanjut">
                                <input type="hidden" name="code" value="{{ $code }}">
                                <button class="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800">Isi Hari {{ $d }} sekarang</button>
                            </form>
                        @endif
                    @else
                        @if ($info['copy'])
                            @php $answers = $info['copy']['answers'] ?? []; @endphp
                            <dl class="divide-y divide-stone-100 text-sm">
                                @if ($d === 1)
                                    <div class="grid gap-1 py-2 sm:grid-cols-[1fr_14rem]">
                                        <dt class="text-slate-600">Nama · Divisi</dt>
                                        <dd class="font-medium text-slate-900">{{ ($info['copy']['name'] ?? null) ?: 'Tidak diisi' }} · {{ $info['copy']['division'] ?? '—' }}</dd>
                                    </div>
                                @endif
                                @foreach ($info['day']['questions'] as $i => $q)
                                    <div class="grid gap-1 py-2 sm:grid-cols-[1fr_14rem]">
                                        <dt class="text-slate-600"><span class="text-slate-400">{{ $i + 1 }}.</span> {{ $q['text'] }}</dt>
                                        <dd class="whitespace-pre-line font-medium text-slate-900">{{ $show($q, $answers) }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @else
                            <p class="text-sm text-slate-500">Jawaban hari ini sudah tersimpan, tetapi belum bisa ditampilkan di sini. Anda tetap bisa mengisi ulang jika ingin mengubahnya.</p>
                        @endif

                        <div class="mt-4">
                            @if ($info['open'])
                                <form method="POST" action="{{ route('survei.revise') }}">
                                    <input type="hidden" name="code" value="{{ $code }}">
                                    <input type="hidden" name="day" value="{{ $d }}">
                                    <button class="rounded-lg border border-teal-700 px-4 py-2 text-sm font-semibold text-teal-800 hover:bg-teal-50">Ubah jawaban Hari {{ $d }}</button>
                                </form>
                            @else
                                <p class="text-xs text-slate-400">Hari ini sudah ditutup panitia, jawaban tidak bisa diubah lagi.</p>
                            @endif
                        </div>
                    @endif
                </div>
            </details>
        @endforeach
    </div>

    <a href="{{ route('survei.index') }}" class="mt-6 inline-block text-sm text-slate-500 hover:text-slate-700">&larr; Kembali ke halaman awal</a>
</div>
@endsection
