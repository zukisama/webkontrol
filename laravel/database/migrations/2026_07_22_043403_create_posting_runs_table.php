<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('posting_runs', function (Blueprint $table) {
            $table->id();
            $table->string('group_name')->nullable();
            $table->string('title')->nullable();
            $table->string('slug')->nullable()->index();
            $table->dateTime('release_date')->nullable();
            $table->unsignedInteger('media_count')->default(0);
            $table->unsignedInteger('success_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('google_sheet_success_count')->default(0);
            $table->string('status', 40)->default('queued')->index();
            $table->json('success_links')->nullable();
            $table->json('skipped_sites')->nullable();
            $table->json('error_messages')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('posting_runs');
    }
};
