<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('creator_profiles', function (Blueprint $table) {
            $table->json('languages')->nullable();
            $table->json('platform_followers')->nullable();
            $table->json('niches')->nullable();
            $table->json('promotion_markets')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('creator_profiles', fn (Blueprint $table) => $table->dropColumn(['languages', 'platform_followers', 'niches', 'promotion_markets']));
    }
};
