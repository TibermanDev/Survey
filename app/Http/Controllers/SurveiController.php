<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Response;
use App\Models\SurveyDay;
use App\Services\AnswerCopy;
use App\Services\ReportVault;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SurveiController extends Controller
{
    /** Opsi yang memunculkan kolom isian tambahan. */
    public const OTHER = 'Lainnya';


    public function __construct(private ReportVault $vault) {}

    public static function hasOther(array $q): bool
    {
        return in_array($q['type'], ['choice', 'multi'], true) && in_array(self::OTHER, $q['options'] ?? [], true);
    }

    /*
     * Alur pengisian karyawan TIDAK memakai sesi: hari dan kode dibawa di dalam
     * form itu sendiri, sehingga form boleh dibiarkan terbuka selama apa pun
     * tanpa "timeout". Setiap kiriman diperiksa ulang di server.
     */

    public function index()
    {
        return $this->home();
    }

    /** Karyawan memasukkan kode (lanjut) atau mulai baru dari Hari 1. */
    public function start(Request $request)
    {
        if ($request->input('mode') === 'baru') {
            if (! SurveyDay::isOpen(1)) {
                return $this->home(codeError: 'Pengisian Hari 1 sedang ditutup, jadi belum bisa memulai kode baru. Silakan hubungi panitia.');
            }

            return $this->showForm(1, null);
        }

        $code = Participant::normalizeCode($request->input('code'));
        $participant = $code !== '' ? Participant::where('code', $code)->first() : null;

        if (! $participant) {
            return $this->home(codeError: 'Kode tidak ditemukan. Periksa lagi penulisannya. Jika Anda lupa kode, pilih "Mulai dari Hari 1".', oldCode: $code);
        }

        $day = $this->nextOpenDay($participant);
        if ($day === null) {
            // Sudah selesai Hari 6: langsung tampilkan halaman jawaban agar bisa direvisi.
            if ($participant->nextDay() === null) {
                return $this->answersPage($participant, 'Anda sudah menyelesaikan seluruh survei (Hari 1–6). Terima kasih banyak! Anda masih bisa melihat dan mengubah jawaban di bawah ini.');
            }

            return $this->home(notice: 'Belum ada hari survei baru yang dibuka untuk Anda. Silakan coba lagi saat survei hari berikutnya dibuka.', oldCode: $code);
        }

        return $this->showForm($day, $participant->code);
    }

    /** Alamat lama (/isi dan /selesai lewat GET): arahkan ke halaman awal. */
    public function form()
    {
        return redirect()->route('survei.index');
    }

    /** Halaman "jawaban saya": karyawan memasukkan kode, lalu melihat jawaban Hari 1–6. */
    public function answers(Request $request)
    {
        $participant = $this->participantFromCode($request->input('code'));
        if (! $participant) {
            return $this->home(reviewError: 'Kode tidak ditemukan. Periksa lagi penulisannya.', reviewCode: Participant::normalizeCode($request->input('code')));
        }
        if ($blocked = $this->revisionBlocked($participant)) {
            return $blocked;
        }

        return $this->answersPage($participant);
    }

    /** Form revisi satu hari, terisi jawaban sebelumnya (jika salinannya tersedia). */
    public function reviseForm(Request $request)
    {
        $participant = $this->participantFromCode($request->input('code'));
        $dayNumber = (int) $request->input('day');
        $response = $participant?->responses()->where('day', $dayNumber)->first();

        if (! $participant || ! $response || ! config("survei.days.$dayNumber")) {
            return $this->home(reviewError: 'Jawaban yang ingin diubah tidak ditemukan. Silakan masukkan kode Anda lagi.');
        }
        if ($blocked = $this->revisionBlocked($participant)) {
            return $blocked;
        }
        if (! SurveyDay::isOpen($dayNumber)) {
            return $this->answersPage($participant, "Hari $dayNumber sudah ditutup oleh panitia, jadi jawabannya tidak bisa diubah lagi.");
        }

        $copy = AnswerCopy::open($response->answer_copy, AnswerCopy::keyFor($participant));
        $old = $copy ? ['answers' => $copy['answers'] ?? [], 'name' => $copy['name'] ?? '', 'division' => $copy['division'] ?? ''] : [];

        return $this->showForm($dayNumber, $participant->code, null, $old, revise: true, copyMissing: $copy === null);
    }

    public function submit(Request $request)
    {
        $dayNumber = (int) $request->input('day');
        $code = Participant::normalizeCode($request->input('code')) ?: null;
        $day = config("survei.days.$dayNumber");
        $isNew = $code === null;
        $revise = ! $isNew && $request->boolean('revisi');

        // Periksa ulang semua hal yang dulu disimpan di sesi.
        if (! $day || ($isNew && $dayNumber !== 1)) {
            return $this->home(codeError: 'Formulir tidak valid. Silakan mulai lagi dari halaman ini.');
        }
        $participant = $isNew ? null : Participant::where('code', $code)->first();
        if (! $isNew && ! $participant) {
            return $this->home(codeError: 'Kode tidak ditemukan. Silakan masukkan kode Anda lagi.', oldCode: $code);
        }
        if (! SurveyDay::isOpen($dayNumber)) {
            return $this->home(notice: "Pengisian Hari $dayNumber sudah ditutup oleh panitia, jadi jawaban belum tersimpan. Silakan hubungi panitia.");
        }
        $existing = $participant?->responses()->where('day', $dayNumber)->first();
        if ($existing && ! $revise) {
            return $this->home(notice: "Hari $dayNumber untuk kode ini sudah pernah diisi.", oldCode: $code);
        }
        if ($revise && ! $existing) {
            return $this->home(reviewError: 'Jawaban yang ingin diubah tidak ditemukan.');
        }
        if ($revise && ($blocked = $this->revisionBlocked($participant))) {
            return $blocked;
        }

        // Data diri ditanyakan saat mulai baru, dan saat merevisi Hari 1.
        $withIdentity = $isNew || ($revise && $dayNumber === 1);

        [$rules, $attributes] = $this->rules($day, $withIdentity, $request);
        $validator = Validator::make($request->all(), $rules, $this->messages(), $attributes);
        if ($validator->fails()) {
            return $this->showForm($dayNumber, $code, $validator->errors(), $request->all(), revise: $revise);
        }
        $data = $validator->validated();

        $payload = ['answers' => []];
        if ($withIdentity) {
            $payload['name'] = trim((string) ($data['name'] ?? '')) ?: null;
            $payload['division'] = $data['division'];
        }
        foreach ($day['questions'] as $q) {
            $value = $data['answers'][$q['id']] ?? null;
            $payload['answers'][$q['id']] = $q['type'] === 'likert' ? (int) $value : $value;
            if ($q['type'] === 'contact') {
                $payload['answers'][$q['id'].'_kontak'] = trim((string) ($data['answers'][$q['id'].'_kontak'] ?? ''));
            }
            if (self::hasOther($q)) {
                $payload['answers'][$q['id'].'_lainnya'] = in_array(self::OTHER, (array) $value, true)
                    ? trim((string) ($data['answers'][$q['id'].'_lainnya'] ?? ''))
                    : '';
            }
            if ($q['type'] === 'identity') {
                $nama = trim((string) ($data['answers'][$q['id'].'_nama'] ?? ''));
                $divisi = (string) ($data['answers'][$q['id'].'_divisi'] ?? '');
                $payload['answers'][$q['id'].'_nama'] = $nama;
                $payload['answers'][$q['id'].'_divisi'] = $divisi;
                $payload['answers'][$q['id']] = ($nama !== '' || $divisi !== '') ? 'Ya' : 'Tidak';
            }
        }

        try {
            $participant = DB::transaction(function () use ($participant, $dayNumber, $payload, $existing) {
                // Enkripsi di dalam transaksi agar tidak bentrok saat kunci sementara
                // sedang dipindah ke kunci Direksi.
                $encrypted = $this->vault->encrypt($payload);

                $participant ??= Participant::create(['code' => Participant::generateCode()]);
                $copy = AnswerCopy::lock($payload, AnswerCopy::keyFor($participant));

                if ($existing) {
                    $existing->update(['payload' => $encrypted, 'answer_copy' => $copy, 'revised_at' => now()]);
                } else {
                    Response::create([
                        'participant_id' => $participant->id,
                        'day' => $dayNumber,
                        'payload' => $encrypted,
                        'answer_copy' => $copy,
                    ]);
                }

                return $participant;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->home(notice: "Hari $dayNumber untuk kode ini sudah pernah diisi.", oldCode: $code);
        }

        if ($revise) {
            return $this->answersPage($participant, "Perubahan jawaban Hari $dayNumber sudah tersimpan.");
        }

        // Halaman "terima kasih" langsung ditampilkan (tanpa sesi).
        return view('survei.done', [
            'code' => $participant->code,
            'dayNumber' => $dayNumber,
            'nextDay' => $this->nextOpenDay($participant),
            'finished' => $participant->nextDay() === null,
        ]);
    }

    public function done()
    {
        return redirect()->route('survei.index');
    }

    private function home(?string $codeError = null, ?string $notice = null, ?string $oldCode = null, ?string $reviewError = null, ?string $reviewCode = null)
    {
        return view('survei.index', [
            'anyOpen' => SurveyDay::where('is_open', true)->exists(),
            // Kesalahan dari halaman revisi ditampilkan di kotak kode yang sama.
            'codeError' => $codeError ?? $reviewError,
            'notice' => $notice,
            'oldCode' => $oldCode ?? $reviewCode,
        ]);
    }

    private function showForm(int $dayNumber, ?string $code, $errors = null, array $old = [], bool $revise = false, bool $copyMissing = false)
    {
        $view = view('survei.form', [
            'dayNumber' => $dayNumber,
            'day' => config("survei.days.$dayNumber"),
            'code' => $code,
            'isNew' => $code === null,
            'withIdentity' => $code === null || ($revise && $dayNumber === 1),
            'isRevision' => $revise,
            'copyMissing' => $copyMissing,
            'oldInput' => $old,
        ]);

        return $errors ? $view->withErrors($errors) : $view;
    }

    /** Revisi hanya boleh setelah seluruh hari (1–6) selesai diisi. */
    private function revisionBlocked(Participant $participant)
    {
        if ($participant->nextDay() === null) {
            return null;
        }

        return $this->home(notice: 'Melihat dan mengubah jawaban baru bisa dilakukan setelah Anda menyelesaikan Hari 6.', oldCode: $participant->code);
    }

    private function participantFromCode(mixed $code): ?Participant
    {
        $code = Participant::normalizeCode($code);

        return $code !== '' ? Participant::where('code', $code)->first() : null;
    }

    /** Daftar jawaban Hari 1–6 milik karyawan, dibuka dengan kodenya. */
    private function answersPage(Participant $participant, ?string $notice = null)
    {
        $key = AnswerCopy::keyFor($participant);
        $responses = $participant->responses()->get()->keyBy('day');
        $open = SurveyDay::where('is_open', true)->pluck('day')->map(fn ($d) => (int) $d)->all();

        $days = [];
        foreach (config('survei.days') as $d => $day) {
            $response = $responses->get($d);
            $days[$d] = [
                'day' => $day,
                'filled' => (bool) $response,
                'open' => in_array($d, $open, true),
                'copy' => $response ? AnswerCopy::open($response->answer_copy, $key) : null,
                'revised_at' => $response?->revised_at,
            ];
        }

        return view('survei.answers', [
            'code' => $participant->code,
            'days' => $days,
            'notice' => $notice,
            'nextDay' => $this->nextOpenDay($participant),
        ]);
    }

    /** Hari terkecil yang belum diisi dan sedang dibuka. */
    private function nextOpenDay(Participant $participant): ?int
    {
        $done = $participant->responses()->pluck('day')->map(fn ($d) => (int) $d)->all();
        $open = SurveyDay::where('is_open', true)->orderBy('day')->pluck('day')->map(fn ($d) => (int) $d);

        return $open->first(fn ($d) => ! in_array($d, $done, true));
    }

    private function rules(array $day, bool $isNew, Request $request): array
    {
        $rules = [];
        $attributes = [];

        if ($isNew) {
            $rules['name'] = ['nullable', 'string', 'max:100'];
            $rules['division'] = ['required', Rule::in(config('survei.divisions'))];
            $attributes['name'] = 'nama';
            $attributes['division'] = 'divisi';
        }

        foreach ($day['questions'] as $i => $q) {
            $key = "answers.{$q['id']}";
            $attributes[$key] = 'pertanyaan no. '.($i + 1);

            $rules[$key] = match ($q['type']) {
                'likert' => ['required', 'integer', 'between:1,5'],
                'choice' => ['required', Rule::in($q['options'])],
                'multi' => array_merge(['required', 'array', 'min:1'], isset($q['max']) ? ['max:'.$q['max']] : []),
                'contact' => ['required', 'in:Ya,Tidak'],
                'text', 'identity' => ['nullable', 'string', 'max:2000'],
            };

            if ($q['type'] === 'identity') {
                $rules["{$key}_nama"] = ['nullable', 'string', 'max:100'];
                $rules["{$key}_divisi"] = ['nullable', Rule::in(config('survei.divisions'))];
                $attributes["{$key}_nama"] = 'nama';
                $attributes["{$key}_divisi"] = 'divisi';
            }

            if ($q['type'] === 'multi') {
                $rules["$key.*"] = [Rule::in($q['options'])];
            }
            if (self::hasOther($q)) {
                $otherChosen = in_array(self::OTHER, (array) $request->input($key), true);
                $rules["{$key}_lainnya"] = [Rule::requiredIf($otherChosen), 'nullable', 'string', 'max:200'];
                $attributes["{$key}_lainnya"] = 'isian "Lainnya" pada pertanyaan no. '.($i + 1);
            }
            if ($q['type'] === 'contact') {
                $rules["{$key}_kontak"] = ['nullable', 'string', 'max:150'];
                $attributes["{$key}_kontak"] = 'kontak';
            }
        }

        return [$rules, $attributes];
    }

    private function messages(): array
    {
        return [
            'required' => ':Attribute wajib dijawab.',
            'in' => 'Pilihan pada :attribute tidak valid.',
            'integer' => 'Pilihan pada :attribute tidak valid.',
            'between' => 'Pilihan pada :attribute tidak valid.',
            'array' => 'Pilihan pada :attribute tidak valid.',
            'min' => ':Attribute wajib dipilih minimal satu.',
            'max' => ['string' => ':Attribute terlalu panjang.', 'array' => 'Pada :attribute, pilih maksimal :max jawaban.'],
            'string' => ':Attribute tidak valid.',
        ];
    }
}
