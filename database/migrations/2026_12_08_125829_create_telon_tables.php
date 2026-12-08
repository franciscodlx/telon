<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Esquema de Telón. Las fechas son segundos Unix (UTC) en enteros: comparaciones exactas en SQLite.
 * Las llaves únicas son la última barrera de la idempotencia (ADR 0002 y 0003).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shows', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('title', 120);
            $table->text('premise');
            $table->unsignedInteger('vote_price_cents');
            $table->unsignedTinyInteger('max_chapters');
            $table->unsignedInteger('vote_seconds')->nullable();
            $table->unsignedInteger('goal_cents')->nullable();
            $table->string('status', 16);
            $table->unsignedBigInteger('created_at');
        });

        Schema::create('chapters', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('show_id');
            $table->unsignedTinyInteger('number');
            $table->string('title');
            $table->text('text');
            $table->json('options');
            $table->string('status', 16);
            $table->unsignedBigInteger('voting_ends_at')->nullable();
            $table->unsignedInteger('goal_cents')->nullable();
            $table->char('decided_key', 1)->nullable();
            $table->string('close_reason', 16)->nullable();
            $table->unsignedBigInteger('created_at');
            $table->foreign('show_id')->references('id')->on('shows')->cascadeOnDelete();
            $table->unique(['show_id', 'number']);
            $table->index(['status', 'voting_ends_at']);
        });

        Schema::create('payment_requests', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('show_id');
            $table->string('chapter_id');
            $table->char('option_key', 1);
            $table->string('channel', 16);
            $table->unsignedInteger('amount_cents');
            $table->string('num_ref', 7);
            $table->string('codi_qr_id')->nullable()->unique();
            $table->string('provider_transaction_id')->nullable()->unique();
            $table->text('qr_string')->nullable();
            $table->string('phone_masked', 16)->nullable();
            $table->boolean('paid')->default(false);
            $table->unsignedBigInteger('expires_at');
            $table->unsignedBigInteger('created_at');
            $table->foreign('chapter_id')->references('id')->on('chapters')->cascadeOnDelete();
            $table->index(['chapter_id', 'option_key', 'channel']);
            $table->index('expires_at');
        });

        // Libro de cargos: la llave es el transactionId de Pey. Un cargo cuenta una sola vez.
        Schema::create('charges', function (Blueprint $table) {
            $table->string('transaction_id')->primary();
            $table->string('payment_request_id');
            $table->string('show_id');
            $table->string('chapter_id');
            $table->char('option_key', 1);
            $table->unsignedInteger('amount_cents');
            $table->string('channel', 16);
            $table->boolean('late');
            $table->unsignedBigInteger('paid_at');
            $table->unsignedBigInteger('recorded_at');
            $table->index(['chapter_id', 'late']);
            $table->index('show_id');
        });

        // Bandeja de entrada: cada entrega de webhook se procesa una vez (por webhook-id).
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->string('delivery_id')->primary();
            $table->string('event_type');
            $table->string('outcome', 16);
            $table->unsignedBigInteger('received_at');
        });

        // Bitácora de hechos publicados: la pantalla se pone al día al reconectar.
        Schema::create('show_events', function (Blueprint $table) {
            $table->id();
            $table->string('show_id');
            $table->string('type', 40);
            $table->json('payload');
            $table->unsignedBigInteger('occurred_at');
            $table->index(['show_id', 'id']);
        });

        // Estado del simulador de Pey (ADR 0004). Nunca se usa en modo live.
        Schema::create('sim_charges', function (Blueprint $table) {
            $table->string('ref')->primary();
            $table->string('channel', 4);
            $table->unsignedInteger('amount_cents');
            $table->string('concept');
            $table->string('num_ref', 7);
            $table->json('metadata');
            $table->string('transaction_id')->nullable();
            $table->unsignedBigInteger('created_at');
        });

        Schema::create('sim_transactions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('ref');
            $table->unsignedInteger('amount_cents');
            $table->json('metadata');
            $table->unsignedBigInteger('paid_at');
            $table->index('ref');
        });
    }

    public function down(): void
    {
        foreach (['sim_transactions', 'sim_charges', 'show_events', 'webhook_deliveries', 'charges', 'payment_requests', 'chapters', 'shows'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
