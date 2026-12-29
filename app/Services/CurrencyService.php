<?php

namespace App\Services;

use InvalidArgumentException;

class CurrencyService
{
    /** Maximum order total supported by the DECIMAL(15, 2) orders.total column. */
    public const MAX_ORDER_TOTAL_MINOR_UNITS = 999_999_999_999_999;
    /**
     * Convert an amount to the base currency.
     *
     * The returned float is kept for backward compatibility.
     * Financial calculations should use convertToBaseMinorUnits().
     */
    public function convertToBase(string|int|float $amount, string $currency): float
    {
        return $this->convertToBaseMinorUnits($amount, $currency) / 100;
    }

    /**
     * Convert an amount to the base currency in minor units (cents).
     */
    public function convertToBaseMinorUnits(
        string|int|float $amount,
        string $currency
    ): int {
        $rates = config('currency.rates');

        if (!isset($rates[$currency])) {
            throw new InvalidArgumentException(
                "Unsupported currency: {$currency}"
            );
        }

        // Convert the original amount to cents without float arithmetic.
        $amountInCents = $this->toScaledInteger($amount, 2);

        // Keep exchange rates at six decimal places.
        $rateScale = 1_000_000;
        $rate = $this->toScaledInteger($rates[$currency], 6);

        // Multiply using integers, then round half up.
        $converted = $amountInCents * $rate;

        $sign = $converted < 0 ? -1 : 1;

        $convertedInCents = intdiv(
            abs($converted) + intdiv($rateScale, 2),
            $rateScale
        );

        return $convertedInCents * $sign;
    }

    /**
     * Get the base currency.
     */
    public function baseCurrency(): string
    {
        return config('currency.base');
    }

    /**
     * Get the exchange rate for a currency.
     */
    public function rate(string $currency): float
    {
        $rates = config('currency.rates');

        if (!isset($rates[$currency])) {
            throw new InvalidArgumentException(
                "Unsupported currency: {$currency}"
            );
        }

        return (float) $rates[$currency];
    }

    /**
     * Convert a decimal value to an integer at the requested scale.
     *
     * Example:
     * 19.99 with scale 2 becomes 1999.
     */
    private function toScaledInteger(
        string|int|float $value,
        int $decimalPlaces
    ): int {
        $value = trim((string) $value);

        if (!preg_match('/^([+-]?)(\d+)(?:\.(\d*))?$/', $value, $matches)) {
            throw new InvalidArgumentException('Invalid monetary value.');
        }

        $sign = ($matches[1] ?? '') === '-' ? -1 : 1;
        $whole = (int) $matches[2];
        $fraction = $matches[3] ?? '';

        $fractionForScale = str_pad(
            substr($fraction, 0, $decimalPlaces),
            $decimalPlaces,
            '0'
        );

        $scaled = ($whole * (10 ** $decimalPlaces))
            + (int) $fractionForScale;

        // Round half up if there are additional decimal places.
        if (
            isset($fraction[$decimalPlaces])
            && (int) $fraction[$decimalPlaces] >= 5
        ) {
            $scaled++;
        }

        return $scaled * $sign;
    }

    /**
     * Format minor units as a decimal monetary amount.
     *
     * Example: 2299 becomes "22.99".
     */
    public function formatMinorUnits(int $amount): string
    {
        $sign = $amount < 0 ? '-' : '';

        $absoluteAmount = abs($amount);

        $whole = intdiv($absoluteAmount, 100);
        $fraction = $absoluteAmount % 100;

        return $sign . $whole . '.' . str_pad(
            (string) $fraction,
            2,
            '0',
            STR_PAD_LEFT
        );
    }
}