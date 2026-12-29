<?php

namespace Tests\Feature\Notifications\Companies;

use App\Models\Company;
use App\Notifications\Companies\OwnershipTransferred;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnershipTransferredTest extends TestCase
{
    use RefreshDatabase;

    public function testSaysWhoPassedTheOwnershipOnAndWhatItMeans(): void
    {
        $company = Company::factory()->create(['name' => 'Padaria do Zé']);

        $mail = (new OwnershipTransferred($company, 'José'))->toMail(new \stdClass());

        $this->assertSame('Você agora é o dono da empresa Padaria do Zé', $mail->subject);
        $this->assertContains('José passou a titularidade da empresa Padaria do Zé para você. Agora você é o dono: convida e remove pessoas, cuida das contas de recebimento e do perfil.', $mail->introLines);
        $this->assertSame(route('company.dashboard', $company), $mail->actionUrl);
    }

    public function testGoesByMailInTheQueueAfterTheCommit(): void
    {
        $notification = new OwnershipTransferred(Company::factory()->create(), 'José');

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }
}
