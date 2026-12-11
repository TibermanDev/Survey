<?php

namespace App\Services;

use App\Models\Response;

/**
 * Menyusun laporan dari jawaban yang sudah didekripsi.
 * Hanya dipanggil saat Pak Andy sudah memasukkan kuncinya.
 */
class SurveyReport
{
    public function __construct(private ReportVault $vault) {}

    public static function day(int $day): array
    {
        return config("survei.days.$day");
    }

    /** Kategori skor untuk tampilan: Perlu perhatian (<3), Cukup (3–3,9), Baik (≥4). */
    public static function level(?float $value): array
    {
        if ($value === null) {
            return ['key' => 'none', 'label' => 'Belum ada data', 'pill' => 'bg-stone-100 text-stone-500', 'dot' => 'bg-stone-400', 'bar' => 'bg-stone-300'];
        }

        $v = round($value, 1);

        return match (true) {
            $v < 3 => ['key' => 'bad', 'label' => 'Perlu perhatian', 'pill' => 'bg-red-100 text-red-800', 'dot' => 'bg-red-500', 'bar' => 'bg-red-500'],
            $v < 4 => ['key' => 'mid', 'label' => 'Cukup', 'pill' => 'bg-amber-100 text-amber-800', 'dot' => 'bg-amber-400', 'bar' => 'bg-amber-400'],
            default => ['key' => 'good', 'label' => 'Baik', 'pill' => 'bg-emerald-100 text-emerald-800', 'dot' => 'bg-emerald-500', 'bar' => 'bg-emerald-500'],
        };
    }

    /** Samakan jawaban lama dengan teks pilihan terbaru (lihat 'aliases' di config/survei.php). */
    public static function applyAliases(int $day, array $answers): array
    {
        foreach (self::day($day)['questions'] as $q) {
            if (empty($q['aliases']) || ! isset($answers[$q['id']])) {
                continue;
            }
            $map = fn ($v) => is_string($v) ? ($q['aliases'][$v] ?? $v) : $v;
            $answers[$q['id']] = is_array($answers[$q['id']]) ? array_map($map, $answers[$q['id']]) : $map($answers[$q['id']]);
        }

        return $answers;
    }

    /** Jawaban satu soal dalam bentuk teks biasa (dipakai di PDF). */
    public static function formatAnswer(array $q, array $answers): string
    {
        $v = $answers[$q['id']] ?? null;
        $extra = fn (string $suffix) => trim((string) ($answers[$q['id'].$suffix] ?? ''));

        // Soal yang tidak punya jawaban (mis. soal baru yang belum ada saat karyawan mengisi).
        if (($v === null || $v === '' || $v === []) && in_array($q['type'], ['likert', 'choice', 'multi', 'contact'], true)) {
            return '—';
        }

        return match ($q['type']) {
            'likert' => $v ? $v.' · '.(config('survei.likert_labels')[$v] ?? '') : '—',
            'multi' => implode(', ', (array) $v).($extra('_lainnya') !== '' ? ' ("'.$extra('_lainnya').'")' : ''),
            'choice' => (string) $v.($extra('_lainnya') !== '' ? ' ("'.$extra('_lainnya').'")' : ''),
            'contact' => (string) $v.($v === 'Ya' && $extra('_kontak') !== '' ? ' · '.$extra('_kontak') : ''),
            'identity' => implode(' · ', array_filter([$extra('_nama'), $extra('_divisi')])) ?: '(tidak bersedia)',
            default => trim((string) $v) !== '' ? trim((string) $v) : '(dikosongkan)',
        };
    }

    /** Label singkat untuk jawaban "bersedia nama disebutkan" (Hari 6). */
    public static function consentBadge(?string $value): ?array
    {
        if ($value === null) {
            return null;
        }

        return match (true) {
            str_starts_with($value, 'Ya') => ['label' => 'Nama boleh disebutkan', 'class' => 'bg-emerald-100 text-emerald-800'],
            str_starts_with($value, 'Boleh') => ['label' => 'Nama hanya untuk Direksi', 'class' => 'bg-amber-100 text-amber-800'],
            default => ['label' => 'Ingin tetap anonim', 'class' => 'bg-slate-200 text-slate-700'],
        };
    }

    public static function fmt(?float $value): string
    {
        return $value === null ? '—' : number_format(round($value, 1), 1, ',', '');
    }

    /** Skor 1-5 untuk satu jawaban, atau null jika tidak dihitung. */
    public static function scoreOf(array $q, mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($q['type'] === 'likert') {
            $score = (int) $value;
        } elseif ($q['type'] === 'choice' && ! empty($q['scored'])) {
            $idx = array_search($value, $q['options'], true);
            if ($idx === false) {
                return null;
            }
            $score = $idx + 1;
        } else {
            return null;
        }

        return ! empty($q['reverse']) ? 6 - $score : $score;
    }

    public static function dayScore(int $day, array $answers): ?float
    {
        $scores = [];
        foreach (self::day($day)['questions'] as $q) {
            $s = self::scoreOf($q, $answers[$q['id']] ?? null);
            if ($s !== null) {
                $scores[] = $s;
            }
        }

        return $scores ? round(array_sum($scores) / count($scores), 2) : null;
    }

    public static function isFlagged(array $q, mixed $value): bool
    {
        return ! empty($q['flag']) && in_array($value, $q['flag'], true);
    }

    /** Jawaban "Bersedia dihubungi Direksi?": 'Ya', 'Tidak', atau null jika belum dijawab. */
    public static function contactAnswer(array $p): ?string
    {
        foreach (config('survei.days') as $d => $day) {
            foreach ($day['questions'] as $q) {
                if ($q['type'] === 'contact') {
                    $v = $p['days'][$d]['answers'][$q['id']] ?? null;

                    return is_string($v) && $v !== '' ? $v : null;
                }
            }
        }

        return null;
    }

    public function build(string $secret): array
    {
        $people = [];

        $responses = Response::with('participant')->orderBy('created_at')->get();
        foreach ($responses as $r) {
            $data = $this->vault->decrypt($r->payload, $secret);
            if ($data === null) {
                continue;
            }

            $code = $r->participant->code;
            $people[$code] ??= [
                'code' => $code,
                'name' => null,
                'division' => null,
                'days' => [],
                'flags' => [],
                'contact' => null,
                'consent' => null,
                'late_name' => '',
                'late_division' => '',
                'identity_from' => null,
            ];

            if ($r->day === 1) {
                $people[$code]['name'] = $data['name'] ?? null;
                $people[$code]['division'] = $data['division'] ?? null;
            }

            $answers = self::applyAliases($r->day, $data['answers'] ?? []);
            $people[$code]['days'][$r->day] = [
                'answers' => $answers,
                'score' => self::dayScore($r->day, $answers),
                'submitted_at' => $r->created_at,
                'revised_at' => $r->revised_at,
            ];

            foreach (self::day($r->day)['questions'] as $i => $q) {
                $value = $answers[$q['id']] ?? null;
                if (self::isFlagged($q, $value)) {
                    $people[$code]['flags'][] = ['day' => $r->day, 'no' => $i + 1, 'text' => $q['text'], 'label' => $q['flag_label'] ?? $q['text'], 'answer' => $value];
                }
                if (! empty($q['consent']) && $value !== null) {
                    $people[$code]['consent'] = $value;
                }
                if ($q['type'] === 'identity') {
                    $people[$code]['late_name'] = trim((string) ($answers[$q['id'].'_nama'] ?? ''));
                    $people[$code]['late_division'] = (string) ($answers[$q['id'].'_divisi'] ?? '');
                }
                if ($q['type'] === 'contact' && $value === 'Ya') {
                    $people[$code]['contact'] = $answers[$q['id'].'_kontak'] ?? '';
                }
            }
        }

        foreach ($people as &$p) {
            ksort($p['days']);
            $scores = array_filter(array_column($p['days'], 'score'), fn ($s) => $s !== null);
            $p['avg'] = $scores ? round(array_sum($scores) / count($scores), 2) : null;
            // Nama/divisi yang baru diberikan di Hari 5 dipakai jika di Hari 1 dikosongkan.
            if ($p['name'] === null && $p['late_name'] !== '') {
                $p['name'] = $p['late_name'];
                $p['identity_from'] = 'Hari 5';
            }
            if (in_array($p['division'], [null, 'Saya tidak bersedia memilih'], true) && $p['late_division'] !== '') {
                $p['division'] = $p['late_division'];
                $p['identity_from'] = 'Hari 5';
            }
            $p['division'] ??= 'Tidak diketahui';
            // Di laporan, pilihan "Saya tidak bersedia memilih" ditampilkan lebih jelas.
            if ($p['division'] === 'Saya tidak bersedia memilih') {
                $p['division'] = 'Divisi tidak disebutkan';
            }
        }
        unset($p);

        uasort($people, fn ($a, $b) => strcmp($a['division'].$a['code'], $b['division'].$b['code']));

        $report = [
            'people' => $people,
            'days' => $this->dayStats($people),
            'divisions' => $this->divisionStats($people),
            'flags' => $this->flagList($people),
            'open' => $this->openAnswers($people),
            'choices' => $this->choiceCounts($people),
            'contacts' => array_values(array_filter($people, fn ($p) => $p['contact'] !== null)),
        ];
        $report['conclusion'] = $this->conclusion($report);

        return $report;
    }

    /** Kesimpulan dalam kalimat biasa untuk bagian paling atas laporan. */
    private function conclusion(array $r): array
    {
        $items = [];
        $people = $r['people'];
        $finished = count(array_filter($people, fn ($p) => count($p['days']) === 6));
        $items[] = ['tone' => 'info', 'text' => count($people)." karyawan sudah mengisi survei, $finished di antaranya sudah menyelesaikan ke-6 hari."];
        $perDay = implode(' · ', array_map(fn ($d, $s) => "Hari $d: {$s['count']} orang", array_keys($r['days']), $r['days']));
        $items[] = ['tone' => 'info', 'text' => "Jumlah pengisi per hari: $perDay."];

        $topics = array_filter($r['days'], fn ($d) => $d['avg'] !== null);
        uasort($topics, fn ($a, $b) => $a['avg'] <=> $b['avg']);
        $bad = array_filter($topics, fn ($d) => self::level($d['avg'])['key'] === 'bad');

        if ($bad) {
            $list = implode(', ', array_map(fn ($d) => "{$d['short']} (".self::fmt($d['avg']).')', $bad));
            $items[] = ['tone' => 'bad', 'text' => "Topik yang perlu perhatian: $list."];
        } elseif ($topics) {
            $items[] = ['tone' => 'good', 'text' => 'Tidak ada topik yang masuk kategori "perlu perhatian".'];
        }

        if (count($topics) > 1) {
            $best = end($topics);
            $items[] = ['tone' => self::level($best['avg'])['key'] === 'good' ? 'good' : 'info', 'text' => "Topik dengan skor terbaik: {$best['short']} (".self::fmt($best['avg']).').'];
        }

        $flagged = count(array_unique(array_column($r['flags'], 'code')));
        $items[] = $flagged
            ? ['tone' => 'bad', 'text' => "$flagged karyawan memberi jawaban lampu merah (misalnya perlakuan tidak pantas atau kondisi mental buruk). Daftarnya ada di bagian “Perlu ditindaklanjuti segera”."]
            : ['tone' => 'good', 'text' => 'Tidak ada jawaban lampu merah.'];

        $divs = array_filter($r['divisions'], fn ($d) => $d['avg'] !== null);
        if (count($divs) > 1) {
            uasort($divs, fn ($a, $b) => $a['avg'] <=> $b['avg']);
            $name = array_key_first($divs);
            $items[] = ['tone' => self::level($divs[$name]['avg'])['key'] === 'bad' ? 'bad' : 'info', 'text' => "Divisi dengan skor terendah: $name (".self::fmt($divs[$name]['avg']).').'];
        }

        if ($r['contacts']) {
            $items[] = ['tone' => 'info', 'text' => count($r['contacts']).' karyawan bersedia dihubungi langsung oleh Direksi.'];
        }

        return $items;
    }

    /**
     * Rincian jawaban per soal untuk satu hari (topik): siapa menjawab apa,
     * jumlah per pilihan, dan jumlah per divisi. $division = null berarti semua divisi.
     */
    public function questionBreakdown(array $people, int $dayNumber, ?string $division = null): array
    {
        $day = self::day($dayNumber);
        if ($division !== null) {
            $people = array_filter($people, fn ($p) => $p['division'] === $division);
        }
        $people = array_filter($people, fn ($p) => isset($p['days'][$dayNumber]));

        $result = [];
        foreach ($day['questions'] as $i => $q) {
            $options = match ($q['type']) {
                'likert' => collect(config('survei.likert_labels'))->mapWithKeys(fn ($l, $v) => [(string) $v => "$v · $l"])->all(),
                'choice', 'multi' => array_combine($q['options'], $q['options']),
                'contact' => ['Ya' => 'Ya', 'Tidak' => 'Tidak'],
                default => [],
            };

            $rows = array_fill_keys(array_keys($options), []);
            $byDivision = [];
            $texts = [];

            foreach ($people as $p) {
                $answers = $p['days'][$dayNumber]['answers'];
                $value = $answers[$q['id']] ?? null;
                $who = ['code' => $p['code'], 'name' => $p['name'], 'division' => $p['division']];

                if ($q['type'] === 'identity') {
                    $given = array_filter([
                        trim((string) ($answers[$q['id'].'_nama'] ?? '')),
                        (string) ($answers[$q['id'].'_divisi'] ?? ''),
                    ]);
                    if ($given) {
                        $texts[] = $who + ['text' => implode(' · ', $given)];
                    }

                    continue;
                }

                if ($q['type'] === 'text') {
                    if (trim((string) $value) !== '') {
                        $texts[] = $who + ['text' => trim((string) $value)];
                    }

                    continue;
                }

                $extra = trim((string) ($answers[$q['id'].'_lainnya'] ?? $answers[$q['id'].'_kontak'] ?? ''));
                foreach ((array) $value as $one) {
                    $key = (string) $one;
                    if (! array_key_exists($key, $rows)) {
                        continue;
                    }
                    $entry = $who + ['note' => ($key === 'Lainnya' || $key === 'Ya') ? $extra : ''];
                    $rows[$key][] = $entry;
                    // Simpan siapa saja (bukan hanya jumlah) agar nama & isian "Lainnya" bisa ditampilkan per divisi.
                    $byDivision[$p['division']][$key][] = $entry;
                }
            }
            ksort($byDivision);

            $result[] = [
                'no' => $i + 1,
                'question' => $q,
                'options' => $options,
                'rows' => $rows,
                'byDivision' => $byDivision,
                'texts' => $texts,
                'answered' => count($people),
            ];
        }

        return $result;
    }

    /**
     * Karyawan yang belum mengisi semua hari yang sudah pernah dibuka panitia.
     * Untuk dibagikan di grup: nama jika diisi, selain itu kode yang disamarkan.
     */
    public function incomplete(array $people): array
    {
        $opened = \App\Models\SurveyDay::whereNotNull('opened_at')->orderBy('day')->pluck('day')->map(fn ($d) => (int) $d)->all();

        $list = [];
        foreach ($people as $p) {
            $missing = array_values(array_diff($opened, array_keys($p['days'])));
            if ($missing) {
                $list[] = [
                    'code' => $p['code'],
                    'name' => $p['name'],
                    'division' => $p['division'],
                    'label' => $p['name'] ?? self::maskCode($p['code']),
                    'missing' => $missing,
                ];
            }
        }
        usort($list, fn ($a, $b) => [count($b['missing']), $a['label']] <=> [count($a['missing']), $b['label']]);

        return ['opened' => $opened, 'people' => $list];
    }

    /** Samarkan 2 karakter terakhir kode, mis. C57J8K → C57JXX. */
    public static function maskCode(string $code): string
    {
        return substr($code, 0, -2).'XX';
    }

    /** Teks "hari ke ..." yang mudah dibaca, mis. "Hari ke 3 dan 6". */
    public static function daysText(array $days): string
    {
        $last = array_pop($days);

        return 'Hari ke '.($days ? implode(', ', $days).' dan ' : '').$last;
    }

    private function dayStats(array $people): array
    {
        $stats = [];
        foreach (config('survei.days') as $d => $day) {
            $scores = [];
            foreach ($people as $p) {
                if (isset($p['days'][$d]) && $p['days'][$d]['score'] !== null) {
                    $scores[] = $p['days'][$d]['score'];
                }
            }
            $stats[$d] = [
                'title' => $day['title'],
                'short' => $day['short'] ?? $day['title'],
                'count' => count(array_filter($people, fn ($p) => isset($p['days'][$d]))),
                'avg' => $scores ? round(array_sum($scores) / count($scores), 2) : null,
            ];
        }

        return $stats;
    }

    private function divisionStats(array $people): array
    {
        $divs = [];
        foreach ($people as $p) {
            $divs[$p['division']]['count'] = ($divs[$p['division']]['count'] ?? 0) + 1;
            foreach ($p['days'] as $d => $day) {
                if ($day['score'] !== null) {
                    $divs[$p['division']]['scores'][$d][] = $day['score'];
                }
            }
        }

        foreach ($divs as &$div) {
            $div['days'] = [];
            foreach (array_keys(config('survei.days')) as $d) {
                $s = $div['scores'][$d] ?? [];
                $div['days'][$d] = $s ? round(array_sum($s) / count($s), 2) : null;
            }
            $all = array_filter($div['days'], fn ($v) => $v !== null);
            $div['avg'] = $all ? round(array_sum($all) / count($all), 2) : null;
            unset($div['scores']);
        }
        unset($div);
        ksort($divs);

        return $divs;
    }

    private function flagList(array $people): array
    {
        $list = [];
        foreach ($people as $p) {
            foreach ($p['flags'] as $f) {
                $list[] = $f + ['code' => $p['code'], 'name' => $p['name'], 'division' => $p['division'], 'consent' => $p['consent']];
            }
        }

        return $list;
    }

    private function openAnswers(array $people): array
    {
        $open = [];
        foreach (config('survei.days') as $d => $day) {
            foreach ($day['questions'] as $q) {
                if ($q['type'] !== 'text') {
                    continue;
                }
                $items = [];
                foreach ($people as $p) {
                    $text = trim((string) ($p['days'][$d]['answers'][$q['id']] ?? ''));
                    if ($text !== '') {
                        $items[] = ['code' => $p['code'], 'name' => $p['name'], 'division' => $p['division'], 'text' => $text];
                    }
                }
                $open[$d] = ['question' => $q['text'], 'items' => $items];
            }
        }

        return $open;
    }

    /** Hitungan jawaban untuk pertanyaan pilihan (choice & multi). */
    private function choiceCounts(array $people): array
    {
        $out = [];
        foreach (config('survei.days') as $d => $day) {
            foreach ($day['questions'] as $i => $q) {
                if (! in_array($q['type'], ['choice', 'multi', 'contact'])) {
                    continue;
                }
                $options = $q['type'] === 'contact' ? ['Ya', 'Tidak'] : $q['options'];
                $counts = array_fill_keys($options, 0);
                $others = [];
                foreach ($people as $p) {
                    $v = $p['days'][$d]['answers'][$q['id']] ?? null;
                    foreach ((array) $v as $one) {
                        if (isset($counts[$one])) {
                            $counts[$one]++;
                        }
                    }
                    $other = trim((string) ($p['days'][$d]['answers'][$q['id'].'_lainnya'] ?? ''));
                    if ($other !== '') {
                        $others[] = ['text' => $other, 'code' => $p['code'], 'name' => $p['name'], 'division' => $p['division']];
                    }
                }
                $out[] = ['day' => $d, 'no' => $i + 1, 'question' => $q, 'counts' => $counts, 'others' => $others];
            }
        }

        return $out;
    }
}
