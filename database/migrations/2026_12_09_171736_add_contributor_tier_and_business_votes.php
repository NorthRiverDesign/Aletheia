<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Members vote; contributors, a tier admins grant, may also propose vectors and targets. Flagged
 * businesses take upvotes like vectors and targets do.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_contributor')->default(false)->after('is_admin');
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->unsignedInteger('votes_count')->default(0)->after('flag_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_contributor');
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('votes_count');
        });
    }
};
