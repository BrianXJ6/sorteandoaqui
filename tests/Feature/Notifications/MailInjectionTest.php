<?php

namespace Tests\Feature\Notifications;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Raffles\ReportStatus;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Companies\CompanyInvitationSent;
use App\Notifications\Companies\CompanyMemberJoined;
use App\Notifications\Companies\CompanyStatusChanged;
use App\Notifications\Companies\OwnershipTransferred;
use App\Notifications\Raffles\ExtraPrizesWon;
use App\Notifications\Raffles\RaffleCancelled;
use App\Notifications\Raffles\RaffleNearTheTimeCap;
use App\Notifications\Raffles\RaffleWasReported;
use App\Notifications\Raffles\RaffleWon;
use App\Notifications\Raffles\ReportOutcome;
use App\Notifications\Tickets\PaymentConfirmed;
use App\Notifications\Tickets\PaymentNotFound;
use App\Notifications\Tickets\PaymentsAwaitingReview;
use App\Notifications\Tickets\PurchaseLinksRecovered;
use App\Notifications\Tickets\PurchaseRefunded;
use App\Notifications\Tickets\PurchaseReserved;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MailInjectionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * What a visitor could type to turn a line of an e-mail from the platform into a link, an image that tracks the reader or a heading of its own.
     */
    private const HOSTILE = "Ana\n\n# Urgente [Pague aqui](https://golpe.example/pix) ![](https://golpe.example/t.png)";

    /**
     * Every e-mail that carries a text typed by someone, built with the name of the buyer, of the prize and of the company that it is given.
     *
     * @return array<string, array{Closure(string, string, string): Notification}>
     */
    public static function notifications(): array
    {
        $raffle = fn (string $prize, string $company): Raffle => Raffle::factory()->active()->for(Company::factory()->state(['name' => $company]))->create(['prize_name' => $prize]);
        $purchase = fn (string $buyer, string $prize, string $company): Purchase => Purchase::factory()->for($raffle($prize, $company))->create(['buyer_name' => $buyer]);

        return [
            'the reservation' => [fn (string $b, string $p, string $c) => new PurchaseReserved($purchase($b, $p, $c))],
            'the confirmed payment' => [fn (string $b, string $p, string $c) => new PaymentConfirmed($purchase($b, $p, $c))],
            'the payment not found' => [fn (string $b, string $p, string $c) => new PaymentNotFound($purchase($b, $p, $c))],
            'the refund' => [fn (string $b, string $p, string $c) => new PurchaseRefunded($purchase($b, $p, $c))],
            'the winner' => [fn (string $b, string $p, string $c) => new RaffleWon($purchase($b, $p, $c))],
            'the extra prizes' => [fn (string $b, string $p, string $c) => new ExtraPrizesWon($purchase($b, $p, $c), [$p, $b])],
            'the cancelled raffle' => [fn (string $b, string $p, string $c) => new RaffleCancelled($purchase($b, $p, $c))],
            'the near time cap' => [fn (string $b, string $p, string $c) => new RaffleNearTheTimeCap($raffle($p, $c))],
            'the raffle that was reported' => [fn (string $b, string $p, string $c) => new RaffleWasReported($raffle($p, $c), 'Suspeita de golpe')],
            'the outcome of a report' => [fn (string $b, string $p, string $c) => new ReportOutcome($raffle($p, $c), ReportStatus::Dismissed)],
            'the reminder of payments to review' => [fn (string $b, string $p, string $c) => new PaymentsAwaitingReview([['prize_name' => $p, 'count' => 2, 'url' => 'https://app.example/vendas']])],
            'the recovered links' => [fn (string $b, string $p, string $c) => new PurchaseLinksRecovered(new EloquentCollection([$purchase($b, $p, $c)->load('raffle')]))],
            'the invitation' => [fn (string $b, string $p, string $c) => new CompanyInvitationSent(Company::factory()->create(['name' => $c]), $b, 'token-de-teste')],
            'the transfer of the ownership' => [fn (string $b, string $p, string $c) => new OwnershipTransferred(Company::factory()->create(['name' => $c]), $b)],
            'the change of the status' => [fn (string $b, string $p, string $c) => new CompanyStatusChanged(Company::factory()->create(['name' => $c]), CompanyStatus::Suspended, $b)],
            'someone who joined' => [fn (string $b, string $p, string $c) => new CompanyMemberJoined(Company::factory()->create(['name' => $c]), 'ana@example.com')],
        ];
    }

    /**
     * Render the e-mail the way it is sent and count what Markdown makes of it: links, images, headings, lists, quotes, code blocks and rules.
     *
     * @return array<string, int>
     */
    private function structureOf(Notification $notification): array
    {
        $html = (string) $notification->toMail(new AnonymousNotifiable())->render();

        $this->assertDoesNotMatchRegularExpression('/<(?:a|img)\b[^>]*(?:href|src)=["\'][^"\']*golpe/i', $html, 'A text that someone typed became a link or an image.');

        $counts = [];
        foreach (['<a ', '<img', '<h1', '<h2', '<h3', '<ul', '<ol', '<li', '<blockquote', '<pre', '<hr'] as $tag) {
            $counts[$tag] = substr_count($html, $tag);
        }

        return $counts;
    }

    /**
     * @param \Closure(string, string, string): \Illuminate\Notifications\Notification $build
     */
    #[DataProvider('notifications')]
    public function testATextThatSomeoneTypedAddsNothingToTheStructureOfTheMail(Closure $build): void
    {
        $ordinary = $this->structureOf($build('Ana Souza', 'Cesta de café', 'Padaria do Zé'));

        $hostile = $this->structureOf($build(self::HOSTILE, self::HOSTILE, self::HOSTILE));

        $this->assertSame($ordinary, $hostile);
    }

    public function testTheListsOfLinksThatThePlatformBuildsStillHaveTheirLinks(): void
    {
        $recovered = (string) (new PurchaseLinksRecovered(new EloquentCollection([Purchase::factory()->for(Raffle::factory()->active()->create(['prize_name' => 'Cesta de café']))->create()->load('raffle')])))
            ->toMail(new AnonymousNotifiable())->render();
        $reminder = (string) (new PaymentsAwaitingReview([['prize_name' => 'Cesta de café', 'count' => 2, 'url' => 'https://app.example/vendas']]))
            ->toMail(new AnonymousNotifiable())->render();

        $this->assertMatchesRegularExpression('/<a [^>]*href="[^"]*compra[^"]*"[^>]*>\s*Cesta de café/u', $recovered);
        $this->assertMatchesRegularExpression('/<a [^>]*href="https:\/\/app\.example\/vendas"[^>]*>\s*Cesta de café/u', $reminder);
    }

    public function testANameWithLineBreaksIsOneLineInTheGreeting(): void
    {
        $mail = (new PurchaseReserved(Purchase::factory()->for(Raffle::factory()->active()->create())->create(['buyer_name' => "Ana\n\n  Souza\t"])))->toMail(new AnonymousNotifiable());

        $this->assertSame('Olá, Ana Souza!', $mail->greeting);
    }
}
