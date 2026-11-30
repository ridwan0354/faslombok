<?php

use App\Models\RatingOption;
use App\Models\Rubric;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Rubric::query()->chunkById(50, function ($rubrics) {
            foreach ($rubrics as $rubric) {
                RatingOption::updateOrCreate(
                    ['rubric_id' => $rubric->id, 'label' => 'Sangat Baik'],
                    ['numeric_value' => 100.0, 'sort_order' => 1]
                );
                RatingOption::updateOrCreate(
                    ['rubric_id' => $rubric->id, 'label' => 'Baik'],
                    ['numeric_value' => 85.0, 'sort_order' => 2]
                );
                RatingOption::updateOrCreate(
                    ['rubric_id' => $rubric->id, 'label' => 'Cukup'],
                    ['numeric_value' => 70.0, 'sort_order' => 3]
                );
                RatingOption::updateOrCreate(
                    ['rubric_id' => $rubric->id, 'label' => 'Kurang'],
                    ['numeric_value' => 50.0, 'sort_order' => 4]
                );
            }
        });
    }

    public function down(): void
    {
        // Keep 4-tier rating options intact
    }
};
