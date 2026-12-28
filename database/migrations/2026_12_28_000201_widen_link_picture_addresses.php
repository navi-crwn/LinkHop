<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The link form takes picture addresses of up to 500 characters (ManageLinkRequest); the columns held 255, so a longer
 * one ended in a database error. SQLite has no length on text and is left alone: changing a column there rebuilds the
 * whole table, and dropping the old copy would take the clicks with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }
        Schema::table('links', function (Blueprint $table) {
            $table->string('custom_image_url', 500)->nullable()->change();
            $table->string('qr_logo_url', 500)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Not narrowed again: that would cut addresses that are stored by now.
    }
};
