<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Iteración 8: encargos del público (ADR 0017). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_requests', function (Blueprint $table) {
            $table->string('wish', 120)->nullable();
            $table->index(['chapter_id', 'paid']);
        });
        Schema::table('chapters', function (Blueprint $table) {
            $table->string('wish', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('chapters', function (Blueprint $table) {
            $table->dropColumn('wish');
        });
        Schema::table('payment_requests', function (Blueprint $table) {
            $table->dropIndex(['chapter_id', 'paid']);
            $table->dropColumn('wish');
        });
    }
};
