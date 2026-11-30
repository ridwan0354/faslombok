<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->string('teacher_access_token', 64)->nullable()->unique()->after('code');
            $table->boolean('teacher_can_edit')->default(true)->after('teacher_access_token');
        });

        // Generate unique teacher portal tokens for all existing groups
        DB::table('groups')->select('id', 'teacher_access_token')->orderBy('id')->chunkById(100, function ($groups) {
            foreach ($groups as $group) {
                if (empty($group->teacher_access_token)) {
                    DB::table('groups')
                        ->where('id', $group->id)
                        ->update(['teacher_access_token' => bin2hex(random_bytes(16))]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropUnique(['teacher_access_token']);
            $table->dropColumn(['teacher_access_token', 'teacher_can_edit']);
        });
    }
};
