<?php

namespace Tests\Feature;

use App\Models\LoyaltyCard;
use App\Models\Patient;
use App\Models\PointBatch;
use App\Services\Wallet\GoogleWalletIssuer;
use App\Services\Wallet\WalletException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleWalletIssuerTest extends TestCase
{
    use RefreshDatabase;

    private string $credentials;

    private string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privateKey);
        $this->publicKey = openssl_pkey_get_details($key)['key'];

        $this->credentials = tempnam(sys_get_temp_dir(), 'gwa');
        file_put_contents($this->credentials, json_encode([
            'client_email' => 'wallet@proyecto.iam.gserviceaccount.com',
            'private_key' => $privateKey,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));

        config([
            'app.url' => 'https://puntos.harkerlloreda.com',
            'services.google_wallet.credentials' => $this->credentials,
            'services.google_wallet.issuer_id' => '3388000000012345678',
            'services.google_wallet.class_suffix' => 'plan-fidelizacion',
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->credentials);
        parent::tearDown();
    }

    private function makeCard(): LoyaltyCard
    {
        $patient = Patient::create([
            'document_number' => '52287290',
            'first_name' => 'Sandra',
            'last_name' => 'Reyes',
            'password' => 'x',
        ]);
        PointBatch::create([
            'patient_id' => $patient->id,
            'points_original' => 420,
            'points_remaining' => 420,
            'earned_at' => now(),
            'expires_at' => now()->addYear(),
            'status' => 'active',
        ]);

        return LoyaltyCard::forPatient($patient);
    }

    public function test_creates_the_object_when_it_does_not_exist_and_stores_its_id(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-123']),
            'walletobjects.googleapis.com/walletobjects/v1/loyaltyObject/*' => Http::response(['error' => ['message' => 'not found']], 404),
            'walletobjects.googleapis.com/walletobjects/v1/loyaltyObject' => Http::response(['id' => 'ok']),
        ]);
        $card = $this->makeCard();

        (new GoogleWalletIssuer)->syncObject($card);

        $objectId = '3388000000012345678.paciente-'.$card->patient_id;
        $this->assertSame($objectId, $card->fresh()->wallet_object_id);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/loyaltyObject')
            && $request->hasHeader('Authorization', 'Bearer token-123')
            && $request['id'] === $objectId
            && $request['classId'] === '3388000000012345678.plan-fidelizacion'
            && $request['state'] === 'ACTIVE'
            && $request['accountName'] === 'Sandra Reyes'
            && $request['accountId'] === $card->membershipNumber()
            && $request['loyaltyPoints']['balance']['int'] === 420
            && $request['barcode']['type'] === 'QR_CODE'
            && $request['barcode']['value'] === $card->publicUrl()
            && ! str_contains(json_encode($request->data()), '52287290'));
    }

    public function test_updates_an_existing_object_with_a_patch(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-123']),
            'walletobjects.googleapis.com/*' => Http::response(['id' => 'ok']),
        ]);
        $card = $this->makeCard();
        $card->patient->update(['status' => 'blocked']);

        (new GoogleWalletIssuer)->syncObject($card->fresh());

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && $request['state'] === 'INACTIVE' && $request['loyaltyPoints']['balance']['int'] === 0);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST' && str_contains($request->url(), 'walletobjects'));
    }

    public function test_save_url_is_a_signed_jwt_that_references_the_object(): void
    {
        $card = $this->makeCard();

        $url = (new GoogleWalletIssuer)->saveUrl($card);

        $this->assertStringStartsWith('https://pay.google.com/gp/v/save/', $url);
        $claims = JWT::decode(substr($url, strlen('https://pay.google.com/gp/v/save/')), new Key($this->publicKey, 'RS256'));
        $this->assertSame('wallet@proyecto.iam.gserviceaccount.com', $claims->iss);
        $this->assertSame('google', $claims->aud);
        $this->assertSame('savetowallet', $claims->typ);
        $this->assertSame(['https://puntos.harkerlloreda.com'], $claims->origins);
        $this->assertSame('3388000000012345678.paciente-'.$card->patient_id, $claims->payload->loyaltyObjects[0]->id);
    }

    public function test_sync_class_inserts_it_the_first_time(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-123']),
            'walletobjects.googleapis.com/walletobjects/v1/loyaltyClass/*' => Http::response([], 404),
            'walletobjects.googleapis.com/walletobjects/v1/loyaltyClass' => Http::response(['id' => 'ok']),
        ]);

        config(['services.google_wallet.driver' => 'google']);

        $this->artisan('wallet:sync-class')->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/loyaltyClass')
            && $request['id'] === '3388000000012345678.plan-fidelizacion'
            && $request['issuerName'] === 'Harker & Lloreda'
            && $request['programName'] === 'Plan de Fidelización');
    }

    public function test_explains_a_missing_issuer_permission(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-123']),
            'walletobjects.googleapis.com/*' => Http::response(['error' => ['message' => 'denied']], 403),
        ]);

        $this->expectException(WalletException::class);
        $this->expectExceptionMessage('agrega la cuenta de servicio como usuario del emisor');

        (new GoogleWalletIssuer)->syncObject($this->makeCard());
    }

    public function test_replaces_an_object_id_left_by_the_stub_driver(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'token-123']),
            'walletobjects.googleapis.com/*' => Http::response(['id' => 'ok']),
        ]);
        $card = $this->makeCard();
        $card->update(['wallet_object_id' => 'stub.paciente-'.$card->patient_id]);

        (new GoogleWalletIssuer)->syncObject($card);

        $objectId = '3388000000012345678.paciente-'.$card->patient_id;
        $this->assertSame($objectId, $card->fresh()->wallet_object_id);
        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && $request['id'] === $objectId);
    }
}
