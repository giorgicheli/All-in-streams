<?php

namespace App\Filament\Resources\InfluencerProfileResource\Pages;

use App\Filament\Resources\InfluencerProfileResource;
use App\Filament\Support\CreatorDirectoryViews;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageInfluencers extends ManageRecords
{
    use CreatorDirectoryViews;
    protected static string $resource = InfluencerProfileResource::class;
    protected static ?string $title = 'Influencer matching';

    public function getSubheading(): ?string { return 'Compare influencers by location, languages, platforms, followers, niche and starting rate. All identities and links are private to staff.'; }

    protected function getHeaderActions(): array { return [...$this->directoryViewActions(), CreateAction::make()->label('Add influencer profile')]; }
}
