<?php

namespace Tests\Feature\Notifications\Companies;

use App\Enums\Companies\CompanyStatus;
use App\Models\Company;
use App\Notifications\Companies\CompanyStatusChanged;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyStatusChangedTest extends TestCase
{
    use RefreshDatabase;

    public function testTellsASuspensionWithTheReasonAndWhatItMeansForTheSales(): void
    {
        $company = Company::factory()->create(['name' => 'Padaria do Zé']);

        $mail = (new CompanyStatusChanged($company, CompanyStatus::Suspended, 'Denúncias de compradores.'))->toMail(new \stdClass());

        $this->assertSame('A empresa Padaria do Zé foi suspensa', $mail->subject);
        $this->assertContains('A conta da empresa Padaria do Zé foi suspensa pela plataforma.', $mail->introLines);
        $this->assertContains('Motivo informado: Denúncias de compradores.', $mail->introLines);
        $this->assertStringContainsString('nenhuma venda nova é feita', implode(' ', $mail->introLines));
        $this->assertSame(route('company.dashboard', $company), $mail->actionUrl);
    }

    public function testTellsABlockInItsOwnWords(): void
    {
        $company = Company::factory()->create(['name' => 'Padaria do Zé']);

        $mail = (new CompanyStatusChanged($company, CompanyStatus::Blocked, 'Fraude comprovada.'))->toMail(new \stdClass());

        $this->assertSame('A empresa Padaria do Zé foi bloqueada', $mail->subject);
        $this->assertContains('Motivo informado: Fraude comprovada.', $mail->introLines);
    }

    public function testAReactivationSaysThatEverythingIsBackAndGivesNoReason(): void
    {
        $company = Company::factory()->create(['name' => 'Padaria do Zé']);

        $mail = (new CompanyStatusChanged($company, CompanyStatus::Active, null))->toMail(new \stdClass());

        $this->assertSame('A empresa Padaria do Zé foi reativada', $mail->subject);
        $this->assertContains('Os sorteios voltam a aparecer para o público e as vendas podem continuar.', $mail->introLines);
        $this->assertStringNotContainsString('Motivo', implode(' ', $mail->introLines));
    }

    public function testGoesByMailInTheQueueAfterTheCommit(): void
    {
        $notification = new CompanyStatusChanged(Company::factory()->create(), CompanyStatus::Suspended, 'x');

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }
}
