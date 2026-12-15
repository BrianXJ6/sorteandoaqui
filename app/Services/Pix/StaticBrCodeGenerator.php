<?php

namespace App\Services\Pix;

use App\Models\ReceivingAccount;
use Illuminate\Support\Str;
use InvalidArgumentException;

class StaticBrCodeGenerator
{
    /**
     * Largest receiver name the BR Code accepts, in characters.
     */
    public const MAX_NAME_LENGTH = 25;

    /**
     * Largest receiver city the BR Code accepts, in characters.
     */
    public const MAX_CITY_LENGTH = 15;

    /**
     * Largest transaction identifier the BR Code accepts, in characters.
     */
    public const MAX_TXID_LENGTH = 25;

    /**
     * Largest amount the BR Code accepts, in characters ("9999999999.99").
     */
    private const MAX_AMOUNT_LENGTH = 13;

    /**
     * Placeholder the BR Code standard defines for "no transaction identifier".
     */
    private const NO_TXID = '***';

    /**
     * Build the "copia e cola" text of a static Pix BR Code that pays the receiving account.
     * The same text is what the QR code carries.
     *
     * @param \App\Models\ReceivingAccount $account
     * @param int|null $amountInCents
     * @param string|null $txid
     *
     * @return string
     */
    public function generate(ReceivingAccount $account, ?int $amountInCents = null, ?string $txid = null): string
    {
        $payload = $this->field('00', '01')
            .$this->field('26', $this->field('00', 'br.gov.bcb.pix').$this->field('01', $account->pix_key))
            .$this->field('52', '0000')
            .$this->field('53', '986')
            .($amountInCents === null ? '' : $this->field('54', $this->formatAmount($amountInCents)))
            .$this->field('58', 'BR')
            .$this->field('59', $this->asciiText($account->holder_name, self::MAX_NAME_LENGTH))
            .$this->field('60', $this->asciiText($account->city, self::MAX_CITY_LENGTH))
            .$this->field('62', $this->field('05', $this->transactionId($txid)))
            .'6304';

        return $payload.$this->checksum($payload);
    }

    /**
     * Encode a value as an EMV field: the id, the length with two digits and the value.
     *
     * @param string $id
     * @param string $value
     *
     * @return string
     */
    private function field(string $id, string $value): string
    {
        return $id.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }

    /**
     * Format an amount in cents as the decimal text of the BR Code, with a dot and two places.
     *
     * @param int $amountInCents
     *
     * @return string
     */
    private function formatAmount(int $amountInCents): string
    {
        $amount = sprintf('%d.%02d', intdiv($amountInCents, 100), $amountInCents % 100);

        if ($amountInCents <= 0 || strlen($amount) > self::MAX_AMOUNT_LENGTH) {
            throw new InvalidArgumentException('The Pix amount must be positive and fit in 13 characters.');
        }

        return $amount;
    }

    /**
     * Convert a name or a city to the plain ASCII the BR Code is safe with, within its length limit.
     *
     * @param string $text
     * @param int $maxLength
     *
     * @return string
     */
    private function asciiText(string $text, int $maxLength): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^\x20-\x7E]/', '', Str::ascii($text))));

        if ($text === '') {
            throw new InvalidArgumentException('The Pix name and city need at least one letter.');
        }

        return rtrim(substr($text, 0, $maxLength));
    }

    /**
     * Get the transaction identifier to send, which is the placeholder when none was given.
     *
     * @param string|null $txid
     *
     * @return string
     */
    private function transactionId(?string $txid): string
    {
        if ($txid === null) {
            return self::NO_TXID;
        }

        if (preg_match('/^[A-Za-z0-9]{1,'.self::MAX_TXID_LENGTH.'}$/', $txid) !== 1) {
            throw new InvalidArgumentException('The Pix txid must have 1 to 25 letters or digits.');
        }

        return $txid;
    }

    /**
     * Calculate the CRC16 that closes the BR Code (CRC-16/CCITT-FALSE, polynomial 0x1021, initial value 0xFFFF).
     * The text must already end with the "6304" that names the CRC field, because the CRC covers it.
     *
     * @param string $payload
     *
     * @return string
     */
    private function checksum(string $payload): string
    {
        $crc = 0xFFFF;

        foreach (str_split($payload) as $character) {
            $crc ^= ord($character) << 8;

            for ($bit = 0; $bit < 8; $bit++) {
                $crc = (($crc & 0x8000) !== 0 ? ($crc << 1) ^ 0x1021 : $crc << 1) & 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
