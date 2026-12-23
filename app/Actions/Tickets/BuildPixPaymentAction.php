<?php

namespace App\Actions\Tickets;

use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Services\Pix\StaticBrCodeGenerator;
use App\Services\Qr\QrCodeSvgGenerator;
use LogicException;

class BuildPixPaymentAction
{
    /**
     * Create the action.
     *
     * @param \App\Services\Pix\StaticBrCodeGenerator $brCode
     * @param \App\Services\Qr\QrCodeSvgGenerator $qrCode
     *
     * @return void
     */
    public function __construct(
        private readonly StaticBrCodeGenerator $brCode,
        private readonly QrCodeSvgGenerator $qrCode,
    ) {
    }

    /**
     * Build what the buyer needs to pay a purchase by Pix: the "copia e cola" and the QR code, both with the
     * exact amount of the purchase and its identifier, paying the receiving account of the raffle. It only
     * exists while the purchase is reserved, because after the buyer says that it was paid, or after it is paid
     * or released, there is nothing left to pay. It does not exist either while the account of the organizer is suspended
     * or blocked, so nobody pays the key of someone the administration cut off.
     *
     * @param \App\Models\Purchase $purchase
     *
     * @return array{amount: string, organizer: string, copy_paste: string, qr_svg: string}|null
     *
     * @throws \LogicException
     */
    public function handle(Purchase $purchase): ?array
    {
        if ($purchase->status !== PurchaseStatus::Reserved) {
            return null;
        }

        $purchase->loadMissing('raffle.company', 'raffle.receivingAccount');

        if (! $purchase->raffle->company->canOperate()) {
            return null;
        }

        $account = $purchase->raffle->receivingAccount
            ?? throw new LogicException('A raffle that is on sale always has a receiving account.');

        $copyPaste = $this->brCode->generate($account, $purchase->amount_cents, $purchase->txid());

        return [
            'amount' => Raffle::formatReais($purchase->amount_cents),
            'organizer' => $purchase->raffle->company->name,
            'copy_paste' => $copyPaste,
            'qr_svg' => $this->qrCode->generate($copyPaste),
        ];
    }
}
