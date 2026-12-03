<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Classes;

use InvalidArgumentException;

/**
 * Exact arithmetic on Nano amounts. 1 XNO is 10^30 raw, which does not fit in
 * a PHP integer or float, so raw amounts are handled as decimal strings.
 */
class NanoAmount
{
    public const RAW_DECIMALS = 30;

    /**
     * Raw digits below this many places are used as the payment tag; the
     * displayed price is rounded up to the remaining 6 XNO decimal places.
     */
    public const TAG_DIGITS = 24;

    /**
     * Converts an XNO decimal string (e.g. "1.5") to raw.
     */
    public static function toRaw(string $xno): string
    {
        throw_unless(
            preg_match('/^(\d+)(?:\.(\d{1,30}))?$/', $xno, $matches),
            new InvalidArgumentException(sprintf('Invalid XNO amount [%s]', $xno)),
        );

        $raw = $matches[1].str_pad($matches[2] ?? '', self::RAW_DECIMALS, '0');

        return self::normalize($raw);
    }

    /**
     * Converts a raw amount to an XNO decimal string without losing precision.
     */
    public static function fromRaw(string $raw): string
    {
        $raw = str_pad(self::normalize($raw), self::RAW_DECIMALS + 1, '0', STR_PAD_LEFT);

        $whole = substr($raw, 0, -self::RAW_DECIMALS);
        $fraction = rtrim(substr($raw, -self::RAW_DECIMALS), '0');

        return $fraction === '' ? $whole : $whole.'.'.$fraction;
    }

    /**
     * Converts a store currency amount to raw using the price of 1 XNO in that
     * currency. The result is rounded up to 0.000001 XNO and the payment tag is
     * written into the raw digits below that, so each order has its own amount.
     */
    public static function fromFiat(float|int|string $amount, string $xnoPrice, int $tag = 0): string
    {
        $amount = self::decimalToScaledInt(number_format((float)$amount, 8, '.', ''));
        $price = self::decimalToScaledInt($xnoPrice);

        throw_if($price === 0, new InvalidArgumentException('The XNO price must be greater than zero'));
        throw_if($tag < 0, new InvalidArgumentException('Invalid payment tag'));

        // amount / price in units of 0.000001 XNO, rounded up.
        [$micro, $remainder] = self::divide($amount.'000000', $price);
        if ($remainder > 0) {
            $micro = self::increment($micro);
        }

        return self::normalize($micro.str_pad((string)$tag, self::TAG_DIGITS, '0', STR_PAD_LEFT));
    }

    /**
     * Returns the payment tag carried in the lowest raw digits of an amount.
     */
    public static function tag(string $raw): int
    {
        return (int)substr(str_pad(self::normalize($raw), self::TAG_DIGITS, '0', STR_PAD_LEFT), -self::TAG_DIGITS);
    }

    /**
     * Compares two raw amounts: -1, 0 or 1.
     */
    public static function compare(string $left, string $right): int
    {
        $left = self::normalize($left);
        $right = self::normalize($right);

        return strlen($left) <=> strlen($right) ?: strcmp($left, $right) <=> 0;
    }

    public static function isRaw(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{1,39}$/', $value) === 1;
    }

    protected static function normalize(string $raw): string
    {
        throw_unless(preg_match('/^\d+$/', $raw), new InvalidArgumentException(sprintf('Invalid raw amount [%s]', $raw)));

        return ltrim($raw, '0') ?: '0';
    }

    /**
     * Parses a non-negative decimal string with up to 8 decimals into an integer scaled by 10^8.
     */
    protected static function decimalToScaledInt(string $value): int
    {
        throw_unless(
            preg_match('/^(\d{1,9})(?:\.(\d{1,8}))?$/', trim($value), $matches),
            new InvalidArgumentException(sprintf('Invalid decimal amount [%s]', $value)),
        );

        return (int)($matches[1].str_pad($matches[2] ?? '', 8, '0'));
    }

    /**
     * Long division of a decimal string by a positive integer.
     *
     * @return array{0: string, 1: int} quotient and remainder
     */
    protected static function divide(string $dividend, int $divisor): array
    {
        $quotient = '';
        $remainder = 0;
        foreach (str_split($dividend) as $digit) {
            $remainder = $remainder * 10 + (int)$digit;
            $quotient .= intdiv($remainder, $divisor);
            $remainder %= $divisor;
        }

        return [self::normalize($quotient), $remainder];
    }

    protected static function increment(string $value): string
    {
        $digits = str_split(strrev($value));
        foreach ($digits as $index => $digit) {
            if ($digit !== '9') {
                $digits[$index] = (string)((int)$digit + 1);

                return strrev(implode('', $digits));
            }

            $digits[$index] = '0';
        }

        return '1'.strrev(implode('', $digits));
    }
}
