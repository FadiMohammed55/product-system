<?php

namespace Tests\Unit;

use App\Services\CurrencyService;
use InvalidArgumentException;
use Tests\TestCase;

class CurrencyServiceTest extends TestCase
{
    public function test_usd_is_converted_to_usd_without_change(): void
    {
        $service = new CurrencyService();

        $result = $service->convertToBase(100, 'USD');

        $this->assertSame(100.00, $result);
    }

    public function test_eur_is_converted_to_usd(): void
    {
        $service = new CurrencyService();

        $result = $service->convertToBase(100, 'EUR');

        $this->assertSame(115.00, $result);
    }

    public function test_ils_is_converted_to_usd(): void
    {
        $service = new CurrencyService();

        $result = $service->convertToBase(100, 'ILS');

        $this->assertSame(33.00, $result);
    }

    public function test_unsupported_currency_throws_exception(): void
    {
        $service = new CurrencyService();

        $this->expectException(InvalidArgumentException::class);

        $service->convertToBase(100, 'GBP');
    }

    public function test_base_currency_is_usd(): void
    {
        $service = new CurrencyService();

        $this->assertSame('USD', $service->baseCurrency());
    }

    public function test_eur_exchange_rate_is_correct(): void
    {
        $service = new CurrencyService();

        $this->assertSame(1.15, $service->rate('EUR'));
    }

    public function test_decimal_amount_is_converted_to_minor_units(): void
    {
        $service = new CurrencyService();

        $result = $service->convertToBaseMinorUnits('19.99', 'EUR');

        $this->assertSame(2299, $result);
    }

    public function test_conversion_rounds_half_up(): void
    {
        $service = new CurrencyService();

        // 0.50 EUR × 1.15 = 0.575 USD
        // Rounded to two decimal places = 0.58 USD.
        $result = $service->convertToBaseMinorUnits('0.50', 'EUR');

        $this->assertSame(58, $result);
    }

    public function test_zero_amount_converts_to_zero_minor_units(): void
    {
        $service = new CurrencyService();

        $result = $service->convertToBaseMinorUnits('0.00', 'EUR');

        $this->assertSame(0, $result);
    }

    public function test_minor_unit_conversion_rejects_unsupported_currency(): void
    {
        $service = new CurrencyService();

        $this->expectException(InvalidArgumentException::class);

        $service->convertToBaseMinorUnits('19.99', 'GBP');
    }

    public function test_minor_units_are_formatted_as_decimal_amounts(): void
    {
        $service = new CurrencyService();

        $this->assertSame('22.99', $service->formatMinorUnits(2299));
        $this->assertSame('1.00', $service->formatMinorUnits(100));
        $this->assertSame('0.05', $service->formatMinorUnits(5));
        $this->assertSame('0.00', $service->formatMinorUnits(0));
    }
}