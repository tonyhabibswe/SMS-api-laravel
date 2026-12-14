<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The curve AVERAGE_BASED stood for: 1 point from a class average of 80, 2
     * from 75, 3 from 70 and 4 below that.
     */
    private const AVERAGE_BASED_CURVE = [
        'type' => 'CLASS_AVERAGE',
        'rules' => [
            ['min' => 80, 'points' => 1],
            ['min' => 75, 'points' => 2],
            ['min' => 70, 'points' => 3],
        ],
        'otherwise' => 4,
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // A section's curve becomes its settings, which the instructor can
        // change, instead of the name of a fixed algorithm: null for no curve,
        // otherwise {type, ...} as App\Services\Curves\Curve describes. Sections
        // on AVERAGE_BASED keep the same points.
        Schema::table('course_sections', function (Blueprint $table) {
            $table->json('curve')->nullable()->after('time');
        });

        DB::table('course_sections')
            ->where('curve_algorithm', 'AVERAGE_BASED')
            ->update(['curve' => json_encode(self::AVERAGE_BASED_CURVE)]);

        Schema::table('course_sections', function (Blueprint $table) {
            $table->dropColumn('curve_algorithm');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_sections', function (Blueprint $table) {
            $table->string('curve_algorithm', 50)
                ->nullable()
                ->after('time')
                ->comment('Curve algorithm to apply: NULL (no curve), AVERAGE_BASED, BELL_CURVE, etc.');
        });

        // AVERAGE_BASED was the only curve, so every curve goes back to it
        DB::table('course_sections')
            ->whereNotNull('curve')
            ->update(['curve_algorithm' => 'AVERAGE_BASED']);

        Schema::table('course_sections', function (Blueprint $table) {
            $table->dropColumn('curve');
        });
    }
};
