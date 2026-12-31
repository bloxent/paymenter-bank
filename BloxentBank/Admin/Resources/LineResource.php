<?php

namespace Paymenter\Extensions\Gateways\BloxentBank\Admin\Resources;

use App\Models\Invoice;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Paymenter\Extensions\Gateways\BloxentBank\Book;
use Paymenter\Extensions\Gateways\BloxentBank\Code;
use Paymenter\Extensions\Gateways\BloxentBank\Models\Line;
use Paymenter\Extensions\Gateways\BloxentBank\Refused;

class LineResource extends Resource
{
    public const array STATES = ['open' => 'To look at', 'paid' => 'Done', 'left' => 'Left out'];

    public const array WHY = ['no_code' => 'No reference of ours', 'currency' => 'Other money than the bill', 'was_paid' => 'The bill was paid already', 'was_cancelled' => 'The bill was cancelled', 'less' => 'Less than the bill', 'more' => 'More than the bill', 'part' => 'A part of the bill', 'over_credit' => 'The rest became credit', 'over_back' => 'Send the rest back', 'credit' => 'Became credit'];

    public const array REFUSED = ['unknown' => 'This file could not be read. CAMT, MT940, or a CSV with a line of headings.', 'large' => 'This file is too large.', 'done' => 'This line is done already.', 'not_open' => 'This bill is not open.', 'currency' => 'The bill is in another money.', 'credit_off' => 'Credit is turned off in the settings of Paymenter.'];

    protected static ?string $model = Line::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-bank-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Bank';

    protected static ?string $modelLabel = 'transfer';

    protected static ?string $slug = 'bloxent-bank-lines';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        return (string) (Line::where('state', 'open')->count() ?: '') ?: null;
    }

    private static function tried(callable $do, string $done): void
    {
        try {
            $do();
            Notification::make()->title($done)->success()->send();
        } catch (Refused $why) {
            Notification::make()->title(self::REFUSED[$why->getMessage()] ?? 'This did not work.')->danger()->send();
        }
    }

    private static function name(Invoice $bill): string
    {
        return ($bill->number ?: Code::said($bill->id))." · {$bill->user?->name} · $bill->formattedRemaining";
    }

    public static function table(Table $table): Table
    {
        $open = fn (Line $record): bool => $record->state === 'open';

        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn ($query) => $query->with('invoice.user'))->emptyStateHeading('No transfers yet')->emptyStateDescription('Read a statement of your bank.')
            ->columns([
                TextColumn::make('day')->label('Day')->date()->placeholder('Not said')->sortable(),
                TextColumn::make('amount')->label('Amount')->formatStateUsing(fn (Line $record): string => number_format($record->amount, 2).' '.$record->currency)->description(fn (Line $record): ?string => $record->over > 0 ? number_format($record->over, 2).' too much' : null),
                TextColumn::make('name')->label('From')->searchable()->placeholder('Not kept')->description(fn (Line $record): ?string => $record->iban),
                TextColumn::make('text')->label('Text')->searchable()->wrap()->limit(140),
                TextColumn::make('invoice_id')->label('Bill')->formatStateUsing(fn (Line $record): string => $record->invoice?->number ?: Code::said((int) $record->invoice_id))->description(fn (Line $record): ?string => ($record->why === 'no_code' && $record->state === 'open' ? 'Perhaps: ' : '').$record->invoice?->user?->name)->placeholder('None'),
                TextColumn::make('state')->label('State')->formatStateUsing(fn (string $state): string => self::STATES[$state] ?? $state)->description(fn (Line $record): ?string => self::WHY[$record->why] ?? null),
            ])
            ->filters([SelectFilter::make('state')->label('State')->options(self::STATES)])
            ->recordActions([
                Action::make('pay')->label('Pay a bill')->authorize('update')->visible($open)
                    ->fillForm(fn (Line $record): array => ['invoice' => $record->invoice?->status === 'pending' ? $record->invoice_id : null])
                    ->schema([Select::make('invoice')->label('Which bill')->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => Invoice::where('status', 'pending')->where(fn ($some) => $some->where('number', 'like', "%$search%")->orWhere('id', Code::find($search) ?? (int) $search)->orWhereHas('user', fn ($user) => $user->where('email', 'like', "%$search%")->orWhere('first_name', 'like', "%$search%")->orWhere('last_name', 'like', "%$search%")))->with(['user', 'items', 'transactions'])->limit(30)->get()->mapWithKeys(fn (Invoice $one): array => [$one->id => self::name($one)])->all())
                        ->getOptionLabelUsing(fn ($value): ?string => ($one = Invoice::find($value)) ? self::name($one) : null)
                        ->helperText('Less than the bill pays a part of it, and the customer hears how much is open. What is too much becomes credit, if credit is on.')])
                    ->action(fn (Line $record, array $data) => self::tried(fn () => Book::pay($record, Invoice::findOrFail($data['invoice'])), 'Paid')),
                \Filament\Actions\ActionGroup::make([
                Action::make('credit')->label('Make it credit')->authorize('update')->visible(fn (Line $record): bool => $open($record) && config('settings.credits_enabled'))
                    ->fillForm(fn (Line $record): array => ['user' => $record->invoice?->user_id])
                    ->schema([Select::make('user')->label('Whose')->required()->searchable()->getSearchResultsUsing(fn (string $search): array => User::where('email', 'like', "%$search%")->limit(30)->pluck('email', 'id')->all())->getOptionLabelUsing(fn ($value): ?string => User::find($value)?->email)])
                    ->action(fn (Line $record, array $data) => self::tried(fn () => Book::credit($record, User::findOrFail($data['user'])), 'It is credit now')),
                Action::make('leave')->label('Leave out')->color('gray')->authorize('update')->visible($open)->action(fn (Line $record) => $record->update(['state' => 'left'])),
                Action::make('back')->label('Look at it again')->color('gray')->authorize('update')->visible(fn (Line $record): bool => $record->state === 'left')->action(fn (Line $record) => $record->update(['state' => 'open'])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => LineResource\Pages\ManageLines::route('/')];
    }
}
