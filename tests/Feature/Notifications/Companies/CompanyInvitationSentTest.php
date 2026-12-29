<?php

namespace Tests\Feature\Notifications\Companies;

use App\Models\Company;
use App\Notifications\Companies\CompanyInvitationSent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyInvitationSentTest extends TestCase
{
    use RefreshDatabase;

    public function testSaysWhoInvitedToWhichCompanyAndForHowLong(): void
    {
        $company = Company::factory()->create(['name' => 'Padaria do Zé']);

        $mail = (new CompanyInvitationSent($company, 'José', 'tok123'))->toMail(new \stdClass());

        $this->assertSame('Padaria do Zé convidou você para colaborar', $mail->subject);
        $this->assertContains('José convidou você para ajudar a cuidar dos sorteios de Padaria do Zé.', $mail->introLines);
        $this->assertContains('O convite vale por 7 dias e só funciona para este e-mail.', $mail->introLines);
    }

    public function testTheLinkCarriesTheTokenAndNothingElse(): void
    {
        $mail = (new CompanyInvitationSent(Company::factory()->create(), 'José', 'tok123'))->toMail(new \stdClass());

        $this->assertSame(route('invitations.show', 'tok123'), $mail->actionUrl);
    }

    public function testGoesByMailInTheQueueAfterTheCommit(): void
    {
        $notification = new CompanyInvitationSent(Company::factory()->create(), 'José', 'tok');

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }
}
