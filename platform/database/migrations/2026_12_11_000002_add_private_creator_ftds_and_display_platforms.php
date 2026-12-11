<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('creator_profiles', function (Blueprint $table) {
            $table->unsignedInteger('historical_ftds')->nullable();
            $table->json('directory_platforms')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('creator_profiles', fn (Blueprint $table) => $table->dropColumn(['historical_ftds', 'directory_platforms']));
    }
};
