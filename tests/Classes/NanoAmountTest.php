<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Tests\Classes;

use Igniter\PayRegister\Classes\NanoAmount;
use InvalidArgumentException;

it('converts XNO to raw', function(string $xno, string $raw): void {
    expect(NanoAmount::toRaw($xno))->toBe($raw);
})->with([
    ['1', '1'.str_repeat('0', 30)],
    ['1.5', '15'.str_repeat('0', 29)],
    ['0.000001', '1'.str_repeat('0', 24)],
    ['0.000000000000000000000000000001', '1'],
    ['133248.297', '133248297'.str_repeat('0', 27)],
    ['0', '0'],
    ['007', '7'.str_repeat('0', 30)],
]);

it('rejects invalid XNO amounts', function(string $xno): void {
    expect(fn() => NanoAmount::toRaw($xno))->toThrow(InvalidArgumentException::class);
})->with(['', '-1', '1.', '.5', '1e3', 'abc', '0.'.str_repeat('0', 30).'1']);

it('converts raw to XNO', function(string $raw, string $xno): void {
    expect(NanoAmount::fromRaw($raw))->toBe($xno);
})->with([
    ['1'.str_repeat('0', 30), '1'],
    ['15'.str_repeat('0', 29), '1.5'],
    ['1', '0.000000000000000000000000000001'],
    ['0', '0'],
    ['5000042'.str_repeat('0', 22).'42', '5.000042000000000000000000000042'],
]);

it('rejects invalid raw amounts', function(string $raw): void {
    expect(fn() => NanoAmount::fromRaw($raw))->toThrow(InvalidArgumentException::class);
})->with(['', '-1', '1.5', 'abc']);

it('converts store currency amounts to raw with the payment tag', function(mixed $amount, string $price, int $tag, string $raw): void {
    expect(NanoAmount::fromFiat($amount, $price, $tag))->toBe($raw);
})->with([
    'exact' => [10, '2', 0, '5'.str_repeat('0', 30)],
    'decimal price' => ['12.50', '0.8', 0, '15625'.str_repeat('0', 27)],
    'rounded up to 0.000001 XNO' => [1, '3', 0, '333334'.str_repeat('0', 24)],
    'rounding carries' => [0.0000095, '1', 0, '1'.str_repeat('0', 25)],
    'with tag' => [10, '2', 42, '5000000'.str_repeat('0', 22).'42'],
    'largest tag' => [10, '2', 999999999, '5000000'.str_repeat('0', 15).'999999999'],
    'zero amount' => [0, '2', 7, '7'],
    'float total' => [23.45, '1.1', 0, '21318182'.str_repeat('0', 24)],
]);

it('rejects invalid conversion parameters', function(mixed $amount, string $price, int $tag): void {
    expect(fn() => NanoAmount::fromFiat($amount, $price, $tag))->toThrow(InvalidArgumentException::class);
})->with([
    'zero price' => [10, '0', 1],
    'negative price' => [10, '-1', 1],
    'non numeric price' => [10, 'abc', 1],
    'too many price decimals' => [10, '0.123456789', 1],
    'negative tag' => [10, '1', -1],
]);

it('reads the payment tag from a raw amount', function(): void {
    expect(NanoAmount::tag(NanoAmount::fromFiat(10, '2', 1234)))->toBe(1234)
        ->and(NanoAmount::tag('5'.str_repeat('0', 30)))->toBe(0)
        ->and(NanoAmount::tag('42'))->toBe(42);
});

it('compares raw amounts', function(string $left, string $right, int $result): void {
    expect(NanoAmount::compare($left, $right))->toBe($result);
})->with([
    ['1', '1', 0],
    ['2', '10', -1],
    ['10', '2', 1],
    ['0010', '10', 0],
    ['1'.str_repeat('0', 30), '9'.str_repeat('9', 28), 1],
    ['12345', '12346', -1],
]);

it('checks raw amount strings', function(mixed $value, bool $result): void {
    expect(NanoAmount::isRaw($value))->toBe($result);
})->with([
    ['1'.str_repeat('0', 30), true],
    ['0', true],
    ['1.5', false],
    ['-1', false],
    ['', false],
    [str_repeat('9', 40), false],
    [1000, false],
    [null, false],
]);
