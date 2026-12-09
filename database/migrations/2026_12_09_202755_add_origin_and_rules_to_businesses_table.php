<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Businesses can also be added by members or found by AI research, not only flagged by screening.
 * Those are never screened, so they have no county or screening date of their own.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('origin', 20)->default('screening')->index();
            // The rule values in `flags`, as a flat list the database can filter on.
            $table->json('rules')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('county_fips', 3)->nullable()->change();
            $table->timestamp('screened_at')->nullable()->change();
        });

        DB::table('businesses')->orderBy('id')->each(function (object $business): void {
            $flags = json_decode((string) $business->flags, true);

            DB::table('businesses')->where('id', $business->id)->update([
                'rules' => json_encode(array_values(array_unique(array_column(is_array($flags) ? $flags : [], 'rule')))),
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('added_by');
            $table->dropIndex(['origin']);
            $table->dropColumn(['origin', 'rules', 'notes']);
        });
    }
};
