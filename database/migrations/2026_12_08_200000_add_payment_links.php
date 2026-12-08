<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Iteración 7: liga de pago (tarjeta) como tercer canal para votar (ADR 0016). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_requests', function (Blueprint $table) {
            $table->string('payment_link_id')->nullable()->unique();
            $table->string('payment_url', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payment_requests', function (Blueprint $table) {
            $table->dropUnique(['payment_link_id']);
            $table->dropColumn(['payment_link_id', 'payment_url']);
        });
    }
};
