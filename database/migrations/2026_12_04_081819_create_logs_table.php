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
        Schema::create('logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestamp('timestamp');
            $table->string('source_server');
            $table->string('log_type');
            $table->string('severity');
            $table->string('source_ip');
            $table->unsignedInteger('destination_port')->nullable();
            $table->string('event_type');
            $table->longText('raw_message');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('timestamp');
            $table->index('source_server');
            $table->index('log_type');
            $table->index('severity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('logs');
    }
};
