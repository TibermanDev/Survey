<?php

namespace Tests\Feature;

use App\Models\Folder;
use App\Models\Participant;
use App\Models\Response;
use App\Models\SurveyDay;
use App\Services\ReportVault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurveiTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'kunci-pak-andy';

    protected function setUp(): void
    {
        parent::setUp();
        config(['survei.operator_password' => 'pw-panitia']);
    }

    /** Jawaban valid untuk satu hari; $override untuk mengganti jawaban tertentu. */
    private function answers(int $day, array $override = []): array
    {
        $out = [];
        foreach (config("survei.days.$day.questions") as $q) {
            $out[$q['id']] = match ($q['type']) {
                'likert' => 4,
                'choice' => $q['options'][0],
                'multi' => [$q['options'][0]],
                'contact' => 'Tidak',
                'text' => 'Catatan hari '.$day,
                'identity' => '',
            };
        }

        return array_merge($out, $override);
    }

    private function openDays(int ...$days): void
    {
        SurveyDay::whereIn('day', $days)->update(['is_open' => true]);
    }

    /** Kirim jawaban satu hari (form membawa hari & kode sendiri, tanpa sesi). */
    private function submitDay(int $day, ?string $code, array $extra = [], array $override = [], ?array $answers = null)
    {
        return $this->post('/isi', $extra + ['day' => $day, 'code' => $code ?? '', 'answers' => $answers ?? $this->answers($day, $override)]);
    }

    private function fillDay(?string $code, int $day, array $extra = [], array $override = []): string
    {
        $this->post('/mulai', $code ? ['mode' => 'lanjut', 'code' => $code] : ['mode' => 'baru'])
            ->assertOk()->assertSee("Hari $day");
        $this->submitDay($day, $code, $extra, $override)
            ->assertOk()->assertSee("Jawaban Hari $day tersimpan");

        return $code ?? Participant::orderByDesc('id')->value('code');
    }

    private function unlock(string $key = self::KEY)
    {
        $res = $this->post('/laporan/buka', ['key' => $key]);
        $cookie = $res->getCookie('laporan_k');
        if ($cookie) {
            $this->withCookie('laporan_k', $cookie->getValue());
        }

        return $res;
    }

    public function test_alur_lengkap_karyawan_dan_laporan(): void
    {
        // Pak Andy membuat kunci.
        $this->post('/laporan/buat', ['key' => self::KEY, 'key_confirmation' => self::KEY])
            ->assertOk()->assertSee('Kunci berhasil dibuat');

        $this->openDays(1, 2);

        // Hari 1: karyawan baru, dapat kode.
        $this->post('/mulai', ['mode' => 'baru'])->assertOk()->assertSee('Hari 1');
        $done = $this->submitDay(1, null, ['name' => 'Budi Santoso', 'division' => 'IT Software']);
        $code = Participant::value('code');
        $done->assertOk()->assertSee($code)->assertSee('Lanjut isi Hari 2');

        // Hari 2 dengan kode, termasuk jawaban lampu merah.
        $this->fillDay($code, 2, [], ['q9' => 'Sering']);

        // Isi database tidak memuat data terbaca.
        foreach (Response::pluck('payload') as $payload) {
            $this->assertStringNotContainsString('Budi', base64_decode($payload));
            $this->assertStringNotContainsString('Catatan', base64_decode($payload));
        }

        // Kunci salah ditolak.
        $this->post('/laporan/buka', ['key' => 'salah-total'])->assertSessionHasErrors('key');

        // Kunci benar membuka laporan.
        $this->unlock()->assertRedirect('/laporan/ringkasan');
        $this->get('/laporan/ringkasan')->assertOk()
            ->assertSee('Budi Santoso')->assertSee('Kesimpulan')->assertSee('lampu merah')->assertSee('Sering')->assertSee('Catatan hari 1');
        $this->get('/laporan/karyawan')->assertOk()->assertSee($code);
        $this->get("/laporan/karyawan/$code")->assertOk()
            ->assertSee('Budi Santoso')->assertSee('Hari 2: Hubungan dengan Atasan')->assertSee('Belum mengisi');

        // Setelah dikunci, laporan tidak bisa dibuka lagi.
        $this->post('/laporan/kunci');
        $this->get('/laporan/ringkasan')->assertRedirect('/laporan');
    }

    public function test_laporan_tanpa_kunci_dialihkan(): void
    {
        app(ReportVault::class)->setup(self::KEY);

        $this->get('/laporan/ringkasan')->assertRedirect('/laporan');
        $this->get('/laporan')->assertOk()->assertSee('Masukkan kunci');
    }

    public function test_panitia_bisa_membuka_hari_sebelum_kunci_dibuat_dengan_kunci_sementara(): void
    {
        $vault = app(ReportVault::class);

        $this->post('/panitia/masuk', ['password' => 'salah'])->assertSessionHasErrors('password');
        $this->post('/panitia/masuk', ['password' => 'pw-panitia'])->assertRedirect('/panitia');

        $this->post('/panitia/hari/1')->assertSessionHas('status');
        $this->assertTrue(SurveyDay::isOpen(1));
        $this->assertTrue($vault->isTemporary());
        $this->assertFalse($vault->hasOwnerKey());
        $this->get('/panitia')->assertOk()->assertSee('kunci sementara');

        // Karyawan mengisi saat masih kunci sementara; jawaban tetap terenkripsi.
        $code = $this->fillDay(null, 1, ['name' => 'Budi Santoso', 'division' => 'IT Software']);
        $this->assertStringNotContainsString('Budi', base64_decode(Response::value('payload')));
        $this->get('/panitia')->assertDontSee('Budi');

        // Kunci sementara yang tersimpan di server bisa membuka jawaban SEBELUM dipindah.
        $tempSecret = (\Illuminate\Support\Facades\Crypt::decryptString(
            \Illuminate\Support\Facades\DB::table('report_vault')->value('temp_secret')
        ));
        $this->assertNotNull($vault->decrypt(Response::value('payload'), $tempSecret));

        // Laporan belum bisa dibuka; Pak Andy diminta membuat kunci.
        $this->get('/laporan')->assertOk()->assertSee('Buat kunci')->assertSee('1 jawaban');

        // Pak Andy membuat kunci: jawaban dipindah, kunci sementara dihapus.
        $this->post('/laporan/buat', ['key' => self::KEY, 'key_confirmation' => self::KEY])->assertOk();
        $this->assertFalse($vault->isTemporary());
        $this->assertNull(\Illuminate\Support\Facades\DB::table('report_vault')->value('temp_secret'));
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('report_vault')->count());

        // Kunci sementara lama tidak bisa lagi membuka jawaban.
        $this->assertNull($vault->decrypt(Response::value('payload'), $tempSecret));

        // Kunci Pak Andy bisa.
        $this->unlock();
        $this->get("/laporan/karyawan/$code")->assertOk()->assertSee('Budi Santoso');

        // Jawaban baru setelah itu memakai kunci Pak Andy.
        SurveyDay::whereKey(2)->update(['is_open' => true]);
        $this->fillDay($code, 2);
        $this->get("/laporan/karyawan/$code")->assertSee('Hari 2: Hubungan dengan Atasan')->assertDontSee('Belum mengisi.</p>\n', false);
        $this->assertNotNull($vault->decrypt(Response::where('day', 2)->value('payload'), $vault->unlock(self::KEY)));
    }

    public function test_hari_yang_sama_tidak_bisa_diisi_dua_kali_dan_hari_tertutup_ditolak(): void
    {
        app(ReportVault::class)->setup(self::KEY);
        $this->openDays(1);
        $code = $this->fillDay(null, 1, ['division' => 'IT Software']);

        $this->post('/mulai', ['mode' => 'lanjut', 'code' => $code])
            ->assertOk()->assertSee('Belum ada hari survei baru')->assertDontSee('Jawaban saya');
        // Revisi belum bisa sebelum Hari 6 selesai.
        $this->post('/jawaban', ['code' => $code])->assertOk()->assertSee('setelah Anda menyelesaikan Hari 6');
        $this->post('/jawaban/ubah', ['code' => $code, 'day' => 1])->assertOk()->assertSee('setelah Anda menyelesaikan Hari 6');
        $this->submitDay(1, $code, ['revisi' => 1, 'division' => 'Fleet'])->assertOk()->assertSee('setelah Anda menyelesaikan Hari 6');
        $this->get('/')->assertDontSee('Ingin melihat atau mengubah jawaban');

        // Mengirim ulang Hari 1 untuk kode yang sama ditolak.
        $this->submitDay(1, $code)->assertOk()->assertSee('Hari 1 untuk kode ini sudah pernah diisi');
        $this->assertSame(1, Response::count());

        $this->post('/mulai', ['mode' => 'lanjut', 'code' => 'ZZZZZZ'])->assertOk()->assertSee('Kode tidak ditemukan');

        SurveyDay::query()->update(['is_open' => false]);
        $this->post('/mulai', ['mode' => 'baru'])->assertOk()->assertSee('Pengisian Hari 1 sedang ditutup');
    }

    public function test_hari_pertama_wajib_divisi_dan_jawaban(): void
    {
        app(ReportVault::class)->setup(self::KEY);
        $this->openDays(1);

        $answers = $this->answers(1);
        unset($answers['q1']);

        // Form ditampilkan lagi dengan pesan kesalahan, jawaban lain tetap terisi.
        $this->submitDay(1, null, ['name' => 'Tono'], answers: $answers)->assertOk()
            ->assertSee('Divisi wajib dijawab')->assertSee('Pertanyaan no. 1 wajib dijawab')->assertSee('value="Tono"', false);

        // Pertanyaan "pilih maksimal 2" menolak 3 pilihan.
        $answers = $this->answers(1, ['q9' => ['Target terlalu tinggi', 'Permintaan mendadak', 'Lainnya'], 'q9_lainnya' => 'x']);
        $this->submitDay(1, null, ['division' => 'IT Software'], answers: $answers)->assertOk()->assertSee('pilih maksimal 2 jawaban');
        $this->assertSame(0, Response::count());
    }

    public function test_pilihan_lainnya_wajib_diisi_dan_muncul_di_laporan(): void
    {
        app(ReportVault::class)->setup(self::KEY);
        $this->openDays(1);
        // Pilih "Lainnya" tanpa isian: ditolak.
        $answers = $this->answers(1, ['q9' => ['Lainnya']]);
        $this->submitDay(1, null, ['division' => 'Fleet'], answers: $answers)->assertOk()
            ->assertSee('Isian "Lainnya" pada pertanyaan no. 9 wajib dijawab');

        // Dengan isian: tersimpan.
        $answers['q9_lainnya'] = 'Rapat terlalu banyak';
        $this->submitDay(1, null, ['division' => 'Fleet'], answers: $answers)->assertOk()->assertSee('Jawaban Hari 1 tersimpan');
        $code = Participant::value('code');

        $this->unlock();
        $this->get("/laporan/karyawan/$code")->assertSee('Rapat terlalu banyak');
        $this->get('/laporan/ringkasan')->assertSee('Rapat terlalu banyak');
        $this->get('/laporan/pertanyaan?hari=1&kelompok=1')->assertSee('Rapat terlalu banyak');
        $this->get('/laporan/pertanyaan?hari=1')->assertSee('Rapat terlalu banyak');
    }

    public function test_divisi_yang_tidak_dipilih_tampil_sebagai_tidak_disebutkan(): void
    {
        app(ReportVault::class)->setup(self::KEY);
        $this->openDays(1);
        $code = $this->fillDay(null, 1, ['division' => 'Saya tidak bersedia memilih']);

        $this->unlock();
        $this->get("/laporan/karyawan/$code")->assertSee('Divisi tidak disebutkan')->assertDontSee('Saya tidak bersedia memilih');
        $this->get('/laporan/ringkasan')->assertSee('Divisi tidak disebutkan')->assertDontSee('Saya tidak bersedia memilih');
    }

    public function test_pertanyaan_kesediaan_nama_di_hari_6_wajib_dan_tampil_di_laporan(): void
    {
        app(ReportVault::class)->setup(self::KEY);
        $this->openDays(1, 2, 3, 4, 5, 6);
        $code = $this->fillDay(null, 1, ['name' => 'Dina', 'division' => 'Delivery']);
        foreach ([2, 3, 4, 5] as $d) {
            $this->fillDay($code, $d);
        }

        // Tanpa jawaban kesediaan: ditolak.
        $answers = $this->answers(6);
        unset($answers['q11']);
        $this->submitDay(6, $code, answers: $answers)->assertOk()->assertSee('Pertanyaan no. 11 wajib dijawab');

        $this->submitDay(6, $code, [], ['q11' => 'Boleh dilibatkan, tetapi nama saya hanya diketahui Direksi'])
            ->assertOk()->assertSee('seluruh survei');

        $this->unlock();
        $this->get("/laporan/karyawan/$code")->assertSee('Nama hanya untuk Direksi');
    }

    public function test_form_tidak_bergantung_pada_sesi(): void
    {
        app(ReportVault::class)->setup(self::KEY);
        $this->openDays(1, 2);

        // Form dibuka, lalu dibiarkan lama sampai sesi hilang: jawaban tetap tersimpan.
        $this->post('/mulai', ['mode' => 'baru'])->assertOk();
        $this->flushSession();
        $this->submitDay(1, null, ['division' => 'Fleet'])->assertOk()->assertSee('Jawaban Hari 1 tersimpan');
        $code = Participant::value('code');

        // Hari 2 dikirim tanpa pernah membuka halaman awal di sesi yang sama.
        $this->flushSession();
        $this->submitDay(2, $code)->assertOk()->assertSee('Jawaban Hari 2 tersimpan');
        $this->assertSame(2, Response::count());

        // Isian yang diubah-ubah: Hari 2 tanpa kode ditolak.
        $this->submitDay(2, null)->assertOk()->assertSee('Formulir tidak valid');

        // Hari yang ditutup panitia saat sedang mengisi: pesan jelas, tidak tersimpan.
        SurveyDay::whereKey(1)->update(['is_open' => false]);
        $this->submitDay(1, null, ['division' => 'Fleet'])->assertOk()->assertSee('Pengisian Hari 1 sudah ditutup oleh panitia');
        $this->assertSame(2, Response::count());
    }

    public function test_rincian_per_pertanyaan_dan_jumlah_pengisi_per_hari(): void
    {
        app(ReportVault::class)->setup(self::KEY);
        $this->openDays(1, 2);
        $a = $this->fillDay(null, 1, ['name' => 'Rani', 'division' => 'Fleet'], ['q1' => 2]);
        $this->fillDay(null, 1, ['name' => 'Joko', 'division' => 'Sales'], ['q1' => 5]);
        $this->fillDay($a, 2, [], ['q9' => 'Sering']);

        $this->unlock();
        $this->get('/laporan/ringkasan')->assertSee('Jumlah pengisi per hari: Hari 1: 2 orang · Hari 2: 1 orang')
            ->assertDontSee('Kondisi per divisi');

        // Soal 1 Hari 1: siapa menjawab apa.
        $this->get('/laporan/pertanyaan?hari=1')->assertOk()
            ->assertSee('Soal 1.')->assertSee('2 · Tidak setuju')->assertSee('Rani · Fleet')->assertSee('Joko · Sales');

        // Filter satu divisi.
        $this->get('/laporan/pertanyaan?hari=1&divisi=Fleet')->assertSee('Rani · Fleet')->assertDontSee('Joko · Sales');

        // Dikelompokkan per divisi.
        $this->get('/laporan/pertanyaan?hari=2&kelompok=1')->assertOk()->assertSee('Fleet')->assertSee('Sering')->assertSee('Rani');
        $this->get('/laporan/pertanyaan?hari=1&kelompok=1')->assertSee('Joko')->assertSee('Rani');
    }

    public function test_jawaban_lama_dengan_sebutan_pak_andy_tetap_terhitung(): void
    {
        $vault = app(ReportVault::class);
        $vault->setup(self::KEY);

        // Jawaban yang masuk sebelum sebutan diganti menjadi "Direksi".
        $p = Participant::create(['code' => 'LAMA22']);
        Response::create(['participant_id' => $p->id, 'day' => 1, 'payload' => $vault->encrypt(['name' => 'Lama', 'division' => 'Fleet', 'answers' => $this->answers(1)])]);
        Response::create(['participant_id' => $p->id, 'day' => 6, 'payload' => $vault->encrypt(['answers' => $this->answers(6, [
            'q11' => 'Boleh dilibatkan, tetapi nama saya hanya diketahui Pak Andy',
        ])])]);

        $this->unlock();
        $this->get('/laporan/karyawan/LAMA22')->assertSee('Nama hanya untuk Direksi');
        $this->get('/laporan/pertanyaan?hari=6')->assertSee('hanya diketahui Direksi')->assertDontSee('hanya diketahui Pak Andy');
    }

    public function test_identitas_yang_diberikan_di_hari_5_dipakai_di_laporan(): void
    {
        app(ReportVault::class)->setup(self::KEY);
        $this->openDays(1, 2, 3, 4, 5);

        // Hari 1 anonim, tanpa divisi.
        $code = $this->fillDay(null, 1, ['division' => 'Saya tidak bersedia memilih']);
        foreach ([2, 3, 4] as $d) {
            $this->fillDay($code, $d);
        }

        // Hari 5: pertanyaan identitas tampil dan opsional.
        $this->post('/mulai', ['mode' => 'lanjut', 'code' => $code])->assertOk()
            ->assertSee('apakah Anda bersedia memberikan identitas atau divisi Anda');
        $this->submitDay(5, $code, [], ['q11_nama' => 'Bayu', 'q11_divisi' => 'Logistik'])
            ->assertOk()->assertSee('Jawaban Hari 5 tersimpan');

        // Divisi di luar daftar ditolak.
        $other = $this->fillDay(null, 1, ['division' => 'Sales']);
        foreach ([2, 3, 4] as $d) {
            $this->fillDay($other, $d);
        }
        $this->submitDay(5, $other, [], ['q11_divisi' => 'Divisi Palsu'])->assertOk()->assertSee('Pilihan pada divisi tidak valid');

        $this->unlock();
        $this->get("/laporan/karyawan/$code")->assertSee('Bayu')->assertSee('Logistik')->assertSee('diberikan di Hari 5');
        $this->get('/laporan/pertanyaan?hari=5')->assertSee('Bayu · Logistik')->assertDontSee('Bayu · Logistik · Bayu');
        $this->get('/laporan/karyawan')->assertSee('Bayu')->assertSee('Logistik');
    }

    public function test_karyawan_bisa_melihat_dan_merevisi_jawaban_dengan_kode(): void
    {
        app(ReportVault::class)->setup(self::KEY);
        $this->openDays(1, 2, 3, 4, 5, 6);
        $code = $this->fillDay(null, 1, ['name' => 'Rina', 'division' => 'Fleet'], ['q10' => 'Lembur terus']);
        foreach ([2, 3, 4, 5] as $d) {
            $this->fillDay($code, $d);
        }

        // Tombol revisi belum muncul sebelum Hari 6.
        $this->post('/mulai', ['mode' => 'lanjut', 'code' => $code])->assertSee('Hari 6');
        $this->submitDay(6, $code)->assertOk()->assertSee('Lihat &amp; ubah jawaban saya', false);

        // Kode salah ditolak.
        $this->post('/jawaban', ['code' => 'ZZZZZZ'])->assertOk()->assertSee('Kode tidak ditemukan');

        // Dengan kode yang benar, jawaban Hari 1–6 terbuka.
        $this->post('/jawaban', ['code' => strtolower($code)])->assertOk()
            ->assertSee('Jawaban saya')->assertSee('Lembur terus')->assertSee('Rina · Fleet')
            ->assertSee('Ubah jawaban Hari 1')->assertSee('Ubah jawaban Hari 6');

        // Form revisi terisi jawaban lama, termasuk nama & divisi untuk Hari 1.
        $this->post('/jawaban/ubah', ['code' => $code, 'day' => 1])->assertOk()
            ->assertSee('Ubah jawaban Hari 1')->assertSee('Lembur terus')->assertSee('value="Rina"', false);

        // Kirim revisi: jawaban diganti, tidak menambah baris baru.
        $this->submitDay(1, $code, ['revisi' => 1, 'name' => 'Rina Putri', 'division' => 'Fleet'], ['q10' => 'Sudah lebih baik'])
            ->assertOk()->assertSee('Perubahan jawaban Hari 1 sudah tersimpan')->assertSee('Sudah lebih baik');
        $this->assertSame(6, Response::count());
        $this->assertNotNull(Response::where('day', 1)->value('revised_at'));

        // Laporan Direksi memakai jawaban baru dan menandai revisi.
        $this->unlock();
        $this->get("/laporan/karyawan/$code")->assertSee('Rina Putri')->assertSee('Sudah lebih baik')
            ->assertDontSee('Lembur terus')->assertSee('Direvisi');

        // Hari yang sudah ditutup tidak bisa direvisi.
        SurveyDay::whereKey(2)->update(['is_open' => false]);
        $this->post('/jawaban/ubah', ['code' => $code, 'day' => 2])->assertOk()->assertSee('tidak bisa diubah lagi');
        $this->submitDay(2, $code, ['revisi' => 1])->assertOk()->assertSee('sudah ditutup oleh panitia');
    }

    public function test_jawaban_lama_tanpa_salinan_bisa_dibuka_setelah_direksi_membuka_laporan(): void
    {
        $vault = app(ReportVault::class);
        $vault->setup(self::KEY);
        $this->openDays(1);

        // Jawaban yang masuk sebelum fitur revisi ada (tanpa salinan).
        $p = Participant::create(['code' => 'OLD777']);
        Response::create(['participant_id' => $p->id, 'day' => 1, 'payload' => $vault->encrypt([
            'name' => 'Lama', 'division' => 'Fleet', 'answers' => $this->answers(1, ['q10' => 'Catatan lama']),
        ])]);
        foreach ([2, 3, 4, 5, 6] as $d) {
            Response::create(['participant_id' => $p->id, 'day' => $d, 'payload' => $vault->encrypt(['answers' => $this->answers($d)])]);
        }

        $this->post('/jawaban', ['code' => 'OLD777'])->assertOk()->assertSee('belum bisa ditampilkan');

        // Direksi membuka laporan: salinan dibuat otomatis.
        $this->unlock();
        $this->get('/laporan/ringkasan')->assertOk();
        $this->assertNotNull(Response::value('answer_copy'));

        $this->post('/jawaban', ['code' => 'OLD777'])->assertOk()->assertSee('Catatan lama');
    }

    public function test_ekspor_pdf_per_karyawan_dan_zip(): void
    {
        app(ReportVault::class)->setup(self::KEY);
        $this->openDays(1, 2);
        $a = $this->fillDay(null, 1, ['name' => 'Rani', 'division' => 'Fleet']);
        $this->fillDay($a, 2, [], ['q9' => 'Sering']);
        $b = $this->fillDay(null, 1, ['division' => 'Sales']);

        // Tanpa kunci laporan: tidak bisa ekspor.
        $this->post('/laporan/ekspor', ['codes' => [$a]])->assertRedirect('/laporan');

        $this->unlock();
        $this->get('/laporan/karyawan')->assertSee('Ekspor PDF')->assertSee('value="'.$a.'"', false);

        // Satu karyawan: langsung PDF.
        $one = $this->post('/laporan/ekspor', ['codes' => [$a]]);
        $one->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $one->getContent());
        $this->assertStringContainsString("{$a}_rani.pdf", $one->headers->get('Content-Disposition'));

        // Beberapa karyawan: satu ZIP berisi satu PDF per orang.
        $many = $this->post('/laporan/ekspor', ['codes' => [$a, $b, 'TIDAKADA']]);
        $many->assertOk();
        $zipFile = $many->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($zipFile) === true);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
            $this->assertStringStartsWith('%PDF', $zip->getFromIndex($i));
        }
        $zip->close();
        sort($names);
        $expected = ["{$a}_rani.pdf", "{$b}_anonim.pdf"];
        sort($expected);
        $this->assertSame($expected, $names);

        // Tidak ada yang dipilih.
        $this->post('/laporan/ekspor', ['codes' => []])->assertSessionHas('error');
    }

    public function test_daftar_belum_lengkap_dengan_nama_atau_kode_disamarkan(): void
    {
        app(ReportVault::class)->setup(self::KEY);
        $this->openDays(1, 2, 3);
        SurveyDay::whereIn('day', [1, 2, 3])->update(['opened_at' => now()]);

        $joko = $this->fillDay(null, 1, ['name' => 'Joko', 'division' => 'Sales']);
        $this->fillDay($joko, 2);
        $anon = $this->fillDay(null, 1, ['division' => 'Fleet']);
        $done = $this->fillDay(null, 1, ['name' => 'Lengkap', 'division' => 'Tax']);
        $this->fillDay($done, 2);
        $this->fillDay($done, 3);

        $this->unlock();
        $res = $this->get('/laporan/belum-lengkap')->assertOk();
        $res->assertSee('Mengingatkan kembali, berikut rekan-rekan yang belum melengkapi', false);
        $res->assertSee("Joko\nHari ke 3 belum diisi", false);
        $res->assertSee('dengan memasukkan kode pribadi masing-masing', false);
        $res->assertSee(substr($anon, 0, 4)."XX\nHari ke 2 dan 3 belum diisi", false);
        $res->assertDontSee('Lengkap'."\n", false);

        // Teks untuk grup tidak memuat kode lengkap karyawan anonim.
        $text = str($res->getContent())->between('id="teks-pengingat"', '</textarea>');
        $this->assertStringNotContainsString($anon, (string) $text);
    }

    public function test_lupa_kunci_dengan_kode_pemulihan(): void
    {
        $recovery = app(ReportVault::class)->setup(self::KEY);
        $this->openDays(1);
        $this->fillDay(null, 1, ['name' => 'Sari', 'division' => 'IT Software']);

        $this->post('/laporan/lupa', ['recovery' => 'AAAA-BBBB-CCCC-DDDD', 'key' => 'kunci-baru', 'key_confirmation' => 'kunci-baru'])
            ->assertSessionHasErrors('recovery');

        $this->post('/laporan/lupa', ['recovery' => strtolower($recovery), 'key' => 'kunci-baru', 'key_confirmation' => 'kunci-baru'])
            ->assertOk()->assertSee('Kunci baru tersimpan');

        $this->assertNull(app(ReportVault::class)->unlock(self::KEY));
        $this->unlock('kunci-baru')->assertRedirect('/laporan/ringkasan');
        $this->get('/laporan/karyawan')->assertSee('Sari');

        // Kode pemulihan lama tidak berlaku lagi.
        $this->assertNull(app(ReportVault::class)->recover($recovery, 'x-123456'));
    }

    public function test_folder_karyawan_bisa_dibuat_diisi_dan_dihapus(): void
    {
        app(ReportVault::class)->setup(self::KEY);
        $this->openDays(1);
        $rani = $this->fillDay(null, 1, ['name' => 'Rani', 'division' => 'Fleet']);
        $joko = $this->fillDay(null, 1, ['name' => 'Joko', 'division' => 'Sales']);
        $this->openDays(2, 3, 4, 5, 6);
        foreach ([2, 3, 4, 5] as $d) {
            $this->fillDay($rani, $d);
        }
        $this->fillDay($rani, 6, [], ['q9' => 'Ya', 'q9_kontak' => '0812-3456-7890']);

        // Tanpa kunci laporan: folder tidak bisa dibuka atau diubah.
        $this->get('/laporan/folder')->assertRedirect('/laporan');
        $this->post('/laporan/folder', ['name' => 'Rahasia'])->assertRedirect('/laporan');
        $this->assertDatabaseMissing('report_folders', ['name' => 'Rahasia']);

        $this->unlock();
        $unprocessed = Folder::where('is_default', true)->value('id');
        $interview = Folder::where('name', 'To be interviewed')->value('id');

        // Karyawan baru otomatis ada di folder utama.
        $this->get('/laporan/folder')->assertOk()
            ->assertSee('Unprocessed')->assertSee('To be interviewed')->assertSee('Done interview')
            ->assertSee('Rani')->assertSee('Joko');

        // Kolom "Bersedia dihubungi": belum dijawab (Hari 6 belum diisi).
        $this->get('/laporan/folder')->assertSee('Bersedia dihubungi')->assertSee('Belum menjawab')->assertSee('0812-3456-7890');

        // Pindahkan Rani ke "To be interviewed".
        $this->from('/laporan/folder')->post('/laporan/folder/pindah', ['folder_id' => $interview, 'codes' => [$rani]])
            ->assertRedirect('/laporan/folder')->assertSessionHas('status', '1 karyawan dipindahkan ke folder "To be interviewed".');
        $this->get("/laporan/folder?f=$interview")->assertSee('Rani')->assertDontSee('Joko');
        $this->get('/laporan/folder')->assertSee('Joko')->assertDontSee('>Rani<', false);
        $this->get("/laporan/karyawan/$rani")->assertSee('<option value="'.$interview.'" selected', false);
        $this->get('/laporan/karyawan')->assertSee('To be interviewed');

        // Folder buatan sendiri, nama tidak boleh kembar.
        $this->post('/laporan/folder', ['name' => '  Perlu pendampingan  '])->assertSessionHas('status');
        $this->post('/laporan/folder', ['name' => 'perlu pendampingan'])->assertSessionHasErrors('name');
        $own = Folder::where('name', 'Perlu pendampingan')->value('id');
        $this->post("/laporan/folder/$own/ubah", ['rename_name' => 'Pendampingan HR'])->assertSessionHas('status');
        $this->post("/laporan/folder/$own/ubah", ['rename_name' => 'Unprocessed'])->assertSessionHasErrors('rename_name');
        $this->post('/laporan/folder/pindah', ['folder_id' => $own, 'codes' => [$joko]]);
        $this->assertSame($own, Participant::where('code', $joko)->value('folder_id'));

        // Hapus folder: isinya kembali ke folder utama. Folder utama tidak bisa dihapus.
        $this->post("/laporan/folder/$own/hapus")->assertSessionHas('status');
        $this->assertDatabaseMissing('report_folders', ['id' => $own]);
        $this->assertNull(Participant::where('code', $joko)->value('folder_id'));
        $this->get('/laporan/folder')->assertSee('Joko');
        $this->post("/laporan/folder/$unprocessed/hapus")->assertSessionHas('error');
        $this->assertDatabaseHas('report_folders', ['id' => $unprocessed]);

        // Kembali ke folder utama.
        $this->post('/laporan/folder/pindah', ['folder_id' => $unprocessed, 'codes' => [$rani]]);
        $this->assertNull(Participant::where('code', $rani)->value('folder_id'));
    }
}
