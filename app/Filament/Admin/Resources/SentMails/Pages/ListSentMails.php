<?php

namespace App\Filament\Admin\Resources\SentMails\Pages;

use App\Filament\Admin\Resources\SentMails\SentMailResource;
use Filament\Resources\Pages\ListRecords;

class ListSentMails extends ListRecords
{
    protected static string $resource = SentMailResource::class;
}
