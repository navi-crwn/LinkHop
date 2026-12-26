<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('abuse_reports')) {
            return; // shared with BioHop: the hub creates it too, so either may come first
        }
        Schema::create('abuse_reports', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->nullable();
            $table->text('url')->nullable();
            $table->string('email')->nullable();
            $table->text('reason');
            $table->string('ip_address', 45)->nullable();
            $table->string('status')->default('open');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abuse_reports');
    }
};
