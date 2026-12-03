<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Every announcement can be closed now, so the flag that kept some of them coming back is
     * gone.
     */
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $blueprint): void {
            $blueprint->dropColumn('is_dismissible');
        });
    }

    /**
     * Reverse the migrations. The restored flag marks every announcement as dismissible, as they all are.
     */
    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $blueprint): void {
            $blueprint->boolean('is_dismissible')->default(true)->after('button_url');
        });
    }
};
