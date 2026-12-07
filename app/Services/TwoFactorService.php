<?php

namespace App\Services;

use Illuminate\Support\Str;

class TwoFactorService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * Generate a base32 secret suitable for authenticator apps.
     */
    public function generateSecret(int $length = 32): string
    {
        $secret = '';

        for ($i = 0; $i < $length; $i++) {
            $secret .= self::BASE32_ALPHABET[random_int(0, strlen(self::BASE32_ALPHABET) - 1)];
        }

        return $secret;
    }

    /**
     * Build the otpauth URI that authenticator apps understand.
     */
    public function provisioningUri(string $secret, string $account, ?string $issuer = null): string
    {
        $issuer = $issuer ?: config('app.name', 'Kos');
        $label = rawurlencode($issuer.':'.$account);

        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=6&period=30',
            $label,
            rawurlencode($secret),
            rawurlencode($issuer),
        );
    }

    /**
     * Verify a six digit code with a +/- one time-step window to tolerate
     * small clock differences between the server and the phone.
     */
    public function verify(string $secret, string $code, int $window = 1): bool
    {
        $code = preg_replace('/\D+/', '', $code) ?? '';

        if (strlen($code) !== 6) {
            return false;
        }

        $timeSlice = (int) floor(time() / 30);

        for ($offset = -$window; $offset <= $window; $offset++) {
            if (hash_equals($this->codeAt($secret, $timeSlice + $offset), $code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate the current code for a secret. Mostly useful for tests and
     * tooling; production verification always goes through verify().
     */
    public function currentCode(string $secret, ?int $timestamp = null): string
    {
        return $this->codeAt($secret, (int) floor(($timestamp ?? time()) / 30));
    }

    /**
     * @return list<string>
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        return collect(range(1, $count))
            ->map(fn () => Str::upper(Str::random(4).'-'.Str::random(4)))
            ->all();
    }

    /**
     * Return the remaining recovery codes when one matches, or null when the
     * code is invalid. Codes are single use.
     *
     * @param  list<string>  $codes
     * @return list<string>|null
     */
    public function consumeRecoveryCode(array $codes, string $candidate): ?array
    {
        $candidate = Str::upper(trim($candidate));

        foreach ($codes as $index => $code) {
            if (hash_equals(Str::upper($code), $candidate)) {
                unset($codes[$index]);

                return array_values($codes);
            }
        }

        return null;
    }

    private function codeAt(string $secret, int $timeSlice): string
    {
        $key = $this->base32Decode($secret);
        $binary = pack('N*', 0).pack('N*', $timeSlice);
        $hash = hash_hmac('sha1', $binary, $key, true);
        $offset = ord($hash[19]) & 0x0F;

        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $bits = '';

        foreach (str_split($secret) as $character) {
            $position = strpos(self::BASE32_ALPHABET, $character);

            if ($position === false) {
                continue;
            }

            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $binary = '';

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $binary .= chr(bindec($byte));
            }
        }

        return $binary;
    }
}
