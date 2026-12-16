<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('set_top_boxes') && !Schema::hasColumn('set_top_boxes', 'is_temporary')) {
            Schema::table('set_top_boxes', function (Blueprint $table) {
                $table->boolean('is_temporary')->default(false)->after('barcode_number')->index();
            });
        }

        // Seed persistent temporary barcode counter in settings without overwriting an existing value
        if (Schema::hasTable('settings')) {
            $maxExisting = 0;
            if (Schema::hasTable('set_top_boxes')) {
                $existingTempCodes = DB::table('set_top_boxes')
                    ->where('barcode_number', 'like', 'T%')
                    ->pluck('barcode_number');

                foreach ($existingTempCodes as $code) {
                    if (preg_match('/^T(\d+)$/i', trim((string) $code), $matches)) {
                        $num = (int) $matches[1];
                        if ($num > $maxExisting) {
                            $maxExisting = $num;
                        }
                    }
                }
            }

            DB::table('settings')->insertOrIgnore([
                'key' => 'temp_barcode_counter',
                'value' => (string) $maxExisting,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('set_top_boxes') && Schema::hasColumn('set_top_boxes', 'is_temporary')) {
            Schema::table('set_top_boxes', function (Blueprint $table) {
                $table->dropColumn('is_temporary');
            });
        }
    }
};
