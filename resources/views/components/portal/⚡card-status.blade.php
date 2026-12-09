<?php

use App\Models\LoyaltyCard;
use App\Models\PointBatch;
use App\Services\Points\PointRates;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Consulta pública de la tarjeta (HL-33): se abre al escanear el QR. Cada
 * render vuelve a validar el token, así que un QR regenerado o un paciente
 * bloqueado dejan de mostrar información de inmediato.
 */
new class extends Component
{
    private const PAGE_SIZE = 20;

    #[Locked]
    public string $token;

    public int $visibleMovements = self::PAGE_SIZE;

    #[Computed]
    public function card(): LoyaltyCard
    {
        $card = LoyaltyCard::findByToken($this->token);

        abort_unless($card?->isActive(), 404);

        return $card;
    }

    #[Computed]
    public function balance(): int
    {
        return $this->card->patient->pointsBalance();
    }

    /** Valor aproximado en pesos según la tasa de redención vigente (p. ej. 3 pts por cada $100). */
    #[Computed]
    public function balanceCop(): int
    {
        return (int) floor($this->balance * PointRates::copValuePerRedeemedPoint());
    }

    /** Lotes con saldo, del más próximo a vencer al más lejano. */
    #[Computed]
    public function batches()
    {
        return PointBatch::where('patient_id', $this->card->patient_id)
            ->activeAndValid()
            ->where('points_remaining', '>', 0)
            ->orderBy('expires_at')
            ->get();
    }

    #[Computed]
    public function movements()
    {
        return $this->card->patient->pointMovements()
            ->latest('occurred_at')
            ->latest('id')
            ->limit($this->visibleMovements + 1)
            ->get();
    }

    public function showMore(): void
    {
        $this->visibleMovements += self::PAGE_SIZE;
    }

    public function movementLabel(string $type): string
    {
        return match ($type) {
            'earned' => 'Acumulación',
            'redeemed' => 'Redención',
            'expired' => 'Vencimiento',
            'adjustment_credit' => 'Ajuste a favor',
            'adjustment_debit' => 'Ajuste en contra',
            default => 'Movimiento',
        };
    }
};
?>

<div class="space-y-5">
    @php
        $patient = $this->card->patient;
        $soonLimit = now()->addDays(60);
    @endphp

    <section class="bg-azul text-white rounded-brand p-5 space-y-4">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-xs uppercase tracking-wider opacity-80">Plan de Fidelización</p>
                <h1 class="text-lg font-semibold mt-1 truncate">{{ $patient->fullName() }}</h1>
                <p class="text-xs opacity-80 tabular-nums">{{ $patient->maskedDocument() }} · {{ $this->card->membershipNumber() }}</p>
            </div>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 text-xs font-medium shrink-0">
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-300"></span>Activa
            </span>
        </div>

        <div>
            <p class="text-sm opacity-80">Saldo disponible</p>
            <p class="text-4xl font-semibold tracking-tight mt-1 tabular-nums">{{ number_format($this->balance) }} <span class="text-base font-medium opacity-90">pts</span></p>
            <p class="text-sm opacity-90 mt-1">Equivalen aproximadamente a <strong class="tabular-nums">${{ number_format($this->balanceCop, 0, ',', '.') }}</strong> en procedimientos.</p>
        </div>
    </section>

    <section class="bg-white rounded-brand p-4 space-y-3">
        <div class="flex items-center gap-2">
            @svg('heroicon-o-clock', 'h-4 w-4 text-marino')
            <h2 class="text-base font-semibold text-marino">Vencimiento de puntos</h2>
        </div>

        @if ($this->batches->isEmpty())
            <p class="text-sm text-muted">No hay puntos vigentes por vencer.</p>
        @else
            <ul class="divide-y divide-black/5">
                @foreach ($this->batches as $batch)
                    <li class="py-2 flex items-center justify-between gap-3 text-sm">
                        <span class="{{ $batch->expires_at->lte($soonLimit) ? 'text-amber-700 font-medium' : 'text-ink/80' }}">
                            Vencen el {{ $batch->expires_at->format('d/m/Y') }}
                            @if ($batch->expires_at->lte($soonLimit))
                                <span class="ml-1 inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-[11px]">Próximos a vencer</span>
                            @endif
                        </span>
                        <span class="font-semibold tabular-nums whitespace-nowrap">{{ number_format($batch->points_remaining) }} pts</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="space-y-3">
        <h2 class="text-base font-semibold text-marino">Historial de movimientos</h2>

        @php
            $hasMore = $this->movements->count() > $this->visibleMovements;
            $shown = $this->movements->take($this->visibleMovements);
        @endphp

        @if ($shown->isEmpty())
            <div class="bg-white rounded-brand py-10 flex flex-col items-center gap-2 text-muted">
                @svg('heroicon-o-inbox', 'h-8 w-8 text-steel')
                <p class="text-sm">Aún no hay movimientos en esta tarjeta.</p>
            </div>
        @else
            <ul class="bg-white rounded-brand divide-y divide-black/5 px-4" wire:loading.class="opacity-60" wire:target="showMore">
                @foreach ($shown as $movement)
                    <li class="py-3 flex items-center gap-3">
                        <span class="inline-flex items-center justify-center h-9 w-9 rounded-xl shrink-0 {{ $movement->points >= 0 ? 'bg-emerald-50 text-emerald-600' : 'bg-red-50 text-red-600' }}">
                            {{ svg($movement->points >= 0 ? 'heroicon-o-arrow-up' : 'heroicon-o-arrow-down', 'h-4 w-4') }}
                        </span>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm truncate">{{ $movement->description }}</p>
                            <p class="text-xs text-muted">{{ $this->movementLabel($movement->type) }} · {{ $movement->occurred_at->format('d/m/Y') }}</p>
                        </div>
                        <span class="text-sm font-semibold tabular-nums {{ $movement->points >= 0 ? 'text-emerald-600' : 'text-red-600' }}">
                            {{ $movement->points >= 0 ? '+' : '' }}{{ number_format($movement->points) }}
                        </span>
                    </li>
                @endforeach
            </ul>

            @if ($hasMore)
                <button type="button" wire:click="showMore" class="w-full rounded-brand border border-black/10 bg-white py-2.5 text-sm font-medium text-azul hover:border-azul transition-colors">
                    <span wire:loading.remove wire:target="showMore">Ver más movimientos</span>
                    <span wire:loading wire:target="showMore">Cargando…</span>
                </button>
            @endif
        @endif
    </section>

    <p class="text-[11px] text-muted text-center">Información actualizada al {{ now()->format('d/m/Y H:i') }}.</p>
</div>
