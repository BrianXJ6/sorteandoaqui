<?php

namespace Tests\Feature\Notifications\Companies;

use App\Models\Company;
use App\Notifications\Companies\CompanyMemberJoined;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyMemberJoinedTest extends TestCase
{
    use RefreshDatabase;

    public function testSaysWhichInvitationWasAcceptedAndWhereToRemoveThePerson(): void
    {
        $company = Company::factory()->create(['name' => 'Padaria do Zé']);

        $mail = (new CompanyMemberJoined($company, 'ana@example.com'))->toMail(new \stdClass());

        $this->assertSame('Uma pessoa entrou na empresa Padaria do Zé', $mail->subject);
        $this->assertContains('O convite enviado para ana@example.com foi aceito, e essa pessoa agora colabora com a empresa Padaria do Zé.', $mail->introLines);
        $this->assertContains('Se você não reconhece essa pessoa, remova-a pela página da equipe.', $mail->introLines);
        $this->assertSame(route('company.team.index', $company), $mail->actionUrl);
    }

    public function testGoesByMailInTheQueueAfterTheCommit(): void
    {
        $notification = new CompanyMemberJoined(Company::factory()->create(), 'ana@example.com');

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }
}
