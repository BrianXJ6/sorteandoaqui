<?php

namespace Tests\Feature;

use App\Models\Raffle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PageLayoutsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Get the names of the pages that the front end shows without the layout of the signed-in area, as app.tsx lists them.
     *
     * @return array<int, string>
     */
    private function pagesWithoutTheAppLayout(): array
    {
        preg_match_all("/case name === '([^']+)':\s*(?=case|return null)/", (string) file_get_contents(resource_path('js/app.tsx')), $matches);

        return $matches[1];
    }

    public function testEveryPageLeftWithoutTheAppLayoutStillExists(): void
    {
        $listed = $this->pagesWithoutTheAppLayout();

        $this->assertNotEmpty($listed);
        foreach ($listed as $name) {
            $this->assertFileExists(resource_path("js/pages/{$name}.tsx"), "The layout list of app.tsx names a page that does not exist: {$name}.");
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function publicPages(): array
    {
        return [
            'the first page' => ['home'],
            'the recovery of tickets' => ['purchases.recover'],
            'the page of a raffle' => ['raffles.public'],
        ];
    }

    #[DataProvider('publicPages')]
    public function testThePagesForGuestsAreShownWithoutTheLayoutOfTheSignedInArea(string $route): void
    {
        $parameters = $route === 'raffles.public' ? [Raffle::factory()->active()->create()] : [];

        $component = $this->get(route($route, $parameters))->assertOk()->viewData('page')['component'];

        $this->assertContains($component, $this->pagesWithoutTheAppLayout());
    }
}
