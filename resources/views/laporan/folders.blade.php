@extends('layouts.app')
@section('title', 'Folder')
@section('width', 'max-w-7xl')
@section('home', route('laporan.summary'))
@section('nav') @include('laporan._nav') @endsection

@section('content')
@php
    $defaultName = $folders->firstWhere('is_default', true)->name;
    $folderIcon = '<path d="M2 5.5A1.5 1.5 0 0 1 3.5 4h4.09a1.5 1.5 0 0 1 1.06.44L10.2 6h6.3A1.5 1.5 0 0 1 18 7.5v7a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 2 14.5v-9Z"/>';
@endphp

<div>
    <h1 class="text-2xl font-bold text-slate-900">Folder karyawan</h1>
    <p class="mt-1 text-sm text-slate-500">Kelompokkan karyawan sesuai tindak lanjut, misalnya yang akan diinterview. Karyawan baru otomatis masuk folder <strong>{{ $defaultName }}</strong>.</p>
</div>

<div class="mt-6 grid items-start gap-6 lg:grid-cols-[16rem_minmax(0,1fr)]">

    {{-- Isi folder terpilih --}}
    <div class="min-w-0">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 class="flex items-center gap-2 text-lg font-semibold text-slate-900">
                <svg class="size-5 text-teal-700" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">{!! $folderIcon !!}</svg>
                {{ $current->name }} <span class="font-normal text-slate-500">· {{ count($people) }} karyawan</span>
            </h2>
            <div class="flex items-center gap-3 text-sm print:hidden">
                <details class="relative" @if ($errors->has('rename_name')) open @endif>
                    <summary class="cursor-pointer list-none font-medium text-slate-600 hover:text-teal-700">Ganti nama</summary>
                    <form method="POST" action="{{ route('laporan.folders.rename', $current) }}"
                          class="absolute right-0 z-10 mt-2 w-80 max-w-[calc(100vw-2rem)] rounded-xl border border-stone-200 bg-white p-3 shadow-lg">
                        @csrf
                        <div class="flex gap-2">
                            <input name="rename_name" maxlength="60" required value="{{ old('rename_name', $current->name) }}" aria-label="Nama folder"
                                   class="min-w-0 flex-1 rounded-lg border border-stone-300 px-3 py-2 text-sm">
                            <button class="rounded-lg bg-teal-700 px-3 py-2 text-sm font-semibold text-white hover:bg-teal-800">Simpan</button>
                        </div>
                        @error('rename_name') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
                    </form>
                </details>
                @if ($current->is_default)
                    <span class="text-xs text-slate-400">Folder utama · tidak bisa dihapus</span>
                @else
                    <form method="POST" action="{{ route('laporan.folders.delete', $current) }}"
                          data-confirm="Hapus folder “{{ $current->name }}”? Karyawan di dalamnya dikembalikan ke folder “{{ $defaultName }}”.">
                        @csrf
                        <button class="font-medium text-red-700 hover:underline">Hapus folder</button>
                    </form>
                @endif
            </div>
        </div>

        <form method="POST" action="{{ route('laporan.export') }}" data-export-form>
        @csrf
        @if (count($people))
            <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-teal-200 bg-teal-50 px-4 py-3 text-sm print:hidden">
                <span class="text-teal-900">Centang karyawan, lalu <strong>seret ke folder</strong> di kiri, atau pakai tombol Pindahkan.</span>
                <div class="flex flex-wrap items-center gap-2">
                    @include('laporan._move', ['except' => $current->id])
                    <button type="submit" data-export-button disabled
                            class="rounded-lg bg-teal-700 px-4 py-2 font-semibold text-white hover:bg-teal-800 disabled:cursor-not-allowed disabled:opacity-40">Ekspor PDF (<span data-export-count>0</span>)</button>
                </div>
            </div>
        @endif

        <div class="mt-3 overflow-x-auto rounded-2xl border border-stone-200 bg-white shadow-sm">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="bg-stone-100 text-slate-600">
                    <tr>
                        <th class="w-10 py-3 pl-4 print:hidden"><input type="checkbox" data-export-all class="size-4 accent-teal-700" aria-label="Pilih semua karyawan"></th>
                        <th class="px-4 py-3 font-medium">Karyawan</th>
                        <th class="px-4 py-3 font-medium">Divisi</th>
                        <th class="px-4 py-3 font-medium">Bersedia dihubungi</th>
                        <th class="px-3 py-3 text-center font-medium">Hari diisi</th>
                        <th class="px-3 py-3 text-center font-semibold text-slate-800">Keseluruhan</th>
                        <th class="px-3 py-3 text-center font-medium">Lampu merah</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-200">
                    @forelse ($people as $p)
                        <tr draggable="true" data-drag-row="{{ $p['code'] }}" data-drag-name="{{ $p['name'] ?? 'Anonim' }}"
                            class="cursor-grab transition-colors hover:bg-stone-50 active:cursor-grabbing has-[:checked]:bg-teal-50/60">
                            <td class="py-3 pl-4 print:hidden"><input type="checkbox" name="codes[]" value="{{ $p['code'] }}" data-export-item class="size-4 accent-teal-700" aria-label="Pilih {{ $p['name'] ?? 'Anonim' }}"></td>
                            <td class="px-4 py-3">
                                <a href="{{ route('laporan.person', $p['code']) }}" draggable="false" class="font-semibold text-teal-700 hover:underline">{{ $p['name'] ?? 'Anonim' }}</a>
                                <div class="font-mono text-xs text-slate-400">{{ $p['code'] }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $p['division'] }}</td>
                            <td class="px-4 py-3">
                                @php $contact = \App\Services\SurveyReport::contactAnswer($p); @endphp
                                @if ($contact === 'Ya')
                                    <span class="rounded-md bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Ya</span>
                                    @if (($p['contact'] ?? '') !== '')
                                        <div class="mt-1 text-xs text-slate-600">{{ $p['contact'] }}</div>
                                    @endif
                                @elseif ($contact === 'Tidak')
                                    <span class="rounded-md bg-stone-100 px-2 py-0.5 text-xs font-medium text-slate-600">Tidak</span>
                                @else
                                    <span class="text-xs text-slate-400">Belum menjawab</span>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-center text-slate-600">{{ count($p['days']) }} / 6</td>
                            <td class="px-3 py-3 text-center"><x-score :value="$p['avg']" /></td>
                            <td class="px-3 py-3 text-center">
                                @if (count($p['flags']))
                                    <span class="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-bold text-red-800">{{ count($p['flags']) }}</span>
                                @else
                                    <span class="text-slate-300">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">Folder ini masih kosong. Pindahkan karyawan ke sini dari folder lain atau dari halaman <a href="{{ route('laporan.people') }}" class="text-teal-700 hover:underline">Per karyawan</a>.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        </form>
    </div>

    {{-- Daftar folder (seperti file manager); karyawan bisa diseret ke sini --}}
    <aside class="order-first rounded-2xl border border-stone-200 bg-white p-3 shadow-sm print:hidden lg:sticky lg:top-4">
        <p class="px-2 pb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Folder</p>
        <ul class="space-y-1">
            @foreach ($folders as $f)
                @php $active = $f->id === $current->id; @endphp
                <li>
                    <a href="{{ route('laporan.folders', ['f' => $f->id]) }}"
                       @unless ($active) data-drop-folder="{{ $f->id }}" data-drop-name="{{ $f->name }}" @endunless
                       class="flex items-center gap-2.5 rounded-xl border-2 px-3 py-2.5 text-sm transition {{ $active ? 'border-teal-600 bg-teal-50 font-semibold text-teal-900' : 'border-transparent text-slate-700 hover:bg-stone-100' }}">
                        <svg class="size-5 shrink-0 {{ $active ? 'text-teal-700' : 'text-amber-400' }}" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">{!! $folderIcon !!}</svg>
                        <span class="min-w-0 flex-1 truncate">{{ $f->name }}</span>
                        <span class="rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-stone-200">{{ $counts[$f->id] ?? 0 }}</span>
                    </a>
                </li>
            @endforeach
        </ul>

        <details class="mt-2 border-t border-stone-200 pt-2" @if ($errors->has('name')) open @endif>
            <summary class="flex cursor-pointer list-none items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold text-teal-700 hover:bg-teal-50">
                <span class="text-base leading-none">+</span> Folder baru
            </summary>
            <form method="POST" action="{{ route('laporan.folders.create') }}" class="px-1 pt-2">
                @csrf
                <input name="name" maxlength="60" required placeholder="Nama folder" value="{{ old('name') }}" aria-label="Nama folder baru"
                       class="w-full rounded-lg border border-stone-300 px-3 py-2 text-sm">
                <button class="mt-2 w-full rounded-lg bg-teal-700 px-3 py-2 text-sm font-semibold text-white hover:bg-teal-800">Buat folder</button>
                @error('name') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
            </form>
        </details>

        <p class="mt-3 hidden border-t border-stone-200 px-2 pt-3 text-xs text-slate-500 lg:block">Tip: seret baris karyawan ke folder di atas untuk memindahkannya. Centang beberapa dulu untuk memindahkan sekaligus.</p>
    </aside>
</div>

{{-- Form tersembunyi untuk seret & lepas --}}
<form method="POST" action="{{ route('laporan.folders.move') }}" data-drop-form class="hidden">
    @csrf
    <input type="hidden" name="folder_id">
</form>
@endsection
