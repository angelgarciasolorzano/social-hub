<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The default value files every existing announcement under new features.
     */
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $blueprint): void {
            $blueprint->string('category', 32)->default('feature')->after('type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $blueprint): void {
            $blueprint->dropColumn('category');
        });
    }
};
