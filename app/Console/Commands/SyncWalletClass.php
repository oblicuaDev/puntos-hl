<?php

namespace App\Console\Commands;

use App\Services\Wallet\WalletException;
use App\Services\Wallet\WalletIssuer;
use Illuminate\Console\Command;

class SyncWalletClass extends Command
{
    protected $signature = 'wallet:sync-class';

    protected $description = 'Crea o actualiza en Google Wallet la clase de la tarjeta del plan (nombre, logo, color). Correr al configurar el emisor y tras cambiar la marca.';

    public function handle(WalletIssuer $wallet): int
    {
        try {
            $wallet->syncClass();
        } catch (WalletException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Clase de la tarjeta sincronizada.');

        return self::SUCCESS;
    }
}
