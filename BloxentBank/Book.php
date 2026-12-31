<?php

namespace Paymenter\Extensions\Gateways\BloxentBank;

use App\Classes\Price;
use App\Helpers\ExtensionHelper;
use App\Helpers\NotificationHelper;
use App\Models\Credit;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Gateways\BloxentBank\Models\Line;
use Paymenter\Extensions\Gateways\BloxentBank\Models\Sent;

/** From lines of the bank to paid bills. Every line counts once. */
class Book
{
    /** @return array{new: int, had: int, paid: int, open: int} */
    public static function statement(string $file, string $currency, bool $books): array
    {
        $said = ['new' => 0, 'had' => 0, 'paid' => 0, 'open' => 0];
        $seen = [];
        foreach (Statement::read($file, $currency) as $row) {
            // Two that look the same on one day are two. The same file again is not.
            $key = json_encode($row);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $line = Line::firstOrCreate(['hash' => hash('sha256', $key.$seen[$key])], array_diff_key($row, ['id' => 1]));
            if (! $line->wasRecentlyCreated) {
                $said['had']++;

                continue;
            }
            $said['new']++;
            $said[self::look($line, $books)]++;
        }

        return $said;
    }

    /** Pays the bill when everything fits, and says what does not. */
    private static function look(Line $line, bool $books): string
    {
        $id = Code::find((string) $line->text);
        $bill = $id ? Invoice::find($id) : null;
        $open = $bill ? round((float) $bill->remaining, 2) : 0.0;
        $why = match (true) {
            ! $bill => 'no_code',
            $bill->currency_code !== $line->currency => 'currency',
            $bill->status !== 'pending' => $bill->status === 'paid' ? 'was_paid' : 'was_cancelled',
            $line->amount < $open => 'less',
            $line->amount > $open => 'more',
            default => null,
        };
        $line->update(['why' => $why, 'invoice_id' => $bill?->id ?? self::guess($line)?->id]);
        if ($why || ! $books) {
            return 'open';
        }
        self::pay($line, $bill);

        return 'paid';
    }

    /** Without a reference: only a hint for you, never paid by itself. */
    private static function guess(Line $line): ?Invoice
    {
        $text = mb_strtolower("$line->text $line->name");
        $some = Invoice::where(['status' => 'pending', 'currency_code' => $line->currency])->with(['user', 'items', 'transactions'])->latest('id')->limit(2000)->get();
        $fits = $some->filter(fn (Invoice $one): bool => $one->number && preg_match('/(?<![\p{L}\p{N}])'.preg_quote(mb_strtolower((string) $one->number), '/').'(?![\p{L}\p{N}])/u', $text) === 1);
        if ($fits->isEmpty()) {
            $fits = $some->filter(fn (Invoice $one): bool => abs((float) $one->remaining - $line->amount) < 0.005 && $one->user && trim((string) $one->user->last_name) !== '' && str_contains($text, mb_strtolower($one->user->last_name)) && str_contains($text, mb_strtolower((string) $one->user->first_name)));
        }

        return $fits->count() === 1 ? $fits->first() : null;
    }

    public static function pay(Line $line, Invoice $bill): Line
    {
        return DB::transaction(function () use ($line, $bill): Line {
            $line = Line::whereKey($line->id)->lockForUpdate()->firstOrFail();
            $bill = Invoice::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            $open = round((float) $bill->remaining, 2);
            if ($line->state !== 'open') {
                throw new Refused('done');
            }
            if ($bill->status !== 'pending' || $open <= 0) {
                throw new Refused('not_open');
            }
            if ($bill->currency_code !== $line->currency) {
                throw new Refused('currency');
            }
            $sum = min($open, $line->amount);
            $over = round($line->amount - $sum, 2);
            ExtensionHelper::addPayment($bill->id, 'BloxentBank', $sum, null, "bank-$line->id");
            $kept = $over > 0 && $bill->user && config('settings.credits_enabled') ? self::add($bill->user, $over, $line->currency) : false;
            $line->update(['state' => 'paid', 'invoice_id' => $bill->id, 'why' => match (true) { $kept => 'over_credit', $over > 0 => 'over_back', $sum < $open => 'part', default => null }, 'over' => $over]);
            if ($sum < $open && $bill->user) {
                $money = fn (float $much): string => (string) (new Price(['price' => $much, 'currency' => $bill->currency]))->formatted->price;
                $with = ['came' => $money($sum), 'open' => $money(round($open - $sum, 2)), 'code' => Code::said($bill->id), 'url' => route('invoices.show', $bill)];
                DB::afterCommit(fn () => NotificationHelper::sendNotification('bxbank_less', $with, $bill->user));
            }

            return $line;
        });
    }

    /** For a bill that is paid or cancelled already: the money becomes credit of its owner. */
    public static function credit(Line $line, User $user): Line
    {
        if (! config('settings.credits_enabled')) {
            throw new Refused('credit_off');
        }

        return DB::transaction(function () use ($line, $user): Line {
            $line = Line::whereKey($line->id)->lockForUpdate()->firstOrFail();
            if ($line->state !== 'open') {
                throw new Refused('done');
            }
            self::add($user, $line->amount, $line->currency);
            $line->update(['state' => 'paid', 'why' => 'credit']);

            return $line;
        });
    }

    private static function add(User $user, float $much, string $currency): bool
    {
        User::whereKey($user->id)->lockForUpdate()->first();
        $one = Credit::firstOrCreate(['user_id' => $user->id, 'currency_code' => $currency], ['amount' => 0]);
        $one->update(['amount' => round((float) $one->amount + $much, 2)]);

        return true;
    }

    /** The money is on its way: nothing is turned off for some days, once for each bill. */
    public static function sent(Invoice $bill): Sent
    {
        $one = Sent::firstOrCreate(['invoice_id' => $bill->id], ['user_id' => $bill->user_id, 'at' => now()]);
        $days = max(0, min(14, (int) (self::settings()['hold'] ?? 4)));
        if ($one->wasRecentlyCreated && $days) {
            $until = now()->addDays($days);
            Service::whereIn('id', $bill->items()->where('reference_type', Service::class)->select('reference_id'))->where('user_id', $bill->user_id)->where('status', Service::STATUS_ACTIVE)->where(fn ($query) => $query->whereNull('suspend_hold_until')->orWhere('suspend_hold_until', '<', $until))->get()->each(fn (Service $service) => $service->forceFill(['suspend_hold_until' => $until])->save());
        }

        return $one;
    }

    /** @return array<string, mixed> of the first account. Things that are not about one account stand there. */
    public static function settings(): array
    {
        return Gateway::where('extension', 'BloxentBank')->orderBy('id')->first()?->settings->pluck('value', 'key')->all() ?? [];
    }

    /** Names and accounts of people are only needed until a line is done. */
    public static function tidy(): int
    {
        return Line::where('state', '!=', 'open')->where('updated_at', '<', now()->subDays(90))->where(fn ($query) => $query->whereNotNull('name')->orWhereNotNull('iban')->orWhereNotNull('text'))->update(['name' => null, 'iban' => null, 'text' => null]);
    }
}
