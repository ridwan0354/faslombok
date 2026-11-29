<?php

use App\Models\Group;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $renames = [
            'CKR' => 'TPQ Nasrullah',
            'SDK' => 'TPQ Baiturrahman',
            'MTR' => 'TPQ Darrul Ilmi',
            'NRM' => 'TPQ Al-Hidayah',
            'PRY' => 'TPQ Waker Cahaya Insani',
            'SLG' => 'TPQ Miftahul Khoir',
        ];

        foreach ($renames as $code => $newName) {
            Group::where('code', $code)->update(['name' => $newName]);
        }
    }

    public function down(): void
    {
        // Keep updated TPQ group names intact
    }
};
