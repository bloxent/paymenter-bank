<?php

namespace Paymenter\Extensions\Gateways\BloxentBank;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Gateway;
use App\Helpers\ExtensionHelper;
use App\Livewire\Invoices\Show;
use App\Models\Invoice;
use App\Models\User;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Paymenter\Extensions\Gateways\BloxentBank\Models\Line;
use Paymenter\Extensions\Gateways\BloxentBank\Models\Sent;

use function Livewire\on;

#[ExtensionMeta(
    name: 'Bank transfer',
    description: 'Bills paid by transfer: a reference banks can check, a code for the banking app, and statements that pay the bills by themselves.',
    version: '1.0.0',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-bank',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48cGF0aCBkPSJNNjQgMTNMMTEyIDM4VjQ2SDE2VjM4WiIgZmlsbD0iI0YyQUI2MiIgc3Ryb2tlPSIjRjJBQjYyIiBzdHJva2Utd2lkdGg9IjciIHN0cm9rZS1saW5lam9pbj0icm91bmQiLz48Y2lyY2xlIGN4PSI2NCIgY3k9IjMzIiByPSI2LjUiIGZpbGw9IiNGRkQ4QUUiLz48cmVjdCB4PSIyMiIgeT0iNTYiIHdpZHRoPSIxNiIgaGVpZ2h0PSIzNiIgcng9IjUiIGZpbGw9IiM4RTg3RTAiLz48cmVjdCB4PSI0NSIgeT0iNTYiIHdpZHRoPSIxNiIgaGVpZ2h0PSIzNiIgcng9IjUiIGZpbGw9IiM4RTg3RTAiLz48cmVjdCB4PSI2OCIgeT0iNTYiIHdpZHRoPSIxNiIgaGVpZ2h0PSIzNiIgcng9IjUiIGZpbGw9IiM4RTg3RTAiLz48cmVjdCB4PSI5MSIgeT0iNTYiIHdpZHRoPSIxNiIgaGVpZ2h0PSIzNiIgcng9IjUiIGZpbGw9IiM4RTg3RTAiLz48cmVjdCB4PSIxMiIgeT0iOTkiIHdpZHRoPSIxMDQiIGhlaWdodD0iMTYiIHJ4PSI4IiBmaWxsPSIjNTc1MTk5Ii8+PC9zdmc+',
)]
class BloxentBank extends Gateway
{
    private const string PATH = 'extensions/Gateways/BloxentBank/database/migrations';

    public function getConfig($values = []): array
    {
        return [
            ['name' => 'owner', 'type' => 'text', 'label' => 'Whose account it is', 'required' => true],
            ['name' => 'iban', 'type' => 'text', 'label' => 'IBAN', 'required' => false],
            ['name' => 'bic', 'type' => 'text', 'label' => 'BIC', 'required' => false],
            ['name' => 'bank', 'type' => 'text', 'label' => 'Name of the bank', 'required' => false],
            ['name' => 'more', 'type' => 'textarea', 'label' => 'For an account without IBAN: what people need to know', 'required' => false, 'description' => 'For example the number of the account and of the bank, one on each line.'],
            ['name' => 'moneys', 'type' => 'text', 'label' => 'Only for bills in', 'placeholder' => 'EUR, CHF', 'required' => false, 'description' => 'Empty: in every money. For another account add this way to pay once more.'],
            ['name' => 'hold', 'type' => 'number', 'label' => 'Days nothing is turned off after somebody says that the money is on its way', 'default' => 4, 'min_value' => 0, 'max_value' => 14, 'required' => false],
            ['name' => 'books', 'type' => 'checkbox', 'label' => 'Pay a bill by itself when reference, amount and money fit', 'default' => true, 'required' => false],
        ];
    }

    public function boot(): void
    {
        View::addNamespace('bxbank', __DIR__.'/resources/views');
        Lang::addNamespace('bxbank', __DIR__.'/lang');
        foreach ([Line::class, Sent::class] as $one) {
            Gate::policy($one, BankPolicy::class);
        }
        Event::listen('permissions', fn (): array => ['admin.bxbank.view' => 'View transfers and who announced one', 'admin.bxbank.update' => 'Read statements and pay bills with transfers']);
        Route::middleware(['web', 'auth'])->post('/invoices/{invoice}/transfer-sent', function (Request $request, Invoice $invoice) {
            abort_unless($invoice->user_id === $request->user()->id, 404);
            $invoice->status === 'pending' && Book::sent($invoice);

            return redirect()->route('invoices.show', $invoice);
        })->name('bxbank.sent');
        // On top of the bill, in every theme.
        on('render', fn ($component) => $component instanceof Show && $component->invoice->status === 'pending' && $component->invoice->user_id === Auth::id() ? function (string $html, callable $replace) use ($component): void {
            if (($sent = Sent::where('invoice_id', $component->invoice->id)->first()) && preg_match('/^\s*<[a-z][^>]*>/i', $html, $start)) {
                $replace($start[0].view('bxbank::on-bill', ['sent' => $sent])->render().substr($html, strlen($start[0])));
            }
        } : null);
        if (app()->runningInConsole()) {
            Schedule::call(fn () => Book::tidy())->name('bxbank-tidy')->dailyAt('03:50')->onOneServer();
        }

        Event::listen('bxguard.data', fn (User $user): array => ['transfers' => Line::whereHas('invoice', fn ($bill) => $bill->where('user_id', $user->id))->where('state', 'paid')->get()->map(fn (Line $one): array => ['day' => $one->day?->toDateString(), 'amount' => $one->amount, 'currency' => $one->currency, 'name' => $one->name, 'iban' => $one->iban])->all()]);
        Event::listen('bxguard.forget', fn (User $user) => Line::whereHas('invoice', fn ($bill) => $bill->where('user_id', $user->id))->update(['name' => null, 'iban' => null, 'text' => null]));
    }

    public function canUseGateway($total, $currency, $type, $items = []): bool
    {
        $moneys = array_filter(preg_split('/[^A-Z]+/', strtoupper((string) $this->config('moneys'))));

        return trim((string) $this->config('owner')) !== '' && (! $moneys || in_array($currency, $moneys, true)) && (Code::iban((string) $this->config('iban')) || trim((string) $this->config('more')) !== '');
    }

    public function pay(Invoice $invoice, $total)
    {
        $iban = Code::iban((string) $this->config('iban'));
        $code = Code::of($invoice->id);
        $picture = $iban && $invoice->currency_code === 'EUR' ? (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString(Code::picture((string) $this->config('owner'), $iban, strtoupper(preg_replace('/\s+/', '', (string) $this->config('bic'))), (float) $total, $code), 'UTF-8', ErrorCorrectionLevel::M()) : null;

        return view('bxbank::pay', [
            'invoice' => $invoice,
            'sum' => $invoice->formattedRemaining,
            'rows' => array_filter([
                'owner' => [$this->config('owner'), $this->config('owner')],
                'iban' => $iban ? [trim(chunk_split($iban, 4, ' ')), $iban] : null,
                'bic' => $iban && $this->config('bic') ? [$this->config('bic'), $this->config('bic')] : null,
                'bank' => $this->config('bank') ? [$this->config('bank'), null] : null,
                'amount' => [(string) $invoice->formattedRemaining, number_format((float) $total, 2, '.', '')],
                'code' => [Code::said($invoice->id), $code],
            ]),
            'more' => $iban ? null : $this->config('more'),
            'picture' => $picture ? substr($picture, strpos($picture, '<svg')) : null,
            'sent' => Sent::where('invoice_id', $invoice->id)->first(),
        ]);
    }

    /** Paymenter calls this for ways to pay, and for every further account. */
    public function enabled($record = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }
}
