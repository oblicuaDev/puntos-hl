<?php

namespace App\Providers;

use App\Jobs\SyncLoyaltyCardToWallet;
use App\Models\Patient;
use App\Models\PointMovement;
use App\Services\BillingSheet\BillingSheet;
use App\Services\BillingSheet\GoogleBillingSheet;
use App\Services\Payments\PaymentGatewayContract;
use App\Services\Payments\PayzenGateway;
use App\Services\Payments\StubPaymentGateway;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use App\Services\Sms\SmsToSender;
use App\Services\Wallet\GoogleWalletIssuer;
use App\Services\Wallet\StubWalletIssuer;
use App\Services\Wallet\WalletIssuer;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SmsSender::class, function () {
            return match (config('services.sms.driver')) {
                'smsto' => $this->app->make(SmsToSender::class),
                default => $this->app->make(LogSmsSender::class),
            };
        });

        $this->app->bind(BillingSheet::class, GoogleBillingSheet::class);

        $this->app->bind(PaymentGatewayContract::class, function () {
            return match (config('payments.driver')) {
                'payzen' => $this->app->make(PayzenGateway::class),
                default => $this->app->make(StubPaymentGateway::class),
            };
        });

        $this->app->bind(WalletIssuer::class, function () {
            return match (config('services.google_wallet.driver')) {
                'google' => $this->app->make(GoogleWalletIssuer::class),
                default => $this->app->make(StubWalletIssuer::class),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->keepWalletCardsInSync();
    }

    /**
     * Todo cambio de puntos (acumulación, redención, reverso, vencimiento,
     * saldos iniciales) deja un PointMovement, así que ese es el único punto
     * de enganche para refrescar el saldo de la tarjeta en Google Wallet.
     */
    private function keepWalletCardsInSync(): void
    {
        PointMovement::created(function (PointMovement $movement): void {
            SyncLoyaltyCardToWallet::dispatchIfIssued($movement->patient_id);
        });

        Patient::updated(function (Patient $patient): void {
            if ($patient->wasChanged(['status', 'first_name', 'last_name'])) {
                SyncLoyaltyCardToWallet::dispatchIfIssued($patient->id);
            }
        });

        Patient::deleted(function (Patient $patient): void {
            SyncLoyaltyCardToWallet::dispatchIfIssued($patient->id);
        });
    }
}
