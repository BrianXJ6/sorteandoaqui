<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function testValidationMessagesAreInPortuguese(): void
    {
        $this->skipUnlessFortifyHas(Features::registration());

        $this->post(route('register.store'), [])
            ->assertSessionHasErrors([
                'name' => 'O campo nome é obrigatório.',
                'email' => 'O campo e-mail é obrigatório.',
            ]);
    }

    public function testVerificationEmailIsInPortuguese(): void
    {
        $user = User::factory()->unverified()->create();

        $mail = (new VerifyEmail())->toMail($user);

        $this->assertSame('Confirme o seu endereço de e-mail', $mail->subject);
    }
}
