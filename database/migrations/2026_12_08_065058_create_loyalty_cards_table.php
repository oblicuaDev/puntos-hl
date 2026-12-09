<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tarjeta digital del plan (HL-30 a HL-34): una por paciente. El QR de la
 * tarjeta apunta a /tarjeta/{public_token}, un token opaco que no revela la
 * cédula ni el teléfono y que se puede regenerar para invalidar el QR
 * anterior. wallet_object_id queda en null hasta que el paciente agrega la
 * tarjeta a Google Wallet por primera vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('public_token', 64)->unique();
            $table->timestamp('token_regenerated_at')->nullable();
            $table->string('wallet_object_id')->nullable()->unique();
            $table->timestamp('wallet_synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_cards');
    }
};
