<?php

declare(strict_types=1);

namespace App\Services;

final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function uri(string $email, string $secret): string
    {
        $label = rawurlencode('Antiza:' . $email);
        return 'otpauth://totp/' . $label . '?secret=' . rawurlencode($secret) . '&issuer=' . rawurlencode('Antiza') . '&algorithm=SHA1&digits=6&period=30';
    }

    public static function verify(string $secret, string $code, ?int $at = null): bool
    {
        if (!preg_match('/^[0-9]{6}$/', $code)) return false;
        $key = self::base32Decode($secret);
        if ($key === false) return false;
        $counter = intdiv($at ?? time(), 30);
        for ($window = -1; $window <= 1; $window++) {
            $value = $counter + $window;
            if ($value < 0) continue;
            $message = pack('N2', intdiv($value, 0x100000000), $value & 0xffffffff);
            $hash = hash_hmac('sha1', $message, $key, true);
            $offset = ord($hash[19]) & 0x0f;
            $binary = ((ord($hash[$offset]) & 0x7f) << 24)
                | ((ord($hash[$offset + 1]) & 0xff) << 16)
                | ((ord($hash[$offset + 2]) & 0xff) << 8)
                | (ord($hash[$offset + 3]) & 0xff);
            if (hash_equals(str_pad((string)($binary % 1000000), 6, '0', STR_PAD_LEFT), $code)) return true;
        }
        return false;
    }

    private static function base32Encode(string $bytes): string
    {
        $buffer=0;$bits=0;$encoded='';
        for($i=0,$n=strlen($bytes);$i<$n;$i++){$buffer=($buffer<<8)|ord($bytes[$i]);$bits+=8;while($bits>=5){$bits-=5;$encoded.=self::ALPHABET[($buffer>>$bits)&31];}$buffer&=(1<<$bits)-1;}
        if($bits>0)$encoded.=self::ALPHABET[($buffer<<(5-$bits))&31];
        return $encoded;
    }

    private static function base32Decode(string $secret): string|false
    {
        $secret=strtoupper(str_replace('=','',trim($secret)));$buffer=0;$bits=0;$decoded='';
        for($i=0,$n=strlen($secret);$i<$n;$i++){$value=strpos(self::ALPHABET,$secret[$i]);if($value===false)return false;$buffer=($buffer<<5)|$value;$bits+=5;if($bits>=8){$bits-=8;$decoded.=chr(($buffer>>$bits)&255);}$buffer&=(1<<$bits)-1;}
        return $decoded!==''?$decoded:false;
    }
}
