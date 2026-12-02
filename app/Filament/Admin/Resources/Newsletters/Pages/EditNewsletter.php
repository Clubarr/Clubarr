<?php

namespace App\Filament\Admin\Resources\Newsletters\Pages;

use App\Filament\Admin\Resources\Newsletters\NewsletterResource;
use App\Models\Newsletter;
use Filament\Resources\Pages\EditRecord;

class EditNewsletter extends EditRecord
{
    protected static string $resource = NewsletterResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Newsletter $newsletter */
        $newsletter = $this->getRecord();
        abort_unless(in_array($newsletter->fresh()?->status, ['draft', 'scheduled'], true), 403); // sent or sending meanwhile

        return ['status' => filled($data['send_at'] ?? null) ? 'scheduled' : 'draft'] + $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
