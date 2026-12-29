<?php

namespace Tests\Feature;

use App\Enums\Users\InternalRole;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LandingTest extends TestCase
{
    use RefreshDatabase;

    public function testAnyoneOpensTheFirstPageWithNoAccount(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('landing')
                ->where('staff', ['admin' => false, 'support' => false])
                ->where('auth.user', null));
    }

    public function testTheHomeRouteIsTheRootOfTheSite(): void
    {
        $this->assertSame(url('/'), route('home'));
    }

    public function testAnOrganizerSeesNoInternalArea(): void
    {
        $member = CompanyMember::factory()->owner()->create();

        $this->actingAs($member->user)
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('staff', ['admin' => false, 'support' => false])->where('auth.user.id', $member->user_id));
    }

    public function testTheSupportSeesTheSupportAreaButNotTheAdminOne(): void
    {
        $this->actingAs(User::factory()->internal(InternalRole::Support)->create())
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('staff', ['admin' => false, 'support' => true]));
    }

    public function testTheAdminSeesBothAreasSinceTheAdminAlsoWorksInTheSupport(): void
    {
        $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('staff', ['admin' => true, 'support' => true]));
    }

    public function testASellerGetsNoInternalArea(): void
    {
        $this->actingAs(User::factory()->internal(InternalRole::Seller)->create())
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('staff', ['admin' => false, 'support' => false]));
    }

    public function testThePageNeverListsRaffles(): void
    {
        $raffle = Raffle::factory()->active()->create(['prize_name' => 'Prêmio Zyrkowski']);

        $response = $this->get('/');

        $this->assertStringNotContainsString('Zyrkowski', $response->getContent());
        $this->assertStringNotContainsString($raffle->slug, $response->getContent());
    }

    public function testTheLinksToTheInternalAreasStayProtectedWhateverThePageShows(): void
    {
        $organizer = CompanyMember::factory()->owner()->create()->user;

        $this->actingAs($organizer)->get('/admin/empresas')->assertNotFound();
        $this->actingAs($organizer)->get('/admin/auditoria')->assertNotFound();
        $this->actingAs($organizer)->get('/suporte/sorteios')->assertNotFound();
        $this->actingAs($organizer)->get('/suporte/denuncias')->assertNotFound();
    }

    public function testAGuestIsSentToTheLoginWhenTryingTheInternalAddresses(): void
    {
        foreach (['/admin/empresas', '/admin/auditoria', '/suporte/sorteios', '/suporte/denuncias'] as $address) {
            $this->get($address)->assertRedirect(route('login'));
        }
    }
}
