<?php

namespace App\Http\Controllers;

use App\Models\Folder;
use App\Services\ReportSession;
use App\Services\ReportVault;
use App\Services\SurveyReport;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * Laporan hasil survei. Hanya bisa dibuka dengan kunci pribadi Pak Andy.
 */
class LaporanController extends Controller
{
    private const KEY_RULES = ['required', 'string', 'min:6', 'max:200', 'confirmed'];

    private const KEY_MESSAGES = [
        'key.required' => 'Kunci wajib diisi.',
        'key.min' => 'Kunci minimal 6 karakter.',
        'key.confirmed' => 'Ulangan kunci tidak sama.',
    ];

    public function __construct(
        private ReportVault $vault,
        private ReportSession $session,
        private SurveyReport $report,
    ) {}

    public function index(Request $request)
    {
        if (! $this->vault->hasOwnerKey()) {
            return view('laporan.setup', ['pending' => \App\Models\Response::count()]);
        }

        if ($this->session->secret($request)) {
            return redirect()->route('laporan.summary');
        }

        return view('laporan.unlock');
    }

    public function setup(Request $request)
    {
        if ($this->vault->hasOwnerKey()) {
            return redirect()->route('laporan.index');
        }

        $request->validate(['key' => self::KEY_RULES], self::KEY_MESSAGES);

        $recovery = $this->vault->setup($request->input('key'));
        $this->session->start($request, $this->vault->unlock($request->input('key')));

        return view('laporan.recovery', ['recovery' => $recovery, 'isNew' => true]);
    }

    public function unlock(Request $request)
    {
        $secret = $this->vault->unlock((string) $request->input('key'));

        if ($secret === null) {
            return back()->withErrors(['key' => 'Kunci salah. Coba lagi, atau pilih "Lupa kunci".']);
        }

        $this->session->start($request, $secret);

        return redirect()->route('laporan.summary');
    }

    public function forgotForm()
    {
        return view('laporan.forgot');
    }

    public function forgot(Request $request)
    {
        $request->validate(['recovery' => ['required', 'string'], 'key' => self::KEY_RULES],
            self::KEY_MESSAGES + ['recovery.required' => 'Kode pemulihan wajib diisi.']);

        $newRecovery = $this->vault->recover($request->input('recovery'), $request->input('key'));

        if ($newRecovery === null) {
            return back()->withErrors(['recovery' => 'Kode pemulihan salah.']);
        }

        $this->session->start($request, $this->vault->unlock($request->input('key')));

        return view('laporan.recovery', ['recovery' => $newRecovery, 'isNew' => false]);
    }

    public function summary(Request $request)
    {
        $secret = $this->secret($request);

        // Jawaban lama (sebelum fitur revisi) diberi salinan agar karyawan bisa melihat/merevisinya.
        \App\Services\AnswerCopy::backfill($this->vault, $secret);

        return view('laporan.summary', ['r' => $this->report->build($secret)]);
    }

    /** Rincian jawaban per soal, per topik (hari), bisa difilter atau dikelompokkan per divisi. */
    public function questions(Request $request)
    {
        $r = $this->report->build($this->secret($request));

        $dayNumber = (int) $request->query('hari', 1);
        if (! config("survei.days.$dayNumber")) {
            $dayNumber = 1;
        }
        $division = $request->query('divisi');
        $division = is_string($division) && isset($r['divisions'][$division]) ? $division : null;
        $grouped = $division === null && $request->boolean('kelompok');

        return view('laporan.questions', [
            'r' => $r,
            'dayNumber' => $dayNumber,
            'division' => $division,
            'grouped' => $grouped,
            'items' => $this->report->questionBreakdown($r['people'], $dayNumber, $division),
        ]);
    }

    /**
     * Ekspor PDF per karyawan (jawaban Hari 1–6). Satu karyawan dipilih: langsung PDF.
     * Lebih dari satu: semua PDF dibungkus dalam satu ZIP. File tidak disimpan di server.
     */
    public function export(Request $request)
    {
        $secret = $this->secret($request);
        $codes = array_values(array_unique(array_filter(array_map('strval', (array) $request->input('codes')))));

        $r = $this->report->build($secret);
        $people = array_values(array_filter(array_map(fn ($c) => $r['people'][$c] ?? null, $codes)));
        if (! $people) {
            return back()->with('error', 'Pilih minimal satu karyawan untuk diekspor.');
        }

        set_time_limit(600);
        $stamp = now()->format('Y-m-d');

        if (count($people) === 1) {
            return response($this->renderPdf($people[0]), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$this->pdfName($people[0]).'"',
            ]);
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'survei').'.zip';
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($people as $p) {
            $zip->addFromString($this->pdfName($p), $this->renderPdf($p));
        }
        $zip->close();

        return response()->download($zipPath, "hasil-survei-{$stamp}.zip", ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    private function renderPdf(array $p): string
    {
        $dompdf = new \Dompdf\Dompdf(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
        $dompdf->loadHtml(view('laporan.pdf', ['p' => $p])->render(), 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return $dompdf->output();
    }

    private function pdfName(array $p): string
    {
        $name = \Illuminate\Support\Str::slug($p['name'] ?? 'Anonim') ?: 'anonim';

        return "{$p['code']}_{$name}.pdf";
    }

    /** Daftar karyawan yang belum mengisi lengkap, untuk diingatkan lewat grup. */
    public function incomplete(Request $request)
    {
        $r = $this->report->build($this->secret($request));

        return view('laporan.incomplete', ['data' => $this->report->incomplete($r['people'])]);
    }

    public function people(Request $request)
    {
        $r = $this->report->build($this->secret($request));

        return view('laporan.people', [
            'r' => $r,
            'folders' => Folder::ordered(),
            'folderOf' => Folder::mapFor($r['people']),
        ]);
    }

    /** Folder buatan Direksi untuk mengelompokkan karyawan (mis. akan diinterview). */
    public function folders(Request $request)
    {
        $r = $this->report->build($this->secret($request));
        $folders = Folder::ordered();
        $folderOf = Folder::mapFor($r['people']);
        $counts = array_count_values($folderOf);

        $current = $folders->firstWhere('id', (int) $request->query('f')) ?? $folders->firstWhere('is_default', true);
        $people = array_filter($r['people'], fn ($p) => $folderOf[$p['code']] === $current->id);

        return view('laporan.folders', compact('r', 'folders', 'counts', 'current', 'people', 'folderOf'));
    }

    public function createFolder(Request $request)
    {
        $this->secret($request);
        $name = $this->validFolderName($request, 'name');

        $folder = Folder::create(['name' => $name, 'position' => (int) Folder::max('position') + 1]);

        return redirect()->route('laporan.folders', ['f' => $folder->id])->with('status', "Folder \"{$name}\" dibuat.");
    }

    public function renameFolder(Request $request, Folder $folder)
    {
        $this->secret($request);
        $name = $this->validFolderName($request, 'rename_name', $folder);

        $folder->update(['name' => $name]);

        return redirect()->route('laporan.folders', ['f' => $folder->id])->with('status', "Nama folder diganti menjadi \"{$name}\".");
    }

    public function deleteFolder(Request $request, Folder $folder)
    {
        $this->secret($request);
        $default = Folder::defaultFolder();

        if ($folder->is_default) {
            return back()->with('error', "Folder \"{$folder->name}\" adalah folder utama dan tidak bisa dihapus.");
        }

        $moved = \App\Models\Participant::where('folder_id', $folder->id)->update(['folder_id' => null]);
        $folder->delete();

        return redirect()->route('laporan.folders')->with('status', "Folder \"{$folder->name}\" dihapus."
            .($moved ? " {$moved} karyawan di dalamnya dikembalikan ke \"{$default->name}\"." : ''));
    }

    /** Pindahkan karyawan yang dicentang ke folder lain. */
    public function moveToFolder(Request $request)
    {
        $this->secret($request);
        $folder = Folder::find((int) $request->input('folder_id'));
        $codes = array_values(array_unique(array_filter(array_map('strval', (array) $request->input('codes')))));

        if (! $folder) {
            return back()->with('error', 'Pilih folder tujuan.');
        }
        if (! $codes) {
            return back()->with('error', 'Pilih minimal satu karyawan untuk dipindahkan.');
        }

        $moved = \App\Models\Participant::whereIn('code', $codes)
            ->update(['folder_id' => $folder->is_default ? null : $folder->id]);

        return back()->with('status', "{$moved} karyawan dipindahkan ke folder \"{$folder->name}\".");
    }

    private function validFolderName(Request $request, string $field, ?Folder $ignore = null): string
    {
        $request->merge([$field => trim((string) $request->input($field))]);
        $request->validate(
            [$field => ['required', 'string', 'max:60', function ($attr, $value, $fail) use ($ignore) {
                // Huruf besar/kecil dianggap sama ("Interview" = "interview").
                $taken = Folder::whereRaw('LOWER(name) = ?', [mb_strtolower((string) $value)])
                    ->when($ignore, fn ($q) => $q->whereKeyNot($ignore->id))->exists();
                if ($taken) {
                    $fail('Sudah ada folder dengan nama itu.');
                }
            }]],
            ["$field.required" => 'Nama folder wajib diisi.', "$field.max" => 'Nama folder maksimal 60 karakter.'],
        );

        return $request->input($field);
    }

    public function person(Request $request, string $code)
    {
        $r = $this->report->build($this->secret($request));
        abort_unless(isset($r['people'][$code]), 404);

        return view('laporan.person', [
            'p' => $r['people'][$code],
            'folders' => Folder::ordered(),
            'folderId' => Folder::mapFor([$code => true])[$code],
        ]);
    }

    public function changeKeyForm(Request $request)
    {
        $this->secret($request);

        return view('laporan.change-key');
    }

    public function changeKey(Request $request)
    {
        $secret = $this->secret($request);
        $request->validate(['key' => self::KEY_RULES], self::KEY_MESSAGES);

        $this->vault->changeKey($secret, $request->input('key'));

        return redirect()->route('laporan.summary')->with('status', 'Kunci berhasil diganti. Gunakan kunci baru saat membuka laporan berikutnya.');
    }

    public function lock(Request $request)
    {
        $this->session->end($request);

        return redirect()->route('laporan.index')->with('status', 'Laporan sudah dikunci.');
    }

    private function secret(Request $request): string
    {
        $secret = $this->session->secret($request);

        if ($secret === null) {
            throw new HttpResponseException(
                redirect()->route('laporan.index')->with('status', 'Silakan masukkan kunci untuk membuka laporan.')
            );
        }

        return $secret;
    }
}
