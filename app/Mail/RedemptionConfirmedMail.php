<?php

namespace App\Mail;

use App\Models\Redemption;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class RedemptionConfirmedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Redemption $redemption) {}

    public function build(): self
    {
        return $this->subject('Confirmación de tu canje — Club VIP Harker Lloreda')
            ->view('emails.redemption-confirmed', ['redemption' => $this->redemption])
            ->text('emails.redemption-confirmed-text', ['redemption' => $this->redemption]);
    }
}
