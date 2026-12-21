<?php

namespace Tests\Unit\Services\Qr;

use App\Services\Qr\QrCodeSvgGenerator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class QrCodeSvgGeneratorTest extends TestCase
{
    private const PIX = '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***63041D3D';

    public function testDrawsAnInlineSvgWithoutTheXmlHeader(): void
    {
        $svg = (new QrCodeSvgGenerator())->generate(self::PIX);

        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringEndsWith('</svg>', $svg);
        $this->assertStringNotContainsString('<?xml', $svg);
    }

    public function testDrawsTheImageWithTheRequestedSize(): void
    {
        $this->assertStringContainsString('width="240"', (new QrCodeSvgGenerator())->generate(self::PIX));
        $this->assertStringContainsString('width="320"', (new QrCodeSvgGenerator())->generate(self::PIX, 320));
    }

    public function testDrawsTheSameCodeForTheSameContent(): void
    {
        $generator = new QrCodeSvgGenerator();

        $this->assertSame($generator->generate(self::PIX), $generator->generate(self::PIX));
        $this->assertNotSame($generator->generate(self::PIX), $generator->generate(self::PIX.'0'));
    }

    public function testCarriesALongPixPayload(): void
    {
        $svg = (new QrCodeSvgGenerator())->generate(str_repeat('0', 400));

        $this->assertStringStartsWith('<svg', $svg);
    }

    public function testRefusesToDrawAnEmptyCode(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new QrCodeSvgGenerator())->generate('   ');
    }
}
