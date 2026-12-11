<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Folder untuk Direksi mengelompokkan karyawan (mis. akan diinterview, selesai interview).
 * Folder bawaan (is_default) menampung karyawan yang belum dimasukkan ke folder mana pun.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_folders', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::table('participants', function (Blueprint $table) {
            $table->foreignId('folder_id')->nullable()->after('copy_salt')
                ->constrained('report_folders')->nullOnDelete();
        });

        $now = now();
        DB::table('report_folders')->insert([
            ['name' => 'Unprocessed', 'position' => 1, 'is_default' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'To be interviewed', 'position' => 2, 'is_default' => false, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Done interview', 'position' => 3, 'is_default' => false, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('folder_id');
        });
        Schema::dropIfExists('report_folders');
    }
};
