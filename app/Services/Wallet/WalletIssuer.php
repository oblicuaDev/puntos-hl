<?php

namespace App\Services\Wallet;

use App\Models\LoyaltyCard;

/**
 * Emisión de la tarjeta de fidelización en una billetera digital (HL-30).
 * WALLET_DRIVER=google usa Google Wallet; stub solo registra en el log y
 * envía al paciente a su página de consulta (desarrollo/pruebas, y mientras
 * Harker Lloreda no tenga la cuenta emisora aprobada).
 */
interface WalletIssuer
{
    /** Crea o actualiza la clase de la tarjeta (datos generales del programa). */
    public function syncClass(): void;

    /** Crea o actualiza el objeto de la tarjeta de un paciente (nombre, saldo, QR, estado). */
    public function syncObject(LoyaltyCard $card): void;

    /** Enlace «Agregar a Google Wallet» para una tarjeta ya sincronizada. */
    public function saveUrl(LoyaltyCard $card): string;
}
