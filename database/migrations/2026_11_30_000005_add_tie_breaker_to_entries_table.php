<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entries', function (Blueprint $table) {
            $table->decimal('tie_breaker_points', 6, 2)->default(0)->after('status');
            $table->string('tie_breaker_note')->nullable()->after('tie_breaker_points');
        });
    }

    public function down(): void
    {
        Schema::table('entries', function (Blueprint $table) {
            $table->dropColumn(['tie_breaker_points', 'tie_breaker_note']);
        });
    }
};
