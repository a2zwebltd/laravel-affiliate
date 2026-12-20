<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_clicks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('partner_user_id');
            $table->date('day');
            $table->string('landing_path', 255);
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamps();

            $table->unique(['partner_user_id', 'day', 'landing_path'], 'affiliate_clicks_partner_day_path_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_clicks');
    }
};
