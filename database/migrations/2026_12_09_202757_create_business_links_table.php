<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * People, organizations and addresses tied to a business. `match_key` is the normalized name or
 * address, so two businesses naming the same one connect. The street columns locate an address,
 * or an organization when its address is known.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('business_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deep_dive_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->string('role', 80)->nullable();
            $table->string('name');
            $table->string('match_key');
            $table->string('street')->nullable();
            $table->string('city')->nullable();
            $table->char('state', 2)->nullable();
            $table->string('zip5', 5)->nullable();
            $table->text('detail')->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->string('origin', 20);
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'kind', 'match_key']);
            $table->index(['kind', 'match_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('business_links');
    }
};
