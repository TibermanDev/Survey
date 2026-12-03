<?php

namespace App\Services;

use App\Models\Participant;

/**
 * Salinan jawaban yang dikunci dengan kode karyawan, agar karyawan bisa
 * melihat dan merevisi jawabannya sendiri.
 *
 * Catatan kerahasiaan: siapa pun yang tahu kode seorang karyawan bisa membuka
 * salinan ini. Salinan untuk Direksi (ReportVault) tetap terpisah.
 */
class AnswerCopy
{
    // Lebih ringan dari kunci Direksi, karena dihitung untuk tiap karyawan saat salinan dibuat ulang.
    private const ITERATIONS = 20000;

    /** Kunci turunan dari kode karyawan (dihitung sekali per permintaan). */
    public static function keyFor(Participant $participant): string
    {
        if (! $participant->copy_salt) {
            $participant->forceFill(['copy_salt' => base64_encode(random_bytes(16))])->save();
        }

        return hash_pbkdf2('sha256', $participant->code, base64_decode($participant->copy_salt), self::ITERATIONS, 32, true);
    }

    /**
     * Membuat salinan untuk jawaban lama yang belum punya salinan (masuk sebelum
     * fitur revisi ada). Hanya bisa dijalankan saat kunci rahasia Direksi terbuka.
     * Dibatasi waktunya; sisanya dilanjutkan saat laporan dibuka berikutnya.
     */
    public static function backfill(ReportVault $vault, string $secret, int $maxSeconds = 15): int
    {
        $started = microtime(true);
        $done = 0;
        $keys = [];

        $pending = \App\Models\Response::with('participant')->whereNull('answer_copy')->orderBy('participant_id')->get();
        foreach ($pending as $response) {
            if (microtime(true) - $started > $maxSeconds) {
                break;
            }
            $payload = $vault->decrypt($response->payload, $secret);
            if ($payload === null) {
                continue;
            }
            $keys[$response->participant_id] ??= self::keyFor($response->participant);
            $response->forceFill(['answer_copy' => self::lock($payload, $keys[$response->participant_id])])->saveQuietly();
            $done++;
        }

        return $done;
    }

    public static function lock(array $payload, string $key): string
    {
        return base64_encode(Aes::encrypt(json_encode($payload), $key));
    }

    public static function open(?string $copy, string $key): ?array
    {
        if (! $copy) {
            return null;
        }
        $plain = Aes::decrypt(base64_decode($copy), $key);

        return $plain === null ? null : json_decode($plain, true);
    }
}
