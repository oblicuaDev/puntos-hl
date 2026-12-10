<?php

namespace App\Jobs;

use App\Models\LoyaltyCard;
use App\Models\Patient;
use App\Services\Wallet\WalletIssuer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Actualiza en Google Wallet la tarjeta de un paciente (saldo, nombre,
 * estado) después de cualquier movimiento de puntos o cambio del paciente
 * (HL-34). Solo aplica a quien ya agregó la tarjeta a su billetera, se
 * encola al confirmar la transacción y no se duplica mientras haya uno
 * pendiente para el mismo paciente: el job lee el saldo al ejecutarse.
 */
class SyncLoyaltyCardToWallet implements ShouldBeUnique, ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public int $patientId) {}

    /** Encola la sincronización solo si el paciente ya tiene la tarjeta en Wallet. */
    public static function dispatchIfIssued(int $patientId): void
    {
        if (! Patient::canUseGoogleWallet($patientId)) {
            return;
        }

        $issued = LoyaltyCard::where('patient_id', $patientId)
            ->whereNotNull('wallet_object_id')
            ->exists();

        if ($issued) {
            static::dispatch($patientId);
        }
    }

    public function uniqueId(): string
    {
        return (string) $this->patientId;
    }

    public function handle(WalletIssuer $wallet): void
    {
        $card = LoyaltyCard::with('patient')
            ->where('patient_id', $this->patientId)
            ->whereNotNull('wallet_object_id')
            ->first();

        if ($card?->patient === null) {
            return;
        }

        $wallet->syncObject($card);
    }
}
