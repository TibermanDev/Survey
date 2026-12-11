{{-- Pindahkan karyawan yang dicentang ke folder lain. Dipakai di dalam form bercentang (data-export-form). --}}
<div class="flex flex-wrap items-center gap-2">
    <select name="folder_id" aria-label="Folder tujuan" class="rounded-lg border border-stone-300 bg-white px-3 py-2 text-sm">
        @foreach ($folders as $f)
            @continue(isset($except) && $f->id === $except)
            <option value="{{ $f->id }}">{{ $f->name }}</option>
        @endforeach
    </select>
    <button type="submit" formaction="{{ route('laporan.folders.move') }}" data-export-button disabled
            class="rounded-lg bg-slate-800 px-4 py-2 font-semibold text-white hover:bg-slate-900 disabled:cursor-not-allowed disabled:opacity-40">Pindahkan (<span data-export-count>0</span>)</button>
</div>
