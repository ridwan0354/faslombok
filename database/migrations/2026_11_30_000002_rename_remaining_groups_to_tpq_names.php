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
            'PGT' => 'TPQ Fatahillah',
            'AMP' => 'TPQ Uswatun Hasanah',
            'MTR' => 'TPQ Darrul Ilmi',
            'PRM' => 'TPQ Uswatun Hasanah',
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
        // Preserve official TPQ group names
    }
};
