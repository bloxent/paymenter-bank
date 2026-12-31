<?php

namespace Paymenter\Extensions\Gateways\BloxentBank\Admin\Resources\SentResource\Pages;

use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Gateways\BloxentBank\Admin\Resources\SentResource;

class ManageSent extends ManageRecords
{
    protected static string $resource = SentResource::class;
}
