<?php

namespace Tests\Unit\Enums\Payments;

use App\Enums\Payments\PixKeyType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PixKeyTypeTest extends TestCase
{
    /**
     * @return array<string, array{PixKeyType, string, string}>
     */
    public static function normalizationCases(): array
    {
        return [
            'cpf with punctuation' => [PixKeyType::Cpf, '529.982.247-25', '52998224725'],
            'cnpj with punctuation and lower case' => [PixKeyType::Cnpj, '12.abc.345/01de-35', '12ABC34501DE35'],
            'phone with area code in brackets' => [PixKeyType::Phone, '(81) 99999-9999', '+5581999999999'],
            'phone in the international format' => [PixKeyType::Phone, '+55 81 99999-9999', '+5581999999999'],
            'phone with the country code and no plus' => [PixKeyType::Phone, '5581999999999', '+5581999999999'],
            'phone with only the area code' => [PixKeyType::Phone, '81999999999', '+5581999999999'],
            'email keeps its case and loses the spaces around it' => [PixKeyType::Email, '  Maria@Example.com ', 'Maria@Example.com'],
            'random key in upper case' => [
                PixKeyType::Random,
                ' 123E4567-E12B-12D1-A456-426655440000 ',
                '123e4567-e12b-12d1-a456-426655440000',
            ],
        ];
    }

    /**
     * @return array<string, array{PixKeyType, string}>
     */
    public static function validKeys(): array
    {
        return [
            'cpf' => [PixKeyType::Cpf, '52998224725'],
            'another cpf' => [PixKeyType::Cpf, '11144477735'],
            'numeric cnpj' => [PixKeyType::Cnpj, '00038166000105'],
            'alphanumeric cnpj' => [PixKeyType::Cnpj, '12ABC34501DE35'],
            'phone' => [PixKeyType::Phone, '+5561912345678'],
            'email' => [PixKeyType::Email, 'fulano_da_silva.recebedor@example.com'],
            'random key' => [PixKeyType::Random, '123e4567-e12b-12d1-a456-426655440000'],
        ];
    }

    /**
     * @return array<string, array{PixKeyType, string}>
     */
    public static function invalidKeys(): array
    {
        return [
            'cpf with a wrong check digit' => [PixKeyType::Cpf, '52998224726'],
            'cpf with repeated digits' => [PixKeyType::Cpf, '11111111111'],
            'cpf that is too short' => [PixKeyType::Cpf, '5299822472'],
            'cpf with letters' => [PixKeyType::Cpf, '5299822472A'],
            'cnpj with a wrong check digit' => [PixKeyType::Cnpj, '12ABC34501DE36'],
            'cnpj with repeated characters' => [PixKeyType::Cnpj, '00000000000000'],
            'cnpj that is too short' => [PixKeyType::Cnpj, '1234567890123'],
            'cnpj with letters in the check digits' => [PixKeyType::Cnpj, '12ABC34501DEAB'],
            'phone that is too short' => [PixKeyType::Phone, '+556191234567'],
            'phone without the ninth digit' => [PixKeyType::Phone, '+5561812345678'],
            'phone from another country' => [PixKeyType::Phone, '+4961912345678'],
            'text that is not an email' => [PixKeyType::Email, 'not-an-email'],
            'email longer than the BR Code accepts' => [PixKeyType::Email, str_repeat('a', 70).'@example.com'],
            'text that is not a random key' => [PixKeyType::Random, 'not-a-random-key'],
            'random key in upper case, which is not normalized' => [PixKeyType::Random, '123E4567-E12B-12D1-A456-426655440000'],
        ];
    }

    #[DataProvider('normalizationCases')]
    public function testNormalizesTheKeyTypedByAPerson(PixKeyType $type, string $typed, string $expected): void
    {
        $this->assertSame($expected, $type->normalize($typed));
    }

    #[DataProvider('validKeys')]
    public function testAcceptsAValidKey(PixKeyType $type, string $key): void
    {
        $this->assertTrue($type->isValid($key));
    }

    #[DataProvider('invalidKeys')]
    public function testRejectsAnInvalidKey(PixKeyType $type, string $key): void
    {
        $this->assertFalse($type->isValid($key));
    }

    public function testAcceptsAKeyTypedWithPunctuationOnceNormalized(): void
    {
        $type = PixKeyType::Phone;

        $this->assertTrue($type->isValid($type->normalize('(61) 91234-5678')));
    }
}
