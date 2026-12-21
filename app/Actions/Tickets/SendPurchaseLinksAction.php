<?php

namespace App\Actions\Tickets;

use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use App\Notifications\Tickets\PurchaseLinksRecovered;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class SendPurchaseLinksAction
{
    /**
     * How many purchases are listed in the e-mail, the newest first.
     */
    public const MAX_PURCHASES = 10;

    /**
     * Send an e-mail with the links of the purchases that were made with an e-mail address, for someone who
     * lost the first e-mail. It never tells whether the address has purchases: when it has none nothing is sent,
     * and the caller answers the same either way, so that knowing someone's address does not reveal what they
     * bought. Released reservations are left out, because their link has nothing left to show.
     *
     * @param string $email
     *
     * @return void
     */
    public function handle(string $email): void
    {
        $email = Str::lower(trim($email));

        $purchases = Purchase::query()
            ->with('raffle')
            ->where('buyer_email', $email)
            ->whereIn('status', [PurchaseStatus::Paid, ...PurchaseStatus::unpaid()])
            ->latest('id')
            ->limit(self::MAX_PURCHASES)
            ->get();

        if ($purchases->isEmpty()) {
            return;
        }

        Notification::route('mail', [$email => $purchases->first()->buyer_name])
            ->notify(new PurchaseLinksRecovered($purchases));
    }
}
