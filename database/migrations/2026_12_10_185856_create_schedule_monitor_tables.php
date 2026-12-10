<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitored_scheduled_tasks', function (Blueprint $blueprint): void {
            $blueprint->bigIncrements('id');

            $blueprint->string('name');
            $blueprint->string('type')->nullable();
            $blueprint->string('cron_expression');
            $blueprint->string('timezone')->nullable();
            $blueprint->string('ping_url')->nullable();

            $blueprint->dateTime('last_started_at')->nullable();
            $blueprint->dateTime('last_finished_at')->nullable();
            $blueprint->dateTime('last_failed_at')->nullable();
            $blueprint->dateTime('last_skipped_at')->nullable();

            $blueprint->dateTime('registered_on_oh_dear_at')->nullable();
            $blueprint->dateTime('last_pinged_at')->nullable();
            $blueprint->integer('grace_time_in_minutes');

            $blueprint->timestamps();
        });

        Schema::create('monitored_scheduled_task_log_items', function (Blueprint $blueprint): void {
            $blueprint->bigIncrements('id');

            $blueprint->unsignedBigInteger('monitored_scheduled_task_id');
            $blueprint
                ->foreign('monitored_scheduled_task_id', 'fk_scheduled_task_id')
                ->references('id')
                ->on('monitored_scheduled_tasks')
                ->cascadeOnDelete();

            $blueprint->string('type');

            $blueprint->json('meta')->nullable();

            $blueprint->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitored_scheduled_task_log_items');
        Schema::dropIfExists('monitored_scheduled_tasks');
    }
};
