<?php

namespace Paymenter\Extensions\Gateways\BloxentBank;

/**
 * References as ISO 11649 has them: banks know them, and two digits tell when somebody typed one wrong.
 */
class Code
{
    private static function rest(string $all): int
    {
        $rest = 0;
        foreach (str_split(preg_replace_callback('/[A-Z]/', fn (array $one): string => (string) (ord($one[0]) - 55), $all)) as $digit) {
            $rest = ($rest * 10 + (int) $digit) % 97;
        }

        return $rest;
    }

    public static function of(int $invoice): string
    {
        $body = 'BX'.str_pad((string) $invoice, 6, '0', STR_PAD_LEFT);

        return 'RF'.str_pad((string) (98 - self::rest($body.'RF00')), 2, '0', STR_PAD_LEFT).$body;
    }

    /** In fours, as people read it. */
    public static function said(int $invoice): string
    {
        return trim(chunk_split(self::of($invoice), 4, ' '));
    }

    /** The bill a text speaks of. Null when there is none, or more than one. */
    public static function find(string $text): ?int
    {
        $found = [];
        // Banks break lines wherever they like, and people type spaces.
        preg_match_all('/(?=RF\d{2}BX(\d{6,12}))/', preg_replace('/[^A-Z0-9]/', '', strtoupper($text)), $all);
        foreach ($all[1] as $digits) {
            for ($long = strlen($digits); $long >= 6; $long--) {
                $id = (int) substr($digits, 0, $long);
                if ($id > 0 && str_contains(preg_replace('/[^A-Z0-9]/', '', strtoupper($text)), self::of($id)) && strlen(self::of($id)) === $long + 6) {
                    $found[$id] = true;
                }
            }
        }

        return count($found) === 1 ? array_key_first($found) : null;
    }

    public static function iban(string $iban): ?string
    {
        $iban = strtoupper(preg_replace('/\s+/', '', $iban));

        return preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) && self::rest(substr($iban, 4).substr($iban, 0, 4)) === 1 ? $iban : null;
    }

    /** What the camera of a banking app reads (EPC069-12). */
    public static function picture(string $owner, string $iban, string $bic, float $amount, string $code): string
    {
        return implode("\n", ['BCD', '002', '1', 'SCT', $bic, mb_substr($owner, 0, 70), $iban, 'EUR'.number_format($amount, 2, '.', ''), '', $code]);
    }
}
