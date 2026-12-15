<?php

namespace Tests\Unit\Services\Pix;

use App\Enums\Payments\PixKeyType;
use App\Models\ReceivingAccount;
use App\Services\Pix\StaticBrCodeGenerator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaticBrCodeGeneratorTest extends TestCase
{
    private const RANDOM_KEY = '123e4567-e12b-12d1-a456-426655440000';

    /**
     * @return array<string, array{int, string}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'zero' => [0],
            'negative' => [-100],
            'too large for the field' => [1_000_000_000_000],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidTxids(): array
    {
        return [
            'empty' => [''],
            'with a dash' => ['compra-42'],
            'with a space' => ['compra 42'],
            'with an accent' => ['compraé'],
            'longer than 25 characters' => [str_repeat('a', 26)],
        ];
    }

    public function testBuildsTheOfficialExampleOfTheCentralBank(): void
    {
        $account = $this->account(self::RANDOM_KEY, 'Fulano de Tal', 'BRASILIA');

        $this->assertSame(
            '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***63041D3D',
            $this->generator()->generate($account),
        );
    }

    public function testBuildsThePaymentOfAPurchaseWithTheExactAmountAndItsTxid(): void
    {
        $account = $this->account(self::RANDOM_KEY, 'Maria Silva', 'Recife');

        $this->assertSame(
            '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-426655440000520400005303986540512.345802BR5911Maria Silva6006Recife62100506ABC12363044C3D',
            $this->generator()->generate($account, 1234, 'ABC123'),
        );
    }

    public function testWritesCentsWithTwoDigitsAndTheLargestAmountTheFieldHolds(): void
    {
        $account = $this->account(self::RANDOM_KEY, 'Maria Silva', 'Recife');

        $this->assertStringContainsString('54040.05', $this->generator()->generate($account, 5));
        $this->assertStringContainsString('54139999999999.99', $this->generator()->generate($account, 999_999_999_999, 'A'));
    }

    public function testFoldsAccentsAndKeepsTheNameAndTheCityWithinTheirLimits(): void
    {
        $account = $this->account('52998224725', 'José da Conceição Ávila Souza', 'São José dos Pinhais', PixKeyType::Cpf);

        $this->assertSame(
            '00020126330014br.gov.bcb.pix01115299822472552040000530398654040.055802BR5925Jose da Conceicao Avila S6015Sao Jose dos Pi62120508Compra426304881A',
            $this->generator()->generate($account, 5, 'Compra42'),
        );
    }

    public function testDropsTheSpaceLeftAtTheEndWhenTheNameIsCut(): void
    {
        $account = $this->account(self::RANDOM_KEY, 'Maria Aparecida da Silva Santos', 'Recife');

        $this->assertStringContainsString('5924Maria Aparecida da Silva6006Recife', $this->generator()->generate($account, 100));
    }

    #[DataProvider('invalidAmounts')]
    public function testRejectsAnAmountTheFieldCannotCarry(int $amountInCents): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->generator()->generate($this->account(self::RANDOM_KEY, 'Maria Silva', 'Recife'), $amountInCents);
    }

    #[DataProvider('invalidTxids')]
    public function testRejectsATxidTheStandardDoesNotAllow(string $txid): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->generator()->generate($this->account(self::RANDOM_KEY, 'Maria Silva', 'Recife'), 100, $txid);
    }

    public function testRejectsANameWithNothingToSend(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->generator()->generate($this->account(self::RANDOM_KEY, '   ', 'Recife'), 100);
    }

    /**
     * Build the generator under test.
     */
    private function generator(): StaticBrCodeGenerator
    {
        return new StaticBrCodeGenerator();
    }

    /**
     * Build a receiving account in memory, without saving it.
     */
    private function account(string $key, string $holderName, string $city, PixKeyType $type = PixKeyType::Random): ReceivingAccount
    {
        return new ReceivingAccount([
            'pix_key_type' => $type,
            'pix_key' => $key,
            'holder_name' => $holderName,
            'city' => $city,
        ]);
    }
}
