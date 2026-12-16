<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The incidents of the health checks and the scheduled tasks, one per problem from its start to its recovery, and
 * the entries of each one's timeline (SOC-100).
 */
return new class extends Migration
{
    /**
     * Run the migrations. `active_key` names the problem while it lasts and is null once it recovers, so its unique
     * index allows one active incident per problem and any number of past ones.
     */
    public function up(): void
    {
        Schema::create('monitoring_incidents', function (Blueprint $blueprint): void {
            $blueprint->id();

            $blueprint->string('target_type', 32);

            $blueprint->string('target_key');

            $blueprint->string('subject')->nullable();

            $blueprint->string('kind', 16);

            $blueprint->string('severity', 16);

            $blueprint->string('status', 16);

            $blueprint->text('message')->nullable();

            $blueprint->string('active_key', 600)->nullable()->unique();

            $blueprint->timestamp('opened_at');

            $blueprint->timestamp('acknowledged_at')->nullable();

            $blueprint->foreignId('acknowledged_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $blueprint->timestamp('resolved_at')->nullable();

            $blueprint->foreignId('resolved_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $blueprint->timestamp('recovered_at')->nullable()->index();

            $blueprint->string('notified_severity', 16)->nullable();

            $blueprint->timestamp('resolution_notified_at')->nullable();

            $blueprint->timestamps();

            $blueprint->index(['status', 'opened_at']);

            $blueprint->index(['target_type', 'target_key', 'opened_at']);
        });

        Schema::create('monitoring_incident_events', function (Blueprint $blueprint): void {
            $blueprint->id();

            $blueprint->foreignId('monitoring_incident_id')
                ->constrained('monitoring_incidents')
                ->cascadeOnDelete();

            $blueprint->string('type', 32);

            $blueprint->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $blueprint->string('severity', 16)->nullable();

            $blueprint->text('message')->nullable();

            $blueprint->timestamp('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitoring_incident_events');

        Schema::dropIfExists('monitoring_incidents');
    }
};
