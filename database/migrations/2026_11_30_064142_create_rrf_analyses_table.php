<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rrf_analyses', function (Blueprint $table) {
            $table->id();

            // Satu RRF = satu analisa. Tanpa foreign key supaya tidak bergantung tipe kolom rrf.id.
            $table->unsignedBigInteger('rrf_id')->unique();

            // Klasifikasi (List Problem Internal)
            $table->string('jenis_problem', 10)->nullable();   // baru | berulang
            $table->string('faktor', 10)->nullable();          // internal | eksternal
            $table->string('kategori_4m', 15)->nullable();     // man | machine | material | method | environment
            $table->text('temporary_action')->nullable();

            // 5 Why
            $table->text('why_1')->nullable();
            $table->text('why_2')->nullable();
            $table->text('why_3')->nullable();
            $table->text('why_4')->nullable();
            $table->text('why_5')->nullable();
            $table->text('root_cause')->nullable();

            // Countermeasure 5W+1H
            $table->text('cm_what')->nullable();
            $table->text('cm_why')->nullable();
            $table->text('cm_where')->nullable();
            $table->text('cm_when')->nullable();
            $table->text('cm_who')->nullable();
            $table->text('cm_how')->nullable();

            // Tindak lanjut & evaluasi
            $table->string('pic_followup')->nullable();
            $table->date('target_selesai')->nullable();
            $table->text('evaluasi')->nullable();
            $table->string('hasil', 20)->nullable();           // efektif | belum_efektif

            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rrf_analyses');
    }
};