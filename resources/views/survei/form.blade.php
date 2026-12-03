@extends('layouts.app')
@section('title', "Hari $dayNumber")

@section('content')
@php
    // Jawaban sebelumnya (saat ada isian yang belum lengkap) dikirim langsung dari controller, bukan dari sesi.
    $oldv = fn ($key, $default = null) => data_get($oldInput ?? [], $key, $default);
@endphp
<div class="mx-auto max-w-2xl">
    <div class="flex items-center justify-between gap-4 text-sm text-slate-500">
        <span>Hari {{ $dayNumber }} dari 6</span>
        @if ($code)
            <span>Kode: <span class="font-mono font-semibold text-slate-700">{{ $code }}</span></span>
        @endif
    </div>
    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-stone-200">
        <div class="h-full rounded-full bg-teal-600" style="width: {{ round(($dayNumber - 1) / 6 * 100) }}%"></div>
    </div>

    <h1 class="mt-6 text-2xl font-bold text-slate-900">{{ ($isRevision ?? false) ? 'Ubah jawaban ' : '' }}Hari {{ $dayNumber }}: {{ $day['title'] }}</h1>
    @isset($day['intro'])
        <p class="mt-2 text-slate-600">{{ $day['intro'] }}</p>
    @endisset

    @if ($isRevision ?? false)
        <div class="mt-4 rounded-xl border px-4 py-3 text-sm {{ ($copyMissing ?? false) ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-sky-200 bg-sky-50 text-sky-900' }}">
            @if ($copyMissing ?? false)
                Jawaban lama Anda untuk hari ini belum bisa ditampilkan. Silakan isi ulang; jawaban baru akan menggantikan jawaban sebelumnya.
            @else
                Ini jawaban Anda sebelumnya. Ubah bagian yang ingin diperbaiki, lalu klik <strong>Simpan perubahan</strong>.
            @endif
        </div>
    @endif

    @if ($errors->any())
        <div class="mt-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
            Masih ada pertanyaan yang belum dijawab. Silakan periksa bagian yang ditandai merah.
        </div>
    @endif

    <form method="POST" action="{{ route('survei.submit') }}" class="mt-6 space-y-4" onsubmit="this.querySelector('[data-submit]').disabled = true">
        <input type="hidden" name="day" value="{{ $dayNumber }}">
        <input type="hidden" name="code" value="{{ $code }}">
        @if ($isRevision ?? false) <input type="hidden" name="revisi" value="1"> @endif

        @if ($withIdentity ?? $isNew)
            <div class="rounded-2xl border border-stone-200 bg-white p-5 shadow-sm">
                <h2 class="font-semibold text-slate-900">Data diri</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="block">
                        <span class="text-sm font-medium text-slate-700">Nama <span class="font-normal text-slate-400">(opsional)</span></span>
                        <input name="name" value="{{ $oldv('name') }}" maxlength="100" placeholder="Boleh dikosongkan"
                               class="mt-1 w-full rounded-lg border border-stone-300 px-3 py-2 focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none">
                        <span class="mt-1 block text-xs text-slate-500">Mengisi nama memudahkan Direksi menindaklanjuti, tetapi tidak wajib.</span>
                    </label>
                    <label class="block">
                        <span class="text-sm font-medium text-slate-700">Divisi <span class="text-red-600">*</span></span>
                        <select name="division"
                                class="mt-1 w-full rounded-lg border px-3 py-2 focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none {{ $errors->has('division') ? 'border-red-400' : 'border-stone-300' }}">
                            <option value="">Pilih divisi</option>
                            @foreach (config('survei.divisions') as $div)
                                <option value="{{ $div }}" @selected($oldv('division') === $div)>{{ $div }}</option>
                            @endforeach
                        </select>
                        @error('division') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
                    </label>
                </div>
            </div>
        @endif

        @foreach ($day['questions'] as $i => $q)
            @php
                $name = "answers[{$q['id']}]";
                $key = "answers.{$q['id']}";
                $old = $oldv($key);
                $hasError = $errors->has($key);
            @endphp
            <fieldset class="rounded-2xl border bg-white p-5 shadow-sm {{ $hasError ? 'border-red-300 ring-1 ring-red-200' : 'border-stone-200' }}">
                <legend class="sr-only">Pertanyaan {{ $i + 1 }}</legend>
                <p class="flex gap-3 font-medium text-slate-900">
                    <span class="text-teal-700">{{ $i + 1 }}.</span>
                    <span>
                        {{ $q['text'] }}
                        @if (in_array($q['type'], ['text', 'identity'], true)) <span class="font-normal text-slate-400">(opsional)</span> @endif
                    </span>
                </p>

                <div class="mt-4">
                    @switch($q['type'])
                        @case('likert')
                            <div class="grid grid-cols-5 gap-1.5 sm:gap-2">
                                @foreach (config('survei.likert_labels') as $val => $label)
                                    <label class="cursor-pointer">
                                        <input type="radio" name="{{ $name }}" value="{{ $val }}" class="peer sr-only" @checked((string) $old === (string) $val)>
                                        <span class="flex h-full flex-col items-center gap-1 rounded-lg border border-stone-300 px-1 py-2 text-center transition peer-checked:border-teal-700 peer-checked:bg-teal-700 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-teal-600/40 hover:border-teal-500">
                                            <span class="text-lg font-bold">{{ $val }}</span>
                                            <span class="text-[11px] leading-tight sm:text-xs">{{ $label }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @break

                        @case('choice')
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach ($q['options'] as $opt)
                                    <label class="flex cursor-pointer items-center gap-3 rounded-lg border border-stone-300 px-3 py-2.5 hover:border-teal-500 has-[:checked]:border-teal-700 has-[:checked]:bg-teal-50">
                                        <input type="radio" name="{{ $name }}" value="{{ $opt }}" class="size-4 accent-teal-700" @checked($old === $opt)>
                                        <span>{{ $opt }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @break

                        @case('multi')
                            <div class="grid gap-2 sm:grid-cols-2" @isset($q['max']) data-max="{{ $q['max'] }}" @endisset>
                                @foreach ($q['options'] as $opt)
                                    <label class="flex cursor-pointer items-center gap-3 rounded-lg border border-stone-300 px-3 py-2.5 hover:border-teal-500 has-[:checked]:border-teal-700 has-[:checked]:bg-teal-50">
                                        <input type="checkbox" name="{{ $name }}[]" value="{{ $opt }}" class="size-4 accent-teal-700" @checked(in_array($opt, (array) $old, true))>
                                        <span>{{ $opt }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @break

                        @case('contact')
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach (['Ya', 'Tidak'] as $opt)
                                    <label class="flex cursor-pointer items-center gap-3 rounded-lg border border-stone-300 px-3 py-2.5 hover:border-teal-500 has-[:checked]:border-teal-700 has-[:checked]:bg-teal-50">
                                        <input type="radio" name="{{ $name }}" value="{{ $opt }}" class="size-4 accent-teal-700" @checked($old === $opt)>
                                        <span>{{ $opt }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <label class="mt-3 block">
                                <span class="text-sm text-slate-600">Jika memilih <strong>Ya</strong> dan tidak mengisi nama di Hari 1, tuliskan kontak pribadi (No. WA atau email). Opsional.</span>
                                <input name="answers[{{ $q['id'] }}_kontak]" value="{{ $oldv("answers.{$q['id']}_kontak") }}" maxlength="150"
                                       class="mt-1 w-full rounded-lg border border-stone-300 px-3 py-2 focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none">
                            </label>
                            @break

                        @case('text')
                            <textarea name="{{ $name }}" rows="3" maxlength="2000" placeholder="Tulis jawaban Anda di sini (boleh dikosongkan)"
                                      class="w-full rounded-lg border border-stone-300 px-3 py-2 focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none">{{ $old }}</textarea>
                            @break

                        @case('identity')
                            <div class="grid gap-4 sm:grid-cols-2">
                                <label class="block">
                                    <span class="text-sm font-medium text-slate-700">Nama</span>
                                    <input name="answers[{{ $q['id'] }}_nama]" value="{{ $oldv("answers.{$q['id']}_nama") }}" maxlength="100" placeholder="Boleh dikosongkan"
                                           class="mt-1 w-full rounded-lg border border-stone-300 px-3 py-2 focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none">
                                </label>
                                <label class="block">
                                    <span class="text-sm font-medium text-slate-700">Divisi</span>
                                    <select name="answers[{{ $q['id'] }}_divisi]"
                                            class="mt-1 w-full rounded-lg border border-stone-300 px-3 py-2 focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none">
                                        <option value="">Tidak ingin menyebutkan</option>
                                        @foreach (config('survei.divisions') as $div)
                                            @continue($div === 'Saya tidak bersedia memilih')
                                            <option value="{{ $div }}" @selected($oldv("answers.{$q['id']}_divisi") === $div)>{{ $div }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            </div>
                            <p class="mt-2 text-xs text-slate-500">Jika tidak bersedia, kosongkan saja keduanya.</p>
                            @error("answers.{$q['id']}_nama") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            @error("answers.{$q['id']}_divisi") <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                            @break
                    @endswitch
                </div>

                @if (\App\Http\Controllers\SurveiController::hasOther($q))
                    @php $otherKey = "{$key}_lainnya"; @endphp
                    <div data-other class="mt-3 {{ in_array('Lainnya', (array) $old, true) ? '' : 'hidden' }}">
                        <input name="answers[{{ $q['id'] }}_lainnya]" value="{{ $oldv($otherKey) }}" maxlength="200" placeholder="Tuliskan jawaban lainnya"
                               class="w-full rounded-lg border px-3 py-2 focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none {{ $errors->has($otherKey) ? 'border-red-400' : 'border-stone-300' }}">
                        @error($otherKey) <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                @endif

                @error($key) <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
            </fieldset>
        @endforeach

        <div class="flex flex-col-reverse items-stretch gap-3 pt-2 sm:flex-row sm:items-center sm:justify-between">
            <a href="{{ route('survei.index') }}" class="text-center text-sm text-slate-500 hover:text-slate-700">Batal</a>
            <button data-submit class="rounded-lg bg-teal-700 px-6 py-3 font-semibold text-white hover:bg-teal-800 disabled:opacity-60">{{ ($isRevision ?? false) ? 'Simpan perubahan Hari '.$dayNumber : 'Kirim jawaban Hari '.$dayNumber }}</button>
        </div>
    </form>
</div>
@endsection
