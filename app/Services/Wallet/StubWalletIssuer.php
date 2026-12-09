<?php

namespace App\Services\Wallet;

use App\Models\LoyaltyCard;
use Illuminate\Support\Facades\Log;

/**
 * Billetera simulada: no llama a Google. El "objeto" queda marcado como
 * emitido para que la sincronización con el motor de puntos se pueda probar
 * de punta a punta, y el enlace lleva a la página de consulta del QR.
 */
class StubWalletIssuer implements WalletIssuer
{
    public function syncClass(): void
    {
        Log::info('[wallet:stub] Clase de tarjeta sincronizada.');
    }

    public function syncObject(LoyaltyCard $card): void
    {
        $card->update([
            'wallet_object_id' => 'stub.'.$card->walletObjectSuffix(),
            'wallet_synced_at' => now(),
        ]);

        Log::info('[wallet:stub] Tarjeta sincronizada.', [
            'card' => $card->membershipNumber(),
            'balance' => $card->patient?->pointsBalance(),
            'active' => $card->isActive(),
        ]);
    }

    public function saveUrl(LoyaltyCard $card): string
    {
        return $card->publicUrl();
    }
}
