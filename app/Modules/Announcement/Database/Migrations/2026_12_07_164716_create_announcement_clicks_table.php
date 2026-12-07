<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Each user counts once per announcement: only the first click on its button is kept.
     */
    public function up(): void
    {
        Schema::create('announcement_clicks', function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->foreignId('announcement_id')->constrained('announcements')->cascadeOnDelete();
            $blueprint->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $blueprint->timestamp('created_at')->nullable();

            $blueprint->unique(['announcement_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('announcement_clicks');
    }
};
