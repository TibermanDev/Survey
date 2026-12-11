<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** Folder buatan Direksi untuk mengelompokkan karyawan di laporan. */
class Folder extends Model
{
    protected $table = 'report_folders';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** @return Collection<int, Folder> */
    public static function ordered(): Collection
    {
        return static::orderByDesc('is_default')->orderBy('position')->orderBy('id')->get();
    }

    /** Folder bawaan; dibuat ulang jika entah bagaimana hilang. */
    public static function defaultFolder(): self
    {
        return static::where('is_default', true)->first()
            ?? static::create(['name' => 'Unprocessed', 'position' => 0, 'is_default' => true]);
    }

    /**
     * Folder setiap karyawan di laporan: kode => id folder.
     * Karyawan yang belum dimasukkan ke folder mana pun masuk folder bawaan.
     *
     * @param  array<string, mixed>  $people
     * @return array<string, int>
     */
    public static function mapFor(array $people): array
    {
        $default = static::defaultFolder()->id;
        $assigned = Participant::whereIn('code', array_keys($people))->pluck('folder_id', 'code');

        return array_map(fn ($code) => (int) ($assigned[$code] ?? $default), array_combine(array_keys($people), array_keys($people)));
    }
}
