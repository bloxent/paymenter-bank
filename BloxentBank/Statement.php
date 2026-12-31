<?php

namespace Paymenter\Extensions\Gateways\BloxentBank;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/** Reads what a bank gives out: CAMT, MT940, or a table. Only money that came in. */
class Statement
{
    /** Words banks put over their columns, the surest first. */
    private const array HEADS = [
        'day' => ['buchungstag', 'buchungsdatum', 'booking date', 'date completed', 'completed date', 'transaction date', 'fecha operacion', 'fecha', 'date operation', 'date', 'datum', 'data', 'valuta', 'дата'],
        'amount' => ['betrag', 'amount', 'umsatz', 'importe', 'montant', 'bedrag', 'importo', 'сумма', 'value'],
        'credit' => ['haben', 'gutschrift', 'paid in', 'money in', 'credit', 'abono'],
        'currency' => ['waehrung', 'wahrung', 'currency', 'devise', 'moneda', 'divisa', 'валюта', 'ccy'],
        'name' => ['beguenstigter zahlungspflichtiger', 'zahlungspflichtiger', 'auftraggeber', 'partnername', 'partner name', 'name zahlungsbeteiligter', 'payer', 'debtor', 'counterparty', 'sender', 'ordenante', 'name'],
        'iban' => ['iban zahlungsbeteiligter', 'kontonummer iban', 'partner iban', 'iban', 'account number', 'kontonummer'],
        'text' => ['verwendungszweck', 'zahlungsreferenz', 'payment reference', 'reference', 'referenz', 'remittance', 'concepto', 'libelle', 'description', 'omschrijving', 'buchungstext', 'buchungsdetails', 'назначение', 'text', 'details'],
    ];

    /** @return list<array{day: ?string, amount: float, currency: string, name: ?string, iban: ?string, text: string, id: ?string}> */
    public static function read(string $file, string $currency): array
    {
        if (strlen($file) > 20 * 1048576) {
            throw new Refused('large');
        }
        if (str_starts_with($file, "\xFF\xFE")) {
            $file = mb_convert_encoding(substr($file, 2), 'UTF-8', 'UTF-16LE');
        }
        $file = preg_replace('/^\xEF\xBB\xBF/', '', $file);
        if (preg_match('/^\s*<(\?xml|Document|\w+:Document)/', $file)) {
            return self::camt($file);
        }
        if (! mb_check_encoding($file, 'UTF-8')) {
            $file = mb_convert_encoding($file, 'UTF-8', 'Windows-1252');
        }

        return preg_match('/^:6[01][FM]?:/m', $file) && str_contains($file, ':61:') ? self::mt940($file) : self::table($file, $currency);
    }

    private static function line(?string $day, float $amount, string $currency, ?string $name, ?string $iban, string $text, ?string $id = null): array
    {
        $tidy = fn (?string $one, int $long): ?string => ($one = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $one)), 0, $long)) === '' ? null : $one;

        return ['day' => $day, 'amount' => round($amount, 2), 'currency' => strtoupper($currency), 'name' => $tidy($name, 200), 'iban' => $tidy($iban, 40), 'text' => (string) $tidy($text, 2000), 'id' => $tidy($id, 100)];
    }

    private static function camt(string $file): array
    {
        // A statement needs no definitions of its own, and we read none.
        if (stripos($file, '<!DOCTYPE') !== false || stripos($file, '<!ENTITY') !== false) {
            throw new Refused('unknown');
        }
        $page = new DOMDocument;
        if (! @$page->loadXML($file, LIBXML_NONET)) {
            throw new Refused('unknown');
        }
        $path = new DOMXPath($page);
        // Every bank and version has another namespace.
        $way = fn (string $steps): string => './/'.implode('/', array_map(fn (string $one): string => "*[local-name()='$one']", explode('/', $steps)));
        $say = fn (DOMNode $at, string ...$ways): ?string => collect($ways)->map(fn (string $one): string => implode(' ', array_map(fn (DOMNode $node): string => trim($node->textContent), iterator_to_array($path->query($way($one), $at)))))->first(fn (string $one): bool => $one !== '');
        $entries = $path->query("//*[local-name()='Ntry']");
        if (! $entries->length && ! $path->query("//*[local-name()='BkToCstmrStmt' or local-name()='BkToCstmrDbtCdtNtfctn' or local-name()='BkToCstmrAcctRpt']")->length) {
            throw new Refused('unknown');
        }
        $rows = [];
        foreach ($entries as $entry) {
            $own = fn (string $name): ?DOMElement => collect(iterator_to_array($entry->childNodes))->first(fn (DOMNode $one): bool => $one instanceof DOMElement && $one->localName === $name);
            $state = trim((string) $own('Sts')?->textContent);
            if (trim((string) $own('CdtDbtInd')?->textContent) !== 'CRDT' || trim((string) $own('RvslInd')?->textContent) === 'true' || ($state !== '' && $state !== 'BOOK') || ! ($sum = $own('Amt'))) {
                continue;
            }
            $day = mb_substr((string) ($own('BookgDt') ? trim($own('BookgDt')->textContent) : ''), 0, 10) ?: null;
            $parts = iterator_to_array($path->query($way('TxDtls'), $entry));
            // Several transfers in one entry: each its own line, if the bank says how much each was.
            $many = count($parts) > 1 ? array_map(fn (DOMNode $one): ?string => $say($one, 'AmtDtls/TxAmt/Amt', 'Amt'), $parts) : [];
            $split = $many && ! in_array(null, $many, true) && abs(array_sum(array_map(floatval(...), $many)) - (float) $sum->textContent) < 0.005;
            foreach ($split ? $parts : [$entry] as $n => $at) {
                $rows[] = self::line($day, (float) ($split ? strtok($many[$n], ' ') : $sum->textContent), $sum->getAttribute('Ccy'), $say($at, 'RltdPties/Dbtr/Pty/Nm', 'RltdPties/Dbtr/Nm'), $say($at, 'RltdPties/DbtrAcct/Id/IBAN'), implode(' ', array_filter([$say($at, 'RmtInf/Strd/CdtrRefInf/Ref'), $say($at, 'RmtInf/Ustrd'), $say($at, 'AddtlNtryInf')])), implode(' ', array_filter([$say($entry, 'AcctSvcrRef'), $split ? "$n" : null])) ?: null);
            }
        }

        return $rows;
    }

    private static function mt940(string $file): array
    {
        $rows = [];
        $currency = 'EUR';
        $now = null;
        foreach (preg_split('/\R(?=:\d{2}[A-Z]?:|-\s*$)/m', $file) as $field) {
            if (preg_match('/^:60[FM]:[CD]\d{6}([A-Z]{3})/', ltrim($field), $is)) {
                $currency = $is[1];
            } elseif (preg_match('/^:61:(\d{2})(\d{2})(\d{2})(?:\d{4})?(R?[CD])[A-Z]?(\d+,\d*)/', ltrim($field), $is)) {
                $now = $is[4] === 'C' ? count($rows) : null;
                if ($now !== null) {
                    $rows[] = self::line("20$is[1]-$is[2]-$is[3]", (float) str_replace(',', '.', $is[5]), $currency, null, null, '');
                }
            } elseif ($now !== null && preg_match('/^:86:(.*)/s', ltrim($field), $is)) {
                $text = preg_replace('/\R/', '', $is[1]);
                $parts = [];
                if (preg_match_all('/\?(\d{2})([^?]*)/', $text, $all, PREG_SET_ORDER)) {
                    foreach ($all as [, $key, $said]) {
                        $parts[$key] = ($parts[$key] ?? '').$said;
                    }
                }
                $of = fn (array $keys): string => implode('', array_intersect_key($parts, array_flip($keys)));
                $rows[$now] = self::line($rows[$now]['day'], $rows[$now]['amount'], $currency, $of(['32', '33']), $of(['31']), $parts ? $of(array_map(strval(...), [...range(20, 29), ...range(60, 63)])) : $text);
                $now = null;
            }
        }

        return $rows;
    }

    private static function table(string $file, string $currency): array
    {
        $lines = preg_split('/\R/', $file);
        $plain = fn (string $one): string => trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', strtr(mb_strtolower($one), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'ó' => 'o', 'í' => 'i'])));
        // Some banks write a few lines of their own first.
        foreach (array_slice($lines, 0, 30, true) as $n => $line) {
            foreach ([';', ',', "\t", '|'] as $by) {
                $heads = array_map(fn (?string $one): string => $plain((string) $one), str_getcsv($line, $by, '"', ''));
                $at = [];
                foreach (self::HEADS as $what => $words) {
                    foreach ($words as $word) {
                        foreach ($heads as $column => $head) {
                            if (! isset($at[$what]) && ! in_array($column, $at, true) && ($head === $word || str_starts_with($head, "$word ") || (strlen($word) > 6 && str_contains($head, $word)))) {
                                $at[$what] = $column;
                            }
                        }
                    }
                }
                if (count($heads) > 2 && (isset($at['amount']) || isset($at['credit'])) && isset($at['day']) && (isset($at['text']) || isset($at['name']))) {
                    return self::cells(implode("\n", array_slice($lines, $n + 1)), $by, $at, $heads, $currency);
                }
            }
        }
        throw new Refused('unknown');
    }

    private static function cells(string $rest, string $by, array $at, array $heads, string $currency): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $rest);
        rewind($stream);
        $rows = [];
        while (($cells = fgetcsv($stream, null, $by, '"', '')) !== false) {
            $cell = fn (string $what): string => isset($at[$what]) ? trim((string) ($cells[$at[$what]] ?? '')) : '';
            $amount = self::amount($cell('amount') !== '' ? $cell('amount') : $cell('credit'));
            if ($amount === null || $amount <= 0) {
                continue;
            }
            // Money may stand in the head of the column, like Betrag (EUR), or beside the number.
            $money = preg_match('/\b([A-Z]{3})\b/', strtoupper($cell('currency').' '.$cell('amount').' '.($heads[$at['amount'] ?? $at['credit']] ?? '')), $is) && in_array($is[1], self::moneys(), true) ? $is[1] : $currency;
            // A reference may stand in any column.
            $rows[] = self::line(self::day($cell('day')), $amount, $money, $cell('name'), $cell('iban'), $cell('text').(($code = Code::find(implode(' ', $cells))) && Code::find($cell('text')) !== $code ? ' '.Code::of($code) : ''));
        }
        fclose($stream);

        return $rows;
    }

    /** @return list<string> */
    private static function moneys(): array
    {
        return once(fn (): array => \App\Models\Currency::pluck('code')->all());
    }

    /** 1.234,56 and 1,234.56 and 1234.5 */
    public static function amount(string $said): ?float
    {
        $minus = preg_match('/^\s*[-−(]|-\s*$/u', $said) || preg_match('/\b(S|D|DR)\s*$/', $said);
        $said = preg_replace('/[^\d.,]/', '', $said);
        if (! preg_match('/\d/', $said)) {
            return null;
        }
        $last = max((int) strrpos('x'.$said, ','), (int) strrpos('x'.$said, '.'));
        // The last sign is a point for cents only when one or two digits come after it.
        if ($last && strlen($said) - $last <= 2 && strlen($said) - $last > 0) {
            $said = preg_replace('/[.,]/', '', substr($said, 0, $last - 1)).'.'.substr($said, $last);
        } else {
            $said = preg_replace('/[.,]/', '', $said);
        }

        return ($minus ? -1 : 1) * (float) $said;
    }

    private static function day(string $said): ?string
    {
        foreach (['!Y-m-d', '!d.m.Y', '!d.m.y', '!d/m/Y', '!d-m-Y', '!Ymd'] as $like) {
            $day = DateTimeImmutable::createFromFormat($like, substr($said, 0, $like === '!d.m.y' || $like === '!Ymd' ? 8 : 10));
            if ($day && ! array_sum(array_intersect_key(DateTimeImmutable::getLastErrors() ?: [], ['warning_count' => 1, 'error_count' => 1]))) {
                return $day->format('Y-m-d');
            }
        }

        return null;
    }
}
