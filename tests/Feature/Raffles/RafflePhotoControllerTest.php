<?php

namespace Tests\Feature\Raffles;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Models\RafflePhoto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RafflePhotoControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake();
    }

    public function testSendsAPhotoAndGoesBack(): void
    {
        [$user, $company, $raffle] = $this->draft();

        $this->actingAs($user)
            ->from('/detalhes')
            ->post(route('company.raffles.photos.store', [$company, $raffle]), ['photo' => UploadedFile::fake()->image('a.png', 600, 400)])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/detalhes');

        $photo = $raffle->photos()->sole();
        Storage::assertExists($photo->path);
    }

    public function testTheDetailsScreenListsThePhotosWithTheirAddresses(): void
    {
        [$user, $company, $raffle] = $this->draft();
        $photo = RafflePhoto::factory()->for($raffle)->create(['path' => 'raffles/1/capa.jpg']);

        $this->actingAs($user)
            ->get(route('company.raffles.details.edit', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('raffle.photos', [['id' => $photo->id, 'url' => Storage::url('raffles/1/capa.jpg')]])
                ->where('raffle.photos_open', true)
                ->where('raffle.photo_limit', 5));
    }

    public function testRefusesWhatIsNotAnImageOfTheAcceptedTypes(): void
    {
        [$user, $company, $raffle] = $this->draft();
        $url = route('company.raffles.photos.store', [$company, $raffle]);

        $this->actingAs($user)->post($url, [])->assertSessionHasErrors('photo');
        $this->actingAs($user)->post($url, ['photo' => 'texto'])->assertSessionHasErrors('photo');
        $this->actingAs($user)->post($url, ['photo' => UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
        $this->actingAs($user)->post($url, ['photo' => UploadedFile::fake()->create('desenho.svg', 10, 'image/svg+xml')])->assertSessionHasErrors('photo');
        $this->actingAs($user)->post($url, ['photo' => UploadedFile::fake()->create('foto.jpg', 10, 'text/html')])->assertSessionHasErrors('photo');
        $this->actingAs($user)->post($url, ['photo' => UploadedFile::fake()->image('a.gif')])->assertSessionHasErrors('photo');

        $this->assertSame(0, $raffle->photos()->count());
    }

    public function testTheSizeLimitIsThreeMegabytes(): void
    {
        [$user, $company, $raffle] = $this->draft();
        $url = route('company.raffles.photos.store', [$company, $raffle]);

        $this->actingAs($user)->post($url, ['photo' => UploadedFile::fake()->image('big.jpg')->size(3073)])->assertSessionHasErrors('photo');
        $this->actingAs($user)->post($url, ['photo' => UploadedFile::fake()->image('ok.jpg')->size(3072)])->assertSessionHasNoErrors();

        $this->assertSame(1, $raffle->photos()->count());
    }

    public function testExplainsWhenTheLimitOfPhotosWasReached(): void
    {
        [$user, $company, $raffle] = $this->draft();
        RafflePhoto::factory()->count(5)->for($raffle)->create();

        $this->actingAs($user)
            ->post(route('company.raffles.photos.store', [$company, $raffle]), ['photo' => UploadedFile::fake()->image('a.jpg')])
            ->assertSessionHasErrors(['photo' => 'Cada sorteio tem no máximo 5 fotos. Remova uma para enviar outra.']);
    }

    public function testRemovesAPhoto(): void
    {
        [$user, $company, $raffle] = $this->draft();
        Storage::put('raffles/1/a.jpg', 'x');
        $photo = RafflePhoto::factory()->for($raffle)->create(['path' => 'raffles/1/a.jpg']);

        $this->actingAs($user)
            ->delete(route('company.raffles.photos.destroy', [$company, $raffle, $photo]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('raffle_photos', ['id' => $photo->id]);
        Storage::assertMissing('raffles/1/a.jpg');
    }

    public function testMovesAPhotoAndMakesAnotherTheCover(): void
    {
        [$user, $company, $raffle] = $this->draft();
        $a = RafflePhoto::factory()->for($raffle)->create(['position' => 1]);
        $b = RafflePhoto::factory()->for($raffle)->create(['position' => 2]);
        $c = RafflePhoto::factory()->for($raffle)->create(['position' => 3]);

        $this->actingAs($user)
            ->from('/detalhes')
            ->patch(route('company.raffles.photos.move', [$company, $raffle, $c]), ['direction' => 'up'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/detalhes');
        $this->assertSame([$a->id, $c->id, $b->id], $raffle->photos()->pluck('id')->all());

        $this->actingAs($user)->patch(route('company.raffles.photos.cover', [$company, $raffle, $b]))->assertSessionHasNoErrors();
        $this->assertSame([$b->id, $a->id, $c->id], $raffle->photos()->pluck('id')->all());
    }

    public function testRefusesADirectionThatIsNotUpOrDown(): void
    {
        [$user, $company, $raffle] = $this->draft();
        $photo = RafflePhoto::factory()->for($raffle)->create(['position' => 1]);

        $this->actingAs($user)->patch(route('company.raffles.photos.move', [$company, $raffle, $photo]), ['direction' => 'sideways'])->assertSessionHasErrors('direction');
        $this->actingAs($user)->patch(route('company.raffles.photos.move', [$company, $raffle, $photo]), [])->assertSessionHasErrors('direction');
    }

    public function testTheDetailsScreenListsThePhotosInTheirOrder(): void
    {
        [$user, $company, $raffle] = $this->draft();
        $second = RafflePhoto::factory()->for($raffle)->create(['path' => 'raffles/1/b.jpg', 'position' => 2]);
        $first = RafflePhoto::factory()->for($raffle)->create(['path' => 'raffles/1/a.jpg', 'position' => 1]);

        $this->actingAs($user)
            ->get(route('company.raffles.details.edit', [$company, $raffle]))
            ->assertInertia(fn (Assert $page) => $page->where('raffle.photos.0.id', $first->id)->where('raffle.photos.1.id', $second->id));
    }

    public function testNeitherMovingNorTheCoverReachThePhotoOfAnotherRaffleOrAStranger(): void
    {
        [$user, $company, $raffle] = $this->draft();
        $foreign = RafflePhoto::factory()->create(['position' => 1]);
        $mine = RafflePhoto::factory()->for($raffle)->create(['position' => 1]);

        $this->actingAs($user)->patch(route('company.raffles.photos.move', [$company, $raffle, $foreign]), ['direction' => 'up'])->assertNotFound();
        $this->actingAs($user)->patch(route('company.raffles.photos.cover', [$company, $raffle, $foreign]))->assertNotFound();
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->patch(route('company.raffles.photos.move', [$company, $raffle, $mine]), ['direction' => 'up'])->assertNotFound();
        $this->actingAs($stranger)->patch(route('company.raffles.photos.cover', [$company, $raffle, $mine]))->assertNotFound();
    }

    public function testSendsAGuestToTheLoginOnTheNewRoutes(): void
    {
        $photo = RafflePhoto::factory()->create();

        $this->patch(route('company.raffles.photos.move', [$photo->raffle->company, $photo->raffle, $photo]), ['direction' => 'up'])->assertRedirect(route('login'));
        $this->patch(route('company.raffles.photos.cover', [$photo->raffle->company, $photo->raffle, $photo]))->assertRedirect(route('login'));
    }

    public function testANewPhotoGoesLast(): void
    {
        [$user, $company, $raffle] = $this->draft();
        RafflePhoto::factory()->for($raffle)->create(['position' => 5]);

        $this->actingAs($user)->post(route('company.raffles.photos.store', [$company, $raffle]), ['photo' => UploadedFile::fake()->image('a.png')]);

        $this->assertSame([5, 6], $raffle->photos()->pluck('position')->all());
    }

    public function testCannotRemoveThePhotoOfAnotherRaffle(): void
    {
        [$user, $company, $raffle] = $this->draft();
        $foreign = RafflePhoto::factory()->create();
        $sibling = RafflePhoto::factory()->for(Raffle::factory()->for($company))->create();

        $this->actingAs($user)->delete(route('company.raffles.photos.destroy', [$company, $raffle, $foreign]))->assertNotFound();
        $this->actingAs($user)->delete(route('company.raffles.photos.destroy', [$company, $raffle, $sibling]))->assertNotFound();

        $this->assertDatabaseHas('raffle_photos', ['id' => $foreign->id]);
        $this->assertDatabaseHas('raffle_photos', ['id' => $sibling->id]);
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $photo = RafflePhoto::factory()->create();

        $this->post(route('company.raffles.photos.store', [$photo->raffle->company, $photo->raffle]), [])->assertRedirect(route('login'));
        $this->delete(route('company.raffles.photos.destroy', [$photo->raffle->company, $photo->raffle, $photo]))->assertRedirect(route('login'));
    }

    public function testAStrangerIsTurnedAway(): void
    {
        [, $company, $raffle] = $this->draft();
        $photo = RafflePhoto::factory()->for($raffle)->create();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->post(route('company.raffles.photos.store', [$company, $raffle]), ['photo' => UploadedFile::fake()->image('a.jpg')])->assertNotFound();
        $this->actingAs($stranger)->delete(route('company.raffles.photos.destroy', [$company, $raffle, $photo]))->assertNotFound();

        $this->assertSame(1, $raffle->photos()->count());
    }

    /**
     * Create a draft and a member of its company.
     *
     * @return array{User, Company, Raffle}
     */
    private function draft(): array
    {
        $member = CompanyMember::factory()->create();

        return [$member->user, $member->company, Raffle::factory()->for($member->company)->create()];
    }
}
