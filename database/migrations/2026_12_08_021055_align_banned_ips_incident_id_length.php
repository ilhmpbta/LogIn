<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banned_ips', function (Blueprint $table) {
            $table->dropForeign(['incident_id']);
            $table->string('incident_id', 32)->nullable()->change();
            $table->foreign('incident_id')
                ->references('incident_id')
                ->on('incidents')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('banned_ips', function (Blueprint $table) {
            $table->dropForeign(['incident_id']);
            $table->string('incident_id', 16)->nullable()->change();
            $table->foreign('incident_id')
                ->references('incident_id')
                ->on('incidents')
                ->nullOnDelete();
        });
    }
};
