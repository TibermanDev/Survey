@php
    use App\Services\SurveyReport;
    // Warna kategori skor untuk PDF (tanpa Tailwind).
    $tone = fn ($v) => match (SurveyReport::level($v)['key']) {
        'bad' => ['#fee2e2', '#991b1b'],
        'mid' => ['#fef3c7', '#92400e'],
        'good' => ['#d1fae5', '#065f46'],
        default => ['#f1f5f9', '#64748b'],
    };
    $consent = SurveyReport::consentBadge($p['consent']);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $p['code'] }} · Jawaban Survei</title>
<style>
    @page { margin: 22mm 16mm 18mm 16mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #1e293b; line-height: 1.4; }
    h1 { font-size: 15pt; margin: 0 0 2px; color: #0f172a; }
    h2 { font-size: 11pt; margin: 18px 0 6px; color: #115e59; border-bottom: 1.5px solid #99f6e4; padding-bottom: 3px; }
    .muted { color: #64748b; }
    .small { font-size: 8pt; }
    .header { border-bottom: 2px solid #0f766e; padding-bottom: 8px; margin-bottom: 10px; }
    .brand { font-size: 8.5pt; color: #0f766e; font-weight: bold; letter-spacing: .3px; }
    table { width: 100%; border-collapse: collapse; }
    .info td { padding: 2px 0; vertical-align: top; }
    .info td.k { width: 34%; color: #64748b; }
    .pill { display: inline-block; padding: 1px 6px; border-radius: 3px; font-weight: bold; font-size: 8.5pt; }
    .scores td { border: 1px solid #e2e8f0; padding: 5px; text-align: center; font-size: 8.5pt; }
    .scores .t { color: #475569; }
    .flags { background: #fef2f2; border: 1px solid #fecaca; padding: 7px 9px; margin-top: 10px; color: #7f1d1d; }
    .qa td { border-bottom: 1px solid #eef2f7; padding: 4px 3px; vertical-align: top; }
    .qa td.no { width: 5%; color: #94a3b8; }
    .qa td.q { width: 57%; }
    .qa td.a { width: 38%; font-weight: bold; }
    .qa tr.flag td.a { color: #b91c1c; }
    .neg { color: #b45309; font-size: 7.5pt; }
    .day { page-break-inside: avoid; }
    .footer { position: fixed; bottom: -10mm; left: 0; right: 0; text-align: center; font-size: 7.5pt; color: #94a3b8; }
</style>
</head>
<body>
<div class="footer">Rahasia · Hasil Survei Kesehatan Mental · {{ $p['code'] }} · dicetak {{ now()->translatedFormat('d F Y, H:i') }}</div>

<div class="header">
    <div class="brand">SURVEI KESEHATAN MENTAL KARYAWAN</div>
    <h1>{{ $p['name'] ?? 'Anonim' }}</h1>
    <div class="muted">Kode {{ $p['code'] }} · {{ $p['division'] }}</div>
</div>

<table class="info">
    <tr><td class="k">Kondisi keseluruhan</td><td>
        @php [$bg, $fg] = $tone($p['avg']); @endphp
        <span class="pill" style="background: {{ $bg }}; color: {{ $fg }};">{{ SurveyReport::level($p['avg'])['label'] }} {{ SurveyReport::fmt($p['avg']) }}</span>
    </td></tr>
    <tr><td class="k">Hari yang sudah diisi</td><td>{{ count($p['days']) }} dari 6</td></tr>
    @if (! empty($p['identity_from']))
        <tr><td class="k">Catatan identitas</td><td>Nama/divisi diberikan di {{ $p['identity_from'] }}</td></tr>
    @endif
    @if ($consent)
        <tr><td class="k">Kesediaan nama disebutkan</td><td>{{ $consent['label'] }}</td></tr>
    @endif
    @if ($p['contact'] !== null)
        <tr><td class="k">Bersedia dihubungi</td><td>Ya{{ $p['contact'] ? ' · '.$p['contact'] : '' }}</td></tr>
    @endif
</table>

{{-- Ringkasan skor per hari --}}
<table class="scores" style="margin-top: 10px;">
    <tr>
        @foreach (config('survei.days') as $d => $day)
            @php $s = $p['days'][$d]['score'] ?? null; [$bg, $fg] = $tone($s); @endphp
            <td>
                <div class="t">Hari {{ $d }}<br><strong>{{ $day['short'] ?? $day['title'] }}</strong></div>
                <span class="pill" style="background: {{ $bg }}; color: {{ $fg }}; margin-top: 3px;">{{ SurveyReport::fmt($s) }}</span>
            </td>
        @endforeach
    </tr>
</table>
<div class="small muted" style="margin-top: 3px;">Skor 1–5, makin tinggi makin baik. Di bawah 3 = perlu perhatian, 3–3,9 = cukup, 4–5 = baik.</div>

@if (count($p['flags']))
    <div class="flags">
        <strong>Perlu ditindaklanjuti:</strong>
        @foreach ($p['flags'] as $f)
            <div>• {{ $f['label'] }}: <strong>{{ $f['answer'] }}</strong></div>
        @endforeach
    </div>
@endif

{{-- Jawaban lengkap Hari 1–6 --}}
@foreach (config('survei.days') as $d => $day)
    <div class="day">
        <h2>Hari {{ $d }}: {{ $day['title'] }}</h2>
        @if (! isset($p['days'][$d]))
            <div class="muted">Belum mengisi.</div>
        @else
            @php $answers = $p['days'][$d]['answers']; @endphp
            <div class="small muted" style="margin-bottom: 4px;">
                Diisi {{ $p['days'][$d]['submitted_at']->translatedFormat('d F Y, H:i') }}
                @if ($p['days'][$d]['revised_at'] ?? null) · direvisi {{ $p['days'][$d]['revised_at']->translatedFormat('d F Y, H:i') }} @endif
            </div>
            <table class="qa">
                @foreach ($day['questions'] as $i => $q)
                    <tr class="{{ SurveyReport::isFlagged($q, $answers[$q['id']] ?? null) ? 'flag' : '' }}">
                        <td class="no">{{ $i + 1 }}.</td>
                        <td class="q">{{ $q['text'] }} @if (! empty($q['reverse'])) <span class="neg">(pernyataan negatif)</span> @endif</td>
                        <td class="a">{{ SurveyReport::formatAnswer($q, $answers) }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
    </div>
@endforeach
</body>
</html>
