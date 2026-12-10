<?php

namespace Tests\Feature;

use App\Jobs\SyncLoyaltyCardToWallet;
use App\Models\LoyaltyCard;
use App\Models\Patient;
use App\Models\PointBatch;
use App\Models\Sale;
use App\Services\Points\PointAccrualService;
use App\Services\Wallet\WalletIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class LoyaltyCardSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.google_wallet.enabled' => true]);
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'document_number' => '555',
            'first_name' => 'Ana',
            'last_name' => 'Pérez',
            'password' => 'x',
        ]);
    }

    public function test_point_changes_queue_a_sync_only_for_cards_already_in_wallet(): void
    {
        Queue::fake();
        $patient = $this->makePatient();
        $accrual = app(PointAccrualService::class);
        $source = new Sale;
        $source->id = 1;

        $accrual->accrue($patient->id, 100, $source, 'Venta', now());
        Queue::assertNothingPushed();

        LoyaltyCard::forPatient($patient)->update(['wallet_object_id' => 'issuer.paciente-'.$patient->id]);

        $accrual->accrue($patient->id, 50, $source, 'Venta', now());
        Queue::assertPushed(SyncLoyaltyCardToWallet::class, fn ($job) => $job->patientId === $patient->id);
    }

    public function test_expiring_points_queue_a_sync(): void
    {
        Queue::fake();
        $patient = $this->makePatient();
        LoyaltyCard::forPatient($patient)->update(['wallet_object_id' => 'issuer.paciente-'.$patient->id]);
        PointBatch::create([
            'patient_id' => $patient->id,
            'points_original' => 40,
            'points_remaining' => 40,
            'earned_at' => now()->subYear(),
            'expires_at' => now()->subDay(),
            'status' => 'active',
        ]);

        $this->artisan('points:expire-batches')->assertSuccessful();

        Queue::assertPushed(SyncLoyaltyCardToWallet::class, 1);
    }

    public function test_only_card_relevant_patient_changes_queue_a_sync(): void
    {
        Queue::fake();
        $patient = $this->makePatient();
        LoyaltyCard::forPatient($patient)->update(['wallet_object_id' => 'issuer.paciente-'.$patient->id]);

        $patient->update(['city' => 'Bogotá']);
        Queue::assertNothingPushed();

        $patient->update(['status' => 'blocked']);
        Queue::assertPushed(SyncLoyaltyCardToWallet::class, 1);
    }

    public function test_a_pending_sync_is_not_queued_twice_for_the_same_patient(): void
    {
        Queue::fake();
        $patient = $this->makePatient();
        LoyaltyCard::forPatient($patient)->update(['wallet_object_id' => 'issuer.paciente-'.$patient->id]);

        SyncLoyaltyCardToWallet::dispatchIfIssued($patient->id);
        SyncLoyaltyCardToWallet::dispatchIfIssued($patient->id);

        Queue::assertPushed(SyncLoyaltyCardToWallet::class, 1);
    }

    public function test_job_pushes_the_card_to_the_wallet(): void
    {
        $patient = $this->makePatient();
        $card = LoyaltyCard::forPatient($patient);
        $card->update(['wallet_object_id' => 'issuer.paciente-'.$patient->id]);

        $wallet = Mockery::mock(WalletIssuer::class);
        $wallet->shouldReceive('syncObject')->once()->withArgs(fn (LoyaltyCard $synced) => $synced->is($card));

        (new SyncLoyaltyCardToWallet($patient->id))->handle($wallet);
    }

    public function test_nothing_is_queued_while_wallet_is_disabled(): void
    {
        config(['services.google_wallet.enabled' => false]);
        Queue::fake();
        $patient = $this->makePatient();
        LoyaltyCard::forPatient($patient)->update(['wallet_object_id' => 'stub.paciente-'.$patient->id]);

        $patient->update(['status' => 'blocked']);

        Queue::assertNothingPushed();
    }

    public function test_test_patients_are_synced_while_wallet_is_disabled(): void
    {
        Queue::fake();
        $patient = $this->makePatient();
        config([
            'services.google_wallet.enabled' => false,
            'services.google_wallet.test_patient_ids' => [$patient->id],
        ]);
        LoyaltyCard::forPatient($patient)->update(['wallet_object_id' => 'stub.paciente-'.$patient->id]);

        $patient->update(['status' => 'blocked']);

        Queue::assertPushed(SyncLoyaltyCardToWallet::class);
    }
}
