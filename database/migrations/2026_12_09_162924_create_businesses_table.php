<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Businesses that matched a fraud-vector screening rule. Everything else in the public datasets is
 * screened in memory and never stored.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_key')->index();
            $table->string('address');
            $table->string('city')->nullable();
            $table->char('state', 2);
            $table->string('zip5', 5)->nullable();
            // The screened area the business was found in, which may differ from its mailing address.
            $table->char('county_fips', 3);
            $table->string('address_key')->index();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->json('records');
            $table->json('flags');
            $table->unsignedTinyInteger('flag_count')->default(0)->index();
            $table->timestamp('screened_at');
            $table->foreignId('target_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['name_key', 'address_key']);
            $table->index(['latitude', 'longitude']);
            $table->index(['state', 'county_fips']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('businesses');
    }
};
