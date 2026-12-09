<?php

namespace Tests\Feature\Portal;

use App\Models\LoyaltyCard;
use App\Models\Patient;
use App\Services\Wallet\WalletException;
use App\Services\Wallet\WalletIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class AddToWalletTest extends TestCase
{
    use RefreshDatabase;

    private function makePatient(string $document): Patient
    {
        return Patient::create([
            'document_number' => $document,
            'first_name' => 'Ana',
            'last_name' => 'Pérez',
            'password' => 'x',
            'must_change_password' => false,
        ]);
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get(route('portal.wallet.add'))->assertRedirect(route('portal.login'));
    }

    public function test_patient_gets_their_own_card_once_even_if_they_add_it_again(): void
    {
        $other = $this->makePatient('111');
        $patient = $this->makePatient('222');
        LoyaltyCard::forPatient($other);

        $this->actingAs($patient, 'patient');

        $first = $this->get(route('portal.wallet.add'));
        $card = LoyaltyCard::where('patient_id', $patient->id)->sole();
        $first->assertRedirect($card->publicUrl());

        $this->get(route('portal.wallet.add'))->assertRedirect($card->publicUrl());

        $this->assertSame(1, LoyaltyCard::where('patient_id', $patient->id)->count());
        $this->assertSame('stub.paciente-'.$patient->id, $card->fresh()->wallet_object_id);
        $this->assertNull(LoyaltyCard::where('patient_id', $other->id)->value('wallet_object_id'));
    }

    public function test_wallet_failure_returns_to_the_dashboard_with_a_message(): void
    {
        $wallet = Mockery::mock(WalletIssuer::class);
        $wallet->shouldReceive('syncObject')->andThrow(new WalletException('HTTP 500'));
        $this->app->instance(WalletIssuer::class, $wallet);

        $this->actingAs($this->makePatient('333'), 'patient');

        $this->get(route('portal.wallet.add'))
            ->assertRedirect(route('portal.dashboard'))
            ->assertSessionHas('wallet_error');
    }

    public function test_dashboard_offers_the_wallet_button_and_qr_link(): void
    {
        $patient = $this->makePatient('444');
        $this->actingAs($patient, 'patient');

        $this->get(route('portal.dashboard'))
            ->assertOk()
            ->assertSee('Agregar a Google Wallet')
            ->assertSee(LoyaltyCard::where('patient_id', $patient->id)->sole()->publicUrl());
    }
}
