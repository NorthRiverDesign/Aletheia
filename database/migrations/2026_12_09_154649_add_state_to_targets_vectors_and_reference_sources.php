<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A U.S. state (postal code) for targets, and for vectors and catalog datasets that only apply
 * there. Null means national, so existing rows keep working as before.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('targets', function (Blueprint $table) {
            $table->char('state', 2)->nullable()->after('region')->index();
        });

        Schema::table('vectors', function (Blueprint $table) {
            $table->char('state', 2)->nullable()->after('category')->index();
        });

        Schema::table('reference_sources', function (Blueprint $table) {
            $table->char('state', 2)->nullable()->after('target_id')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['targets', 'vectors', 'reference_sources'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['state']);
                $table->dropColumn('state');
            });
        }
    }
};
