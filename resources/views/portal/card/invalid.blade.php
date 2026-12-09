<x-portal.layout title="Tarjeta no disponible">
    <div class="bg-white rounded-brand p-6 text-center space-y-3 mt-6">
        <span class="inline-flex items-center justify-center h-14 w-14 rounded-full bg-dermo/60 text-marino mx-auto">
            @svg($reason === 'inactive' ? 'heroicon-o-no-symbol' : 'heroicon-o-qr-code', 'h-7 w-7')
        </span>
        @if ($reason === 'inactive')
            <h1 class="text-xl font-semibold text-marino">Tarjeta inactiva</h1>
            <p class="text-sm text-muted">Esta tarjeta no está activa en el Plan de Fidelización. Comunícate con Harker Lloreda para más información.</p>
        @else
            <h1 class="text-xl font-semibold text-marino">Tarjeta no válida</h1>
            <p class="text-sm text-muted">El código escaneado no corresponde a una tarjeta vigente. Si renovaste tu tarjeta, usa la más reciente.</p>
        @endif
    </div>
</x-portal.layout>
