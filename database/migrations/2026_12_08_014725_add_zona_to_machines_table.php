<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $t) {
            $t->string('zona', 10)->nullable()->after('no_kontrol')->index();
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $t) {
            $t->dropIndex(['zona']);
            $t->dropColumn('zona');
        });
    }
};