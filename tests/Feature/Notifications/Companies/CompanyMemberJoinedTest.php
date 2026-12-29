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

    public function testSaysWhoJoinedAndWhereToRemoveThePerson(): void
    {
        $company = Company::factory()->create(['name' => 'Padaria do Zé']);

        $mail = (new CompanyMemberJoined($company, 'Ana Souza', 'ana@example.com'))->toMail(new \stdClass());

        $this->assertSame('Uma pessoa entrou na empresa Padaria do Zé', $mail->subject);
        $this->assertContains('Ana Souza (ana@example.com) aceitou o convite e agora colabora com a empresa Padaria do Zé.', $mail->introLines);
        $this->assertContains('Se você não reconhece essa pessoa, remova-a pela página da equipe.', $mail->introLines);
        $this->assertSame(route('company.team.index', $company), $mail->actionUrl);
    }

    public function testTheNameCannotTurnIntoALinkOrFormattingInTheMail(): void
    {
        $company = Company::factory()->create();

        $mail = (new CompanyMemberJoined($company, '[Clique aqui](https://golpe.example) *negrito* <b>x</b> `código`', 'ana@example.com'))->toMail(new \stdClass());

        $intro = $mail->introLines[0];
        $this->assertStringContainsString('Clique aqui', $intro);
        $this->assertStringNotContainsString('](', $intro);
        $this->assertStringNotContainsString('[', $intro);
        $this->assertStringNotContainsString('*', $intro);
        $this->assertStringNotContainsString('<', $intro);
        $this->assertStringNotContainsString('`', $intro);
    }

    public function testGoesByMailInTheQueueAfterTheCommit(): void
    {
        $notification = new CompanyMemberJoined(Company::factory()->create(), 'Ana', 'ana@example.com');

        $this->assertSame(['mail'], $notification->via(new \stdClass()));
        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }
}
