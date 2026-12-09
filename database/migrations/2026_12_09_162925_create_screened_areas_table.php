<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per county whose businesses were screened, so the map can tell "nothing flagged here"
 * apart from "never checked".
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('screened_areas', function (Blueprint $table) {
            $table->id();
            $table->char('state', 2);
            $table->char('county_fips', 3);
            $table->string('name');
            $table->decimal('south', 9, 6);
            $table->decimal('west', 9, 6);
            $table->decimal('north', 9, 6);
            $table->decimal('east', 9, 6);
            $table->unsignedInteger('businesses_checked');
            $table->unsignedInteger('flagged');
            $table->timestamp('screened_at');
            $table->timestamps();

            $table->unique(['state', 'county_fips']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('screened_areas');
    }
};
