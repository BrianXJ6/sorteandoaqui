<?php

namespace App\Enums\Payments;

enum PixKeyType: string
{
    case Cpf = 'cpf';
    case Cnpj = 'cnpj';
    case Phone = 'phone';
    case Email = 'email';
    case Random = 'random';

    /**
     * Largest Pix key the BR Code accepts, in characters.
     */
    public const MAX_LENGTH = 77;

    /**
     * Get the name of the key type shown to people.
     *
     * @return string
     */
    public function label(): string
    {
        return __('payments.pix_key_types.'.$this->value);
    }

    /**
     * Convert a Pix key typed by a person into the format that is stored and sent in the BR Code.
     *
     * @param string $key
     *
     * @return string
     */
    public function normalize(string $key): string
    {
        $key = trim($key);

        return match ($this) {
            self::Cpf => (string) preg_replace('/\D/', '', $key),
            self::Cnpj => strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $key)),
            self::Phone => $this->normalizePhone($key),
            self::Email => $key,
            self::Random => strtolower($key),
        };
    }

    /**
     * Determine whether a normalized Pix key is valid for this type.
     *
     * @param string $key
     *
     * @return bool
     */
    public function isValid(string $key): bool
    {
        return match ($this) {
            self::Cpf => $this->hasValidCpfDigits($key),
            self::Cnpj => $this->hasValidCnpjDigits($key),
            self::Phone => preg_match('/^\+55[1-9]{2}9\d{8}$/', $key) === 1,
            self::Email => strlen($key) <= self::MAX_LENGTH && filter_var($key, FILTER_VALIDATE_EMAIL) !== false,
            self::Random => preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $key) === 1,
        };
    }

    /**
     * Convert a Brazilian mobile number into the international format of the Pix key.
     *
     * @param string $key
     *
     * @return string
     */
    private function normalizePhone(string $key): string
    {
        $digits = (string) preg_replace('/\D/', '', $key);

        if (str_starts_with($key, '+') || (strlen($digits) === 13 && str_starts_with($digits, '55'))) {
            return '+'.$digits;
        }

        return '+55'.$digits;
    }

    /**
     * Determine whether a string of digits is a CPF with correct check digits.
     *
     * @param string $cpf
     *
     * @return bool
     */
    private function hasValidCpfDigits(string $cpf): bool
    {
        if (preg_match('/^\d{11}$/', $cpf) !== 1 || preg_match('/^(\d)\1{10}$/', $cpf) === 1) {
            return false;
        }

        foreach ([9, 10] as $length) {
            $sum = 0;

            for ($position = 0; $position < $length; $position++) {
                $sum += (int) $cpf[$position] * ($length + 1 - $position);
            }

            if ((($sum * 10) % 11) % 10 !== (int) $cpf[$length]) {
                return false;
            }
        }

        return true;
    }

    /**
     * Determine whether a string is a CNPJ, numeric or alphanumeric, with correct check digits.
     *
     * @param string $cnpj
     *
     * @return bool
     */
    private function hasValidCnpjDigits(string $cnpj): bool
    {
        if (preg_match('/^[0-9A-Z]{12}\d{2}$/', $cnpj) !== 1 || preg_match('/^(.)\1{13}$/', $cnpj) === 1) {
            return false;
        }

        foreach ([12, 13] as $length) {
            $sum = 0;

            for ($position = 0; $position < $length; $position++) {
                $sum += (ord($cnpj[$position]) - 48) * (2 + (($length - 1 - $position) % 8));
            }

            $remainder = $sum % 11;

            if (($remainder < 2 ? 0 : 11 - $remainder) !== (int) $cnpj[$length]) {
                return false;
            }
        }

        return true;
    }
}
