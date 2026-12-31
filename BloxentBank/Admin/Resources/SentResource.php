<?php

namespace Paymenter\Extensions\Gateways\BloxentBank\Admin\Resources;

use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Gateways\BloxentBank\Code;
use Paymenter\Extensions\Gateways\BloxentBank\Models\Sent;

class SentResource extends Resource
{
    protected static ?string $model = Sent::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-time-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Bank';

    protected static ?string $modelLabel = 'announced transfer';

    protected static ?string $slug = 'bloxent-bank-sent';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        $days = (int) config('settings.cronjob_order_cancel', 7);

        return $table->defaultSort('at')->modifyQueryUsing(fn ($query) => $query->whereHas('invoice', fn ($bill) => $bill->where('status', 'pending'))->with(['invoice.user', 'invoice.items', 'invoice.transactions']))->emptyStateHeading('Nobody is waiting')
            ->description($days < 10 ? "Paymenter cancels new orders that are not paid after $days days. A transfer can take that long: 14 is better, in the settings under cron job." : null)
            ->columns([
                TextColumn::make('invoice.user.email')->label('Customer')->searchable()->placeholder('Deleted'),
                TextColumn::make('invoice_id')->label('Reference')->formatStateUsing(fn (int $state): string => Code::said($state))->description(fn (Sent $record): ?string => $record->invoice->number),
                TextColumn::make('open')->label('Open')->state(fn (Sent $record): string => (string) $record->invoice->formattedRemaining),
                TextColumn::make('at')->label('Announced')->since()->sortable(),
            ])
            ->recordActions([DeleteAction::make()->modalDescription('The customer can announce it again.')]);
    }

    public static function getPages(): array
    {
        return ['index' => SentResource\Pages\ManageSent::route('/')];
    }
}
