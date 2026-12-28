<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One confirmed CSV import: who is working on it, and how far it got. A second click finds the import running or done,
// and an import that was cut off goes on after the last row it finished. Removed after a day by idempotency:prune.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('link_import_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 40);
            $table->boolean('allow_duplicates')->default(false);
            $table->unsignedInteger('last_line')->default(0);
            $table->unsignedInteger('created')->default(0);
            // {"line": "why it was skipped"}
            $table->mediumText('skipped')->nullable();
            $table->string('worker', 40)->nullable();
            $table->timestamp('running_until')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'token']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('link_import_runs');
    }
};
