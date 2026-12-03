<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Tests\Classes;

use Igniter\PayRegister\Classes\NanoAddress;

it('accepts valid nano addresses', function(string $address): void {
    expect(NanoAddress::isValid($address))->toBeTrue();
})->with([
    'genesis account' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3',
    'legacy xrb_ prefix' => 'xrb_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3',
    'burn account' => 'nano_1111111111111111111111111111111111111111111111111111hifc8npp',
]);

it('rejects invalid nano addresses', function(mixed $address): void {
    expect(NanoAddress::isValid($address))->toBeFalse();
})->with([
    'wrong checksum' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr4',
    'changed public key' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm737xtoncuohr3',
    'unknown prefix' => 'xno_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3',
    'too short' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr',
    'too long' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr33',
    'character outside alphabet' => 'nano_3t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuoh0l',
    'first character not 1 or 3' => 'nano_4t6k35gi95xu6tergt6p69ck76ogmitsa8mnijtpxm9fkcm736xtoncuohr3',
    'uppercase' => 'NANO_3T6K35GI95XU6TERGT6P69CK76OGMITSA8MNIJTPXM9FKCM736XTONCUOHR3',
    'empty string' => '',
    'null' => null,
    'integer' => 123,
]);

it('computes blake2b digests matching the RFC 7693 test vector', function(): void {
    expect(bin2hex(NanoAddress::blake2b('abc', 64)))->toBe(
        'ba80a53f981c4d0d6a2797b69f12f6e94c212f14685ac4b74b12bb6fdbffa2d1'
        .'7d87c5392aab792dc252d5de4533cc9518d38aa8dbf1925ab92386edd4009923',
    );
});

it('computes blake2b digests matching libsodium', function(int $size, int $length): void {
    $data = substr(str_repeat(hash('sha512', 'nano', true), 5), 0, $size);

    expect(NanoAddress::blake2b($data, $length))->toBe(sodium_crypto_generichash($data, '', $length));
})->with([
    [0, 32],
    [32, 16],
    [32, 32],
    [128, 64],
    [129, 32],
    [300, 48],
]);
