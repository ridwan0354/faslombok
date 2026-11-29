<?php

use App\Models\Competition;
use App\Models\GradeLevel;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        GradeLevel::query()->each(function (GradeLevel $grade) {
            if (str_contains($grade->name, 'SD/MI')) {
                $grade->name = str_replace('SD/MI', 'SD', $grade->name);
                $grade->save();
            }
        });

        Competition::query()->each(function (Competition $comp) {
            if ($comp->eligibility_rule && str_contains($comp->eligibility_rule, 'SD/MI')) {
                $comp->eligibility_rule = str_replace('SD/MI', 'SD', $comp->eligibility_rule);
                $comp->save();
            }
        });
    }

    public function down(): void
    {
        // Non-destructive label simplification
    }
};
