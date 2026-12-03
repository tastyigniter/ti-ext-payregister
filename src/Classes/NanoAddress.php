<?php

declare(strict_types=1);

namespace Igniter\PayRegister\Classes;

/**
 * Validates Nano (XNO) account addresses.
 *
 * An address is a "nano_" (or legacy "xrb_") prefix followed by 60 characters
 * in Nano's base32 alphabet: 52 characters encode the 256-bit public key
 * (with 4 leading zero bits) and the last 8 encode a 40-bit checksum, which is
 * the byte-reversed BLAKE2b-40 digest of the public key.
 */
class NanoAddress
{
    public const ALPHABET = '13456789abcdefghijkmnopqrstuwxyz';

    public static function isValid(mixed $address): bool
    {
        if (!is_string($address) || !preg_match('/^(?:nano|xrb)_([13][13456789abcdefghijkmnopqrstuwxyz]{59})$/', $address, $matches)) {
            return false;
        }

        $bytes = self::decode($matches[1]);
        $publicKey = substr($bytes, 0, 32);
        $checksum = substr($bytes, 32, 5);

        return hash_equals(strrev(self::blake2b($publicKey, 5)), $checksum);
    }

    /**
     * Decodes the 60 base32 characters after the prefix into 37 bytes:
     * the 32-byte public key followed by the 5-byte checksum.
     */
    protected static function decode(string $encoded): string
    {
        $bits = '';
        foreach (str_split($encoded) as $char) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        // Drop the 4 padding bits in front of the public key.
        $bits = substr($bits, 4);

        $bytes = '';
        foreach (str_split($bits, 8) as $byte) {
            $bytes .= chr((int)bindec($byte));
        }

        return $bytes;
    }

    /**
     * BLAKE2b (RFC 7693) for short unkeyed messages with any digest length.
     * libsodium's generichash cannot produce digests shorter than 16 bytes,
     * which the 5-byte Nano checksum needs.
     */
    public static function blake2b(string $data, int $length): string
    {
        $iv = [
            self::word(0x6A09E667, 0xF3BCC908), self::word(0xBB67AE85, 0x84CAA73B),
            self::word(0x3C6EF372, 0xFE94F82B), self::word(0xA54FF53A, 0x5F1D36F1),
            self::word(0x510E527F, 0xADE682D1), self::word(0x9B05688C, 0x2B3E6C1F),
            self::word(0x1F83D9AB, 0xFB41BD6B), self::word(0x5BE0CD19, 0x137E2179),
        ];
        $sigma = [
            [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15],
            [14, 10, 4, 8, 9, 15, 13, 6, 1, 12, 0, 2, 11, 7, 5, 3],
            [11, 8, 12, 0, 5, 2, 15, 13, 10, 14, 3, 6, 7, 1, 9, 4],
            [7, 9, 3, 1, 13, 12, 11, 14, 2, 6, 5, 10, 4, 0, 15, 8],
            [9, 0, 5, 7, 2, 4, 10, 15, 14, 1, 11, 12, 6, 8, 3, 13],
            [2, 12, 6, 10, 0, 11, 8, 3, 4, 13, 7, 5, 15, 14, 1, 9],
            [12, 5, 1, 15, 14, 13, 4, 10, 0, 7, 6, 3, 9, 2, 8, 11],
            [13, 11, 7, 14, 12, 1, 3, 9, 5, 0, 15, 4, 8, 6, 2, 10],
            [6, 15, 14, 9, 11, 3, 0, 8, 12, 2, 13, 7, 1, 4, 10, 5],
            [10, 2, 8, 4, 7, 6, 1, 5, 15, 11, 9, 14, 3, 12, 13, 0],
        ];

        $h = $iv;
        $h[0] ^= 0x01010000 ^ $length;

        $blocks = $data === '' ? [''] : str_split($data, 128);
        $lastIndex = count($blocks) - 1;
        $counter = 0;

        foreach ($blocks as $index => $block) {
            $counter += strlen($block);
            $m = array_values(unpack('P16', str_pad($block, 128, "\0")));

            $v = array_merge($h, $iv);
            $v[12] ^= $counter;
            if ($index === $lastIndex) {
                $v[14] = ~$v[14];
            }

            for ($round = 0; $round < 12; $round++) {
                $s = $sigma[$round % 10];
                self::mix($v, 0, 4, 8, 12, $m[$s[0]], $m[$s[1]]);
                self::mix($v, 1, 5, 9, 13, $m[$s[2]], $m[$s[3]]);
                self::mix($v, 2, 6, 10, 14, $m[$s[4]], $m[$s[5]]);
                self::mix($v, 3, 7, 11, 15, $m[$s[6]], $m[$s[7]]);
                self::mix($v, 0, 5, 10, 15, $m[$s[8]], $m[$s[9]]);
                self::mix($v, 1, 6, 11, 12, $m[$s[10]], $m[$s[11]]);
                self::mix($v, 2, 7, 8, 13, $m[$s[12]], $m[$s[13]]);
                self::mix($v, 3, 4, 9, 14, $m[$s[14]], $m[$s[15]]);
            }

            for ($i = 0; $i < 8; $i++) {
                $h[$i] ^= $v[$i] ^ $v[$i + 8];
            }
        }

        return substr(pack('P8', ...$h), 0, $length);
    }

    protected static function mix(array &$v, int $a, int $b, int $c, int $d, int $x, int $y): void
    {
        $v[$a] = self::add(self::add($v[$a], $v[$b]), $x);
        $v[$d] = self::rotr($v[$d] ^ $v[$a], 32);
        $v[$c] = self::add($v[$c], $v[$d]);
        $v[$b] = self::rotr($v[$b] ^ $v[$c], 24);
        $v[$a] = self::add(self::add($v[$a], $v[$b]), $y);
        $v[$d] = self::rotr($v[$d] ^ $v[$a], 16);
        $v[$c] = self::add($v[$c], $v[$d]);
        $v[$b] = self::rotr($v[$b] ^ $v[$c], 63);
    }

    /**
     * Builds a 64-bit word from two 32-bit halves (PHP has no unsigned 64-bit literals).
     */
    protected static function word(int $high, int $low): int
    {
        return ($high << 32) | $low;
    }

    /**
     * Adds two 64-bit words modulo 2^64 without overflowing into floats.
     */
    protected static function add(int $x, int $y): int
    {
        $low = ($x & 0xFFFFFFFF) + ($y & 0xFFFFFFFF);
        $high = (($x >> 32) & 0xFFFFFFFF) + (($y >> 32) & 0xFFFFFFFF) + ($low >> 32);

        return (($high & 0xFFFFFFFF) << 32) | ($low & 0xFFFFFFFF);
    }

    protected static function rotr(int $x, int $n): int
    {
        return (($x >> $n) & ((1 << (64 - $n)) - 1)) | ($x << (64 - $n));
    }
}
