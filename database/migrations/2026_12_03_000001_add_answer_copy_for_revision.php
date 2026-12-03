<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi jawaban oleh karyawan: selain salinan untuk Direksi (kunci publik),
 * setiap jawaban juga disimpan dalam salinan yang dikunci dengan kode karyawan,
 * sehingga karyawan bisa melihat dan mengubah jawabannya sendiri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->string('copy_salt', 64)->nullable()->after('code');
        });

        Schema::table('responses', function (Blueprint $table) {
            $table->text('answer_copy')->nullable()->after('payload');
            $table->timestamp('revised_at')->nullable()->after('answer_copy');
        });
    }

    public function down(): void
    {
        Schema::table('responses', function (Blueprint $table) {
            $table->dropColumn(['answer_copy', 'revised_at']);
        });
        Schema::table('participants', function (Blueprint $table) {
            $table->dropColumn('copy_salt');
        });
    }
};
