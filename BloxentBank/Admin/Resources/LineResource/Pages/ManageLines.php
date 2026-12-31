<?php

namespace Paymenter\Extensions\Gateways\BloxentBank\Admin\Resources\LineResource\Pages;

use App\Models\Currency;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Gateways\BloxentBank\Admin\Resources\LineResource;
use Paymenter\Extensions\Gateways\BloxentBank\Book;
use Paymenter\Extensions\Gateways\BloxentBank\Refused;

class ManageLines extends ManageRecords
{
    protected static string $resource = LineResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('read')->label('Read a statement')->visible(fn (): bool => (bool) auth()->user()?->hasPermission('admin.bxbank.update'))
                ->modalDescription('Get it from your bank as CAMT (XML), MT940 or CSV. The same file twice does no harm: every line counts once. Money that went out is not looked at, and the file is not kept.')
                ->schema([
                    FileUpload::make('file')->label('File')->required()->storeFiles(false)->maxSize(20480),
                    Select::make('currency')->label('Money, if the file does not say')->options(fn (): array => Currency::pluck('name', 'code')->all())->default(fn (): ?string => config('settings.default_currency'))->required(),
                ])
                ->action(function (array $data): void {
                    try {
                        $said = Book::statement((string) $data['file']->get(), $data['currency'], (bool) (Book::settings()['books'] ?? true));
                        Notification::make()->title("Bills paid: $said[paid]. To look at: $said[open].")->body($said['had'] ? "$said[had] lines were here already." : null)->success()->send();
                    } catch (Refused $why) {
                        Notification::make()->title(LineResource::REFUSED[$why->getMessage()] ?? 'This did not work.')->danger()->send();
                    } finally {
                        $data['file']->delete();
                    }
                }),
        ];
    }
}
