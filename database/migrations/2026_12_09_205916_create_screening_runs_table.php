<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One screening of one county, started from the app, with how far it has got.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('screening_runs', function (Blueprint $table) {
            $table->id();
            $table->char('state', 2);
            $table->char('county_fips', 3);
            $table->string('county_name');
            $table->string('status', 20);
            $table->string('stage')->nullable();
            $table->unsignedTinyInteger('progress')->nullable();
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['state', 'county_fips', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('screening_runs');
    }
};
