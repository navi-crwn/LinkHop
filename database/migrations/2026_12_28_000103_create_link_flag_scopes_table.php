<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// LinkHop's own notes on a row of the shared abuse_flags table (App\Support\LinkModeration): which addresses the finding
// was about, as keyed hashes, and what the owner had chosen before a moderator stepped in. abuse_flags itself is not
// changed, so BioHop and the hub read it as before.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('link_flag_scopes', function (Blueprint $table) {
            $table->unsignedBigInteger('flag_id')->primary();
            $table->json('destinations');
            $table->json('signals')->nullable();
            $table->string('before', 20)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('link_flag_scopes');
    }
};
