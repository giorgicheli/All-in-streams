<?php

namespace App\Filament\Resources\CreatorProfileResource\Pages;

use App\Filament\Resources\CreatorProfileResource;
use App\Filament\Support\CreatorDirectoryViews;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCreators extends ManageRecords
{
    use CreatorDirectoryViews;
    protected static string $resource = CreatorProfileResource::class;
    protected static ?string $title = 'Streamer matching';

    public function getSubheading(): ?string
    {
        return 'Compare streamers by location, languages, platforms, followers, live viewers, niche and starting rate. Identities and contacts are private to staff.';
    }

    protected function getHeaderActions(): array
    {
        return [...$this->directoryViewActions(), CreateAction::make()->label('Add streamer profile')];
    }
}
