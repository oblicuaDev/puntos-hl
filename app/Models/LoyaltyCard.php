<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Tarjeta digital de fidelización de un paciente (una por paciente). El
 * mismo registro respalda el QR público de consulta y el objeto de Google
 * Wallet, así que volver a agregar la tarjeta nunca crea duplicados.
 */
#[Fillable(['patient_id', 'public_token', 'token_regenerated_at', 'wallet_object_id', 'wallet_synced_at'])]
class LoyaltyCard extends Model
{
    protected function casts(): array
    {
        return [
            'token_regenerated_at' => 'datetime',
            'wallet_synced_at' => 'datetime',
        ];
    }

    /** Incluye pacientes eliminados para poder marcar su tarjeta como inactiva en Wallet. */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    /** La tarjeta del paciente; se crea la primera vez que se necesita. */
    public static function forPatient(Patient $patient): self
    {
        return static::firstOrCreate(
            ['patient_id' => $patient->id],
            ['public_token' => static::newToken()],
        );
    }

    /** Busca la tarjeta de un token de QR; null si el token no existe o ya fue reemplazado. */
    public static function findByToken(string $token): ?self
    {
        return static::with('patient')->where('public_token', $token)->first();
    }

    /** Invalida el QR actual: el token anterior deja de funcionar de inmediato. */
    public function regenerateToken(): void
    {
        $this->update([
            'public_token' => static::newToken(),
            'token_regenerated_at' => now(),
        ]);
    }

    /** Un paciente activo y no eliminado puede consultar su tarjeta. */
    public function isActive(): bool
    {
        return $this->patient !== null
            && ! $this->patient->trashed()
            && $this->patient->status === 'active';
    }

    /** URL pública de consulta que va dentro del QR. */
    public function publicUrl(): string
    {
        return route('portal.card.show', $this->public_token);
    }

    /** Número de membresía visible en la tarjeta (no es la cédula). */
    public function membershipNumber(): string
    {
        return 'HL-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /** Parte local del id del objeto en Google Wallet (el emisor va como prefijo). */
    public function walletObjectSuffix(): string
    {
        return 'paciente-'.$this->patient_id;
    }

    public function hasWalletObject(): bool
    {
        return $this->wallet_object_id !== null;
    }

    private static function newToken(): string
    {
        return Str::random(40);
    }
}
