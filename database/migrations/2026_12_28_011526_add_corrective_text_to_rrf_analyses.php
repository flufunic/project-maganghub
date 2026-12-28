<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rrf_analyses', fn (Blueprint $t) => $t->text('corrective_text')->nullable());
    }

    public function down(): void
    {
        Schema::table('rrf_analyses', fn (Blueprint $t) => $t->dropColumn('corrective_text'));
    }
};
