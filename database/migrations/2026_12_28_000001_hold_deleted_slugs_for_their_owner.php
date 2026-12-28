<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| retired_slugs held the names of expired guest links. The name of a member's deleted link is now held too: for other
| people, not for the member (`user_id`, emptied when the account goes). `guest` keeps the "guest link has expired"
| page for guest links only; every row so far is one.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('retired_slugs', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->boolean('guest')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('retired_slugs', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
            $table->dropColumn(['user_id', 'guest']);
        });
    }
};
