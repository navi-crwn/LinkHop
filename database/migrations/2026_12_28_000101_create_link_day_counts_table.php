<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// How many links an account made on a day. The daily allowance is read from here, not from the links that still exist:
// deleting a link does not hand the allowance back. Rows older than a week are removed by privacy:prune.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('link_day_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('created')->default(0);
            $table->unique(['user_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('link_day_counts');
    }
};
