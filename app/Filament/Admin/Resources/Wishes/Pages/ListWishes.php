<?php

namespace App\Filament\Admin\Resources\Wishes\Pages;

use App\Filament\Admin\Resources\Wishes\WishResource;
use Filament\Resources\Pages\ListRecords;

class ListWishes extends ListRecords
{
    protected static string $resource = WishResource::class;
}
