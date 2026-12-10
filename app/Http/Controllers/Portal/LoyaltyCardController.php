<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\LoyaltyCard;
use App\Models\Patient;
use App\Services\Wallet\WalletException;
use App\Services\Wallet\WalletIssuer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Tarjeta digital del plan: consulta pública por QR (HL-32/HL-33) y botón
 * «Agregar a Google Wallet» del paciente autenticado (HL-31).
 */
class LoyaltyCardController extends Controller
{
    /**
     * Página que abre el QR. Pública (la puede escanear el personal de la
     * clínica o el propio paciente): el token es opaco y revocable, y la
     * cédula solo se muestra enmascarada.
     */
    public function show(string $token): Response
    {
        $card = LoyaltyCard::findByToken($token);

        $response = match (true) {
            $card === null => response()->view('portal.card.invalid', ['reason' => 'not_found'], 404),
            ! $card->isActive() => response()->view('portal.card.invalid', ['reason' => 'inactive'], 403),
            default => response()->view('portal.card.show', ['token' => $card->public_token]),
        };

        return $response->withHeaders([
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /**
     * Emite (o vuelve a emitir) la tarjeta del paciente autenticado y lo
     * envía a Google Wallet. El paciente sale de la sesión, nunca de un
     * parámetro, así que nadie puede descargar la tarjeta de otra persona.
     */
    public function addToWallet(WalletIssuer $wallet): RedirectResponse
    {
        abort_unless(Patient::canUseGoogleWallet(Auth::guard('patient')->id()), 404);

        $card = LoyaltyCard::forPatient(Auth::guard('patient')->user());

        try {
            $wallet->syncObject($card);
            $url = $wallet->saveUrl($card);
        } catch (WalletException $e) {
            Log::error('No se pudo emitir la tarjeta en Google Wallet.', ['card' => $card->id, 'error' => $e->getMessage()]);

            return redirect()->route('portal.dashboard')
                ->with('wallet_error', 'No pudimos generar tu tarjeta en este momento. Intenta de nuevo más tarde.');
        }

        return redirect()->away($url);
    }
}
