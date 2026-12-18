<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('mtc_weekly_notes', function (Blueprint $table) {
            $table->unsignedBigInteger('cost_spare')->nullable()->after('cost_overtime');
        });
    }

    public function down(): void
    {
        Schema::table('mtc_weekly_notes', function (Blueprint $table) {
            $table->dropColumn('cost_spare');
        });
    }
};
