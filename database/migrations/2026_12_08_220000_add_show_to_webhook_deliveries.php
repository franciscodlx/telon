<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Iteración 9 (ADR 0018): avisos repetidos por función, para los números que ve la sala. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_deliveries', function (Blueprint $table) {
            $table->string('show_id')->nullable()->index();
            // Reentregas con el mismo webhook-id que la bandeja descartó sin procesar.
            $table->unsignedInteger('repeats')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('webhook_deliveries', function (Blueprint $table) {
            $table->dropIndex(['show_id']);
            $table->dropColumn(['show_id', 'repeats']);
        });
    }
};
