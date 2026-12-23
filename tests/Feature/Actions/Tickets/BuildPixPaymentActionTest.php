<?php

namespace Tests\Feature\Actions\Tickets;

use App\Actions\Tickets\BuildPixPaymentAction;
use App\Enums\Payments\PixKeyType;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Services\Pix\StaticBrCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BuildPixPaymentActionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{PurchaseStatus}>
     */
    public static function statusesWithNothingLeftToPay(): array
    {
        return [
            'under review' => [PurchaseStatus::UnderReview],
            'paid' => [PurchaseStatus::Paid],
            'expired' => [PurchaseStatus::Expired],
        ];
    }

    public function testBuildsThePaymentWithTheExactAmountAndTheIdentifierOfThePurchase(): void
    {
        [$purchase, $account] = $this->reservation(quantity: 3, priceCents: 250);

        $payment = $this->payment($purchase);

        $expected = (new StaticBrCodeGenerator())->generate($account, 750, $purchase->txid());
        $this->assertSame($expected, $payment['copy_paste']);
        $this->assertSame('7,50', $payment['amount']);
        $this->assertSame('Padaria do Zé', $payment['organizer']);
        $this->assertStringContainsString('54047.50', $payment['copy_paste']);
        $this->assertStringContainsString($purchase->txid(), $payment['copy_paste']);
    }

    public function testDrawsTheQrCodeOfTheSameText(): void
    {
        [$purchase] = $this->reservation();

        $payment = $this->payment($purchase);

        $this->assertStringStartsWith('<svg', $payment['qr_svg']);
        $this->assertSame(app(\App\Services\Qr\QrCodeSvgGenerator::class)->generate($payment['copy_paste']), $payment['qr_svg']);
    }

    public function testPaysTheReceivingAccountOfTheRaffleAndNotAnotherOneOfTheCompany(): void
    {
        [$purchase, $account] = $this->reservation();
        ReceivingAccount::factory()->for($account->company)->default()->create(['pix_key' => '11144477735', 'pix_key_type' => PixKeyType::Cpf]);

        $payment = $this->payment($purchase);

        $this->assertStringContainsString($account->pix_key, $payment['copy_paste']);
        $this->assertStringNotContainsString('11144477735', $payment['copy_paste']);
    }

    public function testNeverPutsTheSecretTokenInThePayment(): void
    {
        [$purchase] = $this->reservation();

        $payment = $this->payment($purchase);

        $json = json_encode($payment);
        $this->assertStringNotContainsString($purchase->token, $json);
        $this->assertStringNotContainsString(substr($purchase->token, 0, 12), $json);
    }

    #[DataProvider('statusesWithNothingLeftToPay')]
    public function testHasNothingToPayOnceThePurchaseIsNotReservedAnymore(PurchaseStatus $status): void
    {
        [$purchase] = $this->reservation();
        $purchase->forceFill(['status' => $status])->save();

        $this->assertNull($this->payment($purchase));
    }

    public function testRefusesARaffleThatIsOnSaleWithoutAReceivingAccount(): void
    {
        $purchase = Purchase::factory()->for(Raffle::factory()->active()->create(['receiving_account_id' => null]))->create();

        $this->expectException(LogicException::class);

        $this->payment($purchase);
    }

    public function testBuildsTheIdentifierFromTheNumberOfThePurchase(): void
    {
        $purchase = Purchase::factory()->make();
        $purchase->id = 42;

        $this->assertSame('SA00000042', $purchase->txid());
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{1,25}$/', $purchase->txid());
        $purchase->id = 123_456_789;
        $this->assertSame('SA123456789', $purchase->txid());
    }

    /**
     * Create a reservation of a raffle that sends the money to a receiving account.
     *
     * @return array{Purchase, ReceivingAccount}
     */
    private function reservation(int $quantity = 1, int $priceCents = 500): array
    {
        $company = Company::factory()->create(['name' => 'Padaria do Zé']);
        $account = ReceivingAccount::factory()->for($company)->default()->create();
        $raffle = Raffle::factory()->active()->for($company)->create([
            'receiving_account_id' => $account->id,
            'number_price_cents' => $priceCents,
        ]);
        $purchase = Purchase::factory()->for($raffle)->create([
            'quantity' => $quantity,
            'amount_cents' => $quantity * $priceCents,
        ]);

        return [$purchase, $account];
    }

    /**
     * Build the payment with the action under test.
     *
     * @return array{amount: string, organizer: string, copy_paste: string, qr_svg: string}|null
     */
    private function payment(Purchase $purchase): ?array
    {
        return app(BuildPixPaymentAction::class)->handle($purchase);
    }

    public function testBuildsNoPaymentWhileTheAccountIsSuspendedOrBlocked(): void
    {
        foreach (['suspended', 'blocked'] as $status) {
            [$purchase] = $this->reservation();
            Company::query()->whereKey($purchase->raffle->company_id)->update(['status' => $status, 'status_reason' => 'Em análise.']);

            $this->assertNull($this->payment(Purchase::query()->findOrFail($purchase->id)));
        }
    }

    public function testBuildsThePaymentAgainOnceTheAccountIsActiveAgain(): void
    {
        [$purchase] = $this->reservation();
        Company::query()->whereKey($purchase->raffle->company_id)->update(['status' => 'suspended', 'status_reason' => 'Em análise.']);
        $this->assertNull($this->payment(Purchase::query()->findOrFail($purchase->id)));

        Company::query()->whereKey($purchase->raffle->company_id)->update(['status' => 'active', 'status_reason' => null]);

        $this->assertNotNull($this->payment(Purchase::query()->findOrFail($purchase->id)));
    }
}
