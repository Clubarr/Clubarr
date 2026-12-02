<?php

namespace App\Filament\Admin\Resources\ClubPosts\Pages;

use App\Filament\Admin\Resources\ClubPosts\ClubPostResource;
use Filament\Resources\Pages\ListRecords;

class ListClubPosts extends ListRecords
{
    protected static string $resource = ClubPostResource::class;
}
