<?php

namespace Tests\Feature\Portal;

use App\Models\LoyaltyCard;
use App\Models\Patient;
use App\Models\PointBatch;
use App\Models\PointMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CardStatusPageTest extends TestCase
{
    use RefreshDatabase;

    private function makePatient(string $status = 'active'): Patient
    {
        return Patient::create([
            'document_number' => '52287290',
            'first_name' => 'Sandra',
            'last_name' => 'Reyes',
            'phone' => '3001234567',
            'password' => 'x',
            'must_change_password' => false,
            'status' => $status,
        ]);
    }

    private function addBatch(Patient $patient, int $points, string $expiresAt, string $status = 'active'): void
    {
        PointBatch::create([
            'patient_id' => $patient->id,
            'points_original' => $points,
            'points_remaining' => $points,
            'earned_at' => now()->subMonth(),
            'expires_at' => $expiresAt,
            'status' => $status,
        ]);
    }

    public function test_valid_qr_shows_balance_lots_and_history_without_exposing_the_document(): void
    {
        $patient = $this->makePatient();
        $this->addBatch($patient, 300, now()->addDays(20)->toDateTimeString());
        $this->addBatch($patient, 600, now()->addMonths(10)->toDateTimeString());
        $this->addBatch($patient, 999, now()->subDay()->toDateTimeString());
        PointMovement::create(['patient_id' => $patient->id, 'type' => 'earned', 'points' => 900, 'description' => 'Puntos ganados por venta #1', 'occurred_at' => now()->subMonth()]);
        PointMovement::create(['patient_id' => $patient->id, 'type' => 'redeemed', 'points' => -150, 'description' => 'Canje HLF-ABC', 'occurred_at' => now()->subWeek()]);
        $card = LoyaltyCard::forPatient($patient);

        $this->get(route('portal.card.show', $card->public_token))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Sandra Reyes')
            ->assertSee('CC ••••7290')
            ->assertDontSee('52287290')
            ->assertDontSee('3001234567')
            ->assertSee('900')
            ->assertSee('$30.000')
            ->assertSee(now()->addDays(20)->format('d/m/Y'))
            ->assertSee('Próximos a vencer')
            ->assertSeeInOrder(['Canje HLF-ABC', 'Puntos ganados por venta #1'])
            ->assertDontSee(now()->subDay()->format('d/m/Y'));
    }

    public function test_unknown_or_regenerated_token_is_rejected(): void
    {
        $card = LoyaltyCard::forPatient($this->makePatient());
        $oldToken = $card->public_token;
        $card->regenerateToken();

        $this->get('/tarjeta/'.$oldToken)->assertNotFound()->assertSee('Tarjeta no válida')->assertDontSee('Sandra');
        $this->get('/tarjeta/inexistente123')->assertNotFound();
        $this->get(route('portal.card.show', $card->fresh()->public_token))->assertOk();
    }

    public function test_blocked_or_deleted_patient_card_shows_no_information(): void
    {
        $patient = $this->makePatient('blocked');
        $card = LoyaltyCard::forPatient($patient);

        $this->get(route('portal.card.show', $card->public_token))->assertForbidden()->assertSee('Tarjeta inactiva')->assertDontSee('Sandra');

        $patient->update(['status' => 'active']);
        $patient->delete();

        $this->get(route('portal.card.show', $card->public_token))->assertForbidden();
    }

    public function test_history_loads_progressively(): void
    {
        $patient = $this->makePatient();
        foreach (range(1, 25) as $i) {
            PointMovement::create(['patient_id' => $patient->id, 'type' => 'earned', 'points' => 10, 'description' => "Movimiento número {$i}.", 'occurred_at' => now()->subDays(30 - $i)]);
        }
        $card = LoyaltyCard::forPatient($patient);

        Livewire::test('portal.card-status', ['token' => $card->public_token])
            ->assertSee('Movimiento número 25.')
            ->assertDontSee('Movimiento número 5.')
            ->assertSee('Ver más movimientos')
            ->call('showMore')
            ->assertSee('Movimiento número 1.')
            ->assertDontSee('Ver más movimientos');
    }
}
