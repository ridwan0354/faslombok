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
            $table->string('area_name')->nullable()->after('name');
        });

        $defaults = [
            'AMP' => 'Ampenan',
            'MTR' => 'Mataram',
            'CKR' => 'Cakranegara',
            'SDK' => 'Sandik',
            'PRY' => 'Praya',
            'PGT' => 'Pagutan',
            'PRM' => 'Perumnas',
            'NRM' => 'Narmada',
            'SLG' => 'Selong',
        ];

        foreach ($defaults as $code => $area) {
            DB::table('groups')
                ->where('code', $code)
                ->whereNull('area_name')
                ->update(['area_name' => $area]);
        }
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn('area_name');
        });
    }
};
