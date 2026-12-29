<?php

namespace Tests\Feature\Admin;

use App\Enums\Users\InternalRole;
use App\Http\Controllers\Admin\AuditController;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use OwenIt\Auditing\Models\Audit;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAuditExportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{?InternalRole}>
     */
    public static function whoIsNotAdmin(): array
    {
        return [
            'a user with no role' => [null],
            'support' => [InternalRole::Support],
            'seller' => [InternalRole::Seller],
        ];
    }

    public function testSendsAGuestToTheLogin(): void
    {
        $this->get(route('admin.audits.export'))->assertRedirect(route('login'));
    }

    #[DataProvider('whoIsNotAdmin')]
    public function testTheDownloadDoesNotExistForWhoIsNotAdmin(?InternalRole $role): void
    {
        $user = $role === null ? User::factory()->create() : User::factory()->internal($role)->create();

        $this->actingAs($user)->get(route('admin.audits.export'))->assertNotFound();
    }

    public function testAnAdminDownloadsTheTrailAsASpreadsheetWithItsHeaderAndTheDay(): void
    {
        $this->travelTo(Carbon::parse('2027-02-03 10:00:00'));
        $admin = User::factory()->internal(InternalRole::Admin)->create();
        $company = Company::factory()->create(['name' => 'Padaria do Zé']);
        $this->audit($company, 'updated', User::factory()->create(['name' => 'Ana Souza']), ['status' => 'active'], ['status' => 'suspended', 'status_reason' => 'Fraude.']);

        $response = $this->actingAs($admin)->get(route('admin.audits.export'));

        $response->assertOk()->assertDownload('auditoria-2027-02-03.csv');
        $this->assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));
        $rows = $this->rowsOf($response->streamedContent());
        $this->assertSame(['Quando', 'Quem', 'Assunto', 'O que foi feito', 'Item', 'Detalhe', 'Antes', 'Depois', 'Motivo'], $rows[0]);
        $this->assertCount(2, $rows);
        $this->assertSame('Ana Souza', $rows[1][1]);
        $this->assertSame('Contas', $rows[1][2]);
        $this->assertSame('Padaria do Zé', $rows[1][4]);
        $this->assertSame('{"status":"active"}', $rows[1][6]);
        $this->assertSame('Fraude.', $rows[1][8]);
    }

    public function testTheFileStartsWithTheMarkThatMakesTheSpreadsheetReadAccents(): void
    {
        $content = $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())->get(route('admin.audits.export'))->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
    }

    public function testAnActionOfTheSystemIsNamedAsSuch(): void
    {
        $this->audit(Company::factory()->create(), 'updated', null, ['status' => 'active'], ['status' => 'blocked']);

        $rows = $this->rowsOf($this->actingAs(User::factory()->internal(InternalRole::Admin)->create())->get(route('admin.audits.export'))->streamedContent());

        $this->assertSame('sistema', $rows[1][1]);
    }

    public function testCarriesTheSameFiltersAsTheScreen(): void
    {
        $company = Company::factory()->create();
        $ana = User::factory()->create(['name' => 'Ana Souza']);
        $bruno = User::factory()->create(['name' => 'Bruno Lima']);
        $this->audit($company, 'updated', $ana, [], ['status' => 'a'], at: Carbon::parse('2026-12-10 12:00:00'));
        $this->audit($company, 'updated', $bruno, [], ['status' => 'b'], at: Carbon::parse('2026-12-11 12:00:00'));
        $this->audit(Purchase::factory()->create(), 'payment_confirmed', $ana, ['status' => 'under_review'], ['status' => 'paid'], at: Carbon::parse('2026-12-11 12:00:00'));
        $admin = User::factory()->internal(InternalRole::Admin)->create();

        $names = fn (array $filter): array => array_column(array_slice($this->rowsOf($this->actingAs($admin)->get(route('admin.audits.export', $filter))->streamedContent()), 1), 1);

        $this->assertEqualsCanonicalizing(['Ana Souza', 'Bruno Lima', 'Ana Souza'], $names([]));
        $this->assertEqualsCanonicalizing(['Ana Souza', 'Ana Souza'], $names(['q' => 'souza']));
        $this->assertEqualsCanonicalizing(['Ana Souza'], $names(['kind' => 'purchase']));
        $this->assertEqualsCanonicalizing(['Bruno Lima', 'Ana Souza'], $names(['from' => '2026-12-11']));
        $this->assertEqualsCanonicalizing(['Ana Souza'], $names(['to' => '2026-12-10']));
    }

    public function testRefusesAnInvertedPeriodLikeTheScreenDoes(): void
    {
        $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())
            ->get(route('admin.audits.export', ['from' => '2026-12-12', 'to' => '2026-12-10']))
            ->assertSessionHasErrors('to');
    }

    public function testNeverCarriesTheAddressOrTheBrowserOfAnyoneNorWhoBought(): void
    {
        $purchase = Purchase::factory()->create(['buyer_name' => 'Comprador Secreto', 'buyer_email' => 'secreto@example.com']);
        $this->audit($purchase, 'payment_confirmed', User::factory()->create(), ['status' => 'under_review'], ['status' => 'paid'], ip: '203.0.113.77');

        $content = $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())->get(route('admin.audits.export'))->streamedContent();

        foreach (['203.0.113.77', 'phpunit', 'Comprador Secreto', 'secreto@example.com'] as $private) {
            $this->assertStringNotContainsString($private, $content);
        }
    }

    public function testAValueThatASpreadsheetWouldRunAsAFormulaIsShownAsText(): void
    {
        $company = Company::factory()->create(['name' => '=HYPERLINK("http://golpe.example";"clique")']);
        $this->audit($company, 'updated', User::factory()->create(['name' => '@SUM(1+1)']), ['status' => 'active'], ['status' => 'suspended', 'status_reason' => '-2+3']);

        $rows = $this->rowsOf($this->actingAs(User::factory()->internal(InternalRole::Admin)->create())->get(route('admin.audits.export'))->streamedContent());

        $this->assertSame("'@SUM(1+1)", $rows[1][1]);
        $this->assertSame("'=HYPERLINK(\"http://golpe.example\";\"clique\")", $rows[1][4]);
        $this->assertSame("'-2+3", $rows[1][8]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function cells(): array
    {
        return [
            'equals' => ['=1+1', "'=1+1"],
            'plus' => ['+1', "'+1"],
            'minus' => ['-1', "'-1"],
            'at' => ['@x', "'@x"],
            'tab' => ["\tx", "'\tx"],
            'carriage return' => ["\rx", "'\rx"],
            'a sign in the middle' => ['1+1=2 @ casa', '1+1=2 @ casa'],
            'plain text' => ['Fraude comprovada.', 'Fraude comprovada.'],
        ];
    }

    #[DataProvider('cells')]
    public function testOnlyAValueThatStartsLikeAFormulaGetsTheApostrophe(string $value, string $expected): void
    {
        $this->audit(Company::factory()->create(), 'updated', null, ['status' => 'active'], ['status' => 'suspended', 'status_reason' => $value]);

        $content = $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())->get(route('admin.audits.export'))->streamedContent();

        $this->assertSame($expected, $this->rowsOf($content)[1][8]);
    }

    public function testOnePlainCellIsLeftAsItIs(): void
    {
        $this->audit(Company::factory()->create(['name' => 'Padaria do Zé']), 'updated', User::factory()->create(['name' => 'Ana Souza']), [], ['status' => 'x']);

        $rows = $this->rowsOf($this->actingAs(User::factory()->internal(InternalRole::Admin)->create())->get(route('admin.audits.export'))->streamedContent());

        $this->assertSame('Ana Souza', $rows[1][1]);
        $this->assertSame('Padaria do Zé', $rows[1][4]);
    }

    public function testStopsAtTheLimitOfRowsKeepingTheNewest(): void
    {
        $company = Company::factory()->create();
        $now = Carbon::now();
        $rows = [];
        foreach (range(1, AuditController::EXPORT_LIMIT + 5) as $n) {
            $rows[] = [
                'event' => 'updated', 'auditable_type' => $company->getMorphClass(), 'auditable_id' => $company->id,
                'old_values' => '[]', 'new_values' => json_encode(['status_reason' => "motivo {$n}"]), 'url' => 'x', 'ip_address' => '127.0.0.1',
                'user_agent' => 'phpunit', 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 1_000) as $chunk) {
            Audit::query()->insert($chunk);
        }

        $csv = $this->rowsOf($this->actingAs(User::factory()->internal(InternalRole::Admin)->create())->get(route('admin.audits.export'))->streamedContent());

        $this->assertCount(AuditController::EXPORT_LIMIT + 1, $csv);
        $this->assertSame('motivo '.(AuditController::EXPORT_LIMIT + 5), $csv[1][8]);
        $this->assertSame('motivo 6', $csv[AuditController::EXPORT_LIMIT][8]);
    }

    public function testTheSeventhDownloadInAMinuteIsRefused(): void
    {
        $admin = User::factory()->internal(InternalRole::Admin)->create();

        foreach (range(1, 6) as $attempt) {
            $this->actingAs($admin)->get(route('admin.audits.export'))->assertOk();
        }

        $this->actingAs($admin)->get(route('admin.audits.export'))->assertStatus(429);
    }

    public function testAReasonWithALineBreakStaysInOneCell(): void
    {
        $this->audit(Company::factory()->create(), 'updated', null, ['status' => 'active'], ['status' => 'suspended', 'status_reason' => "Primeira linha.\nSegunda linha; com ponto e vírgula e \"aspas\"."]);

        $rows = $this->rowsOf($this->actingAs(User::factory()->internal(InternalRole::Admin)->create())->get(route('admin.audits.export'))->streamedContent());

        $this->assertCount(2, $rows);
        $this->assertSame("Primeira linha.\nSegunda linha; com ponto e vírgula e \"aspas\".", $rows[1][8]);
    }

    public function testEachDownloadLeavesALineInTheLogWithoutTheTextOfTheSearch(): void
    {
        Log::spy();
        $admin = User::factory()->internal(InternalRole::Admin)->create();
        $this->audit(Company::factory()->create(), 'updated', User::factory()->create(['name' => 'Ana Souza']), [], ['status' => 'x']);

        $this->actingAs($admin)->get(route('admin.audits.export', ['q' => 'souza', 'kind' => 'company', 'from' => '2020-01-01']))->assertOk();

        Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $message === 'The audit trail was exported.' && $context === [
            'user_id' => $admin->id,
            'rows' => 1,
            'kind' => 'company',
            'from' => '2020-01-01',
            'to' => null,
            'filtered_by_person' => true,
        ]);
    }

    public function testTheLogSaysThatNoPersonWasSearchedForWhenThereWasNoSearch(): void
    {
        Log::spy();
        $admin = User::factory()->internal(InternalRole::Admin)->create();

        $this->actingAs($admin)->get(route('admin.audits.export', ['q' => '   ']))->assertOk();

        Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $context['filtered_by_person'] === false && $context['rows'] === 0);
    }

    public function testAFailedDownloadIsNotLogged(): void
    {
        Log::spy();

        $this->actingAs(User::factory()->internal(InternalRole::Admin)->create())
            ->get(route('admin.audits.export', ['from' => '2026-12-12', 'to' => '2026-12-10']));

        Log::shouldNotHaveReceived('info');
    }

    /**
     * Read the rows of a file with the separator that the export uses, the way a spreadsheet would, so a cell with a line break stays one cell.
     *
     * @return array<int, array<int, string>>
     */
    private function rowsOf(string $content): array
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, str_replace("\xEF\xBB\xBF", '', $content));
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, null, ';', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }

    private function audit(object $model, string $event, ?User $user, array $old, array $new, string $ip = '127.0.0.1', ?Carbon $at = null): void
    {
        $audit = new Audit();
        $audit->forceFill([
            'user_type' => $user === null ? null : $user->getMorphClass(),
            'user_id' => $user?->id,
            'event' => $event,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'url' => 'http://localhost/test',
            'ip_address' => $ip,
            'user_agent' => 'phpunit',
            'tags' => null,
            'created_at' => $at ?? Carbon::now(),
        ])->save();
    }
}
