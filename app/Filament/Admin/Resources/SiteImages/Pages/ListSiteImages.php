<?php

namespace App\Filament\Admin\Resources\SiteImages\Pages;

use App\Filament\Admin\Resources\SiteImages\SiteImageResource;
use App\Services\Audit;
use App\Services\SiteImages;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListSiteImages extends ListRecords
{
    protected static string $resource = SiteImageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label(__('Upload a picture'))->icon('heroicon-m-arrow-up-tray')
                ->schema([
                    FileUpload::make('file')->label(__('Picture'))->image()->required()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                        ->maxSize(SiteImages::MAX_BYTES / 1024)->storeFiles(false)
                        ->helperText(__('PNG, JPEG or WebP, at most 2 MB. Anyone can see pictures used on the public pages.')),
                    TextInput::make('name')->label(__('Name'))->maxLength(100)->placeholder(__('e.g. "Cinema seats"')),
                ])
                ->action(function (array $data) {
                    $file = $data['file'] ?? null;
                    try {
                        $image = app(SiteImages::class)->store($file instanceof TemporaryUploadedFile ? (string) $file->get() : '',
                            (string) ($data['name'] ?? '') ?: ($file instanceof TemporaryUploadedFile ? pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) : ''));
                    } catch (\RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }
                    Audit::log('site.picture_added', $image, ['name' => $image->name]);
                    Notification::make()->title(__('Uploaded.'))->success()->send();
                }),
        ];
    }
}
