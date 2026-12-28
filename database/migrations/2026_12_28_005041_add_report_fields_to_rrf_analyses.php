<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rrf_analyses', function (Blueprint $t) {
            $t->string('part_name')->nullable();
            $t->string('part_no')->nullable();
            $t->json('corrective')->nullable();
            $t->text('preventive_text')->nullable();
            $t->json('preventive_foto')->nullable();
            $t->text('berulang_text')->nullable();
            $t->json('berulang_foto')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rrf_analyses', fn (Blueprint $t) => $t->dropColumn([
            'part_name', 'part_no', 'corrective', 'preventive_text', 'preventive_foto', 'berulang_text', 'berulang_foto',
        ]));
    }
};
