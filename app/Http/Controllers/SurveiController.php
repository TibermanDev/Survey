<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Response;
use App\Models\SurveyDay;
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
            $message = $participant->nextDay() === null
                ? 'Anda sudah menyelesaikan seluruh survei (Hari 1–6). Terima kasih banyak!'
                : 'Belum ada hari survei baru yang dibuka untuk Anda. Silakan coba lagi saat survei hari berikutnya dibuka.';

            return $this->home(notice: $message, oldCode: $code);
        }

        return $this->showForm($day, $participant->code);
    }

    /** Alamat lama (/isi dan /selesai lewat GET): arahkan ke halaman awal. */
    public function form()
    {
        return redirect()->route('survei.index');
    }

    public function submit(Request $request)
    {
        $dayNumber = (int) $request->input('day');
        $code = Participant::normalizeCode($request->input('code')) ?: null;
        $day = config("survei.days.$dayNumber");
        $isNew = $code === null;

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
        if ($participant && $participant->responses()->where('day', $dayNumber)->exists()) {
            return $this->home(notice: "Hari $dayNumber untuk kode ini sudah pernah diisi.", oldCode: $code);
        }

        [$rules, $attributes] = $this->rules($day, $isNew, $request);
        $validator = Validator::make($request->all(), $rules, $this->messages(), $attributes);
        if ($validator->fails()) {
            return $this->showForm($dayNumber, $code, $validator->errors(), $request->all());
        }
        $data = $validator->validated();

        $payload = ['answers' => []];
        if ($isNew) {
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
            $participant = DB::transaction(function () use ($participant, $dayNumber, $payload) {
                // Enkripsi di dalam transaksi agar tidak bentrok saat kunci sementara
                // sedang dipindah ke kunci Pak Andy.
                $encrypted = $this->vault->encrypt($payload);

                $participant ??= Participant::create(['code' => Participant::generateCode()]);

                Response::create([
                    'participant_id' => $participant->id,
                    'day' => $dayNumber,
                    'payload' => $encrypted,
                ]);

                return $participant;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->home(notice: "Hari $dayNumber untuk kode ini sudah pernah diisi.", oldCode: $code);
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

    private function home(?string $codeError = null, ?string $notice = null, ?string $oldCode = null)
    {
        return view('survei.index', [
            'anyOpen' => SurveyDay::where('is_open', true)->exists(),
            'codeError' => $codeError,
            'notice' => $notice,
            'oldCode' => $oldCode,
        ]);
    }

    private function showForm(int $dayNumber, ?string $code, $errors = null, array $old = [])
    {
        $view = view('survei.form', [
            'dayNumber' => $dayNumber,
            'day' => config("survei.days.$dayNumber"),
            'code' => $code,
            'isNew' => $code === null,
            'oldInput' => $old,
        ]);

        return $errors ? $view->withErrors($errors) : $view;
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
