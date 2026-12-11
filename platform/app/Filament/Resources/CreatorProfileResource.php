<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CreatorProfileResource\Pages\ManageCreators;
use App\Models\Brief;
use App\Models\CreatorProfile;
use App\Rules\StreamingChannelUrl;
use App\Rules\SocialProfileUrl;
use App\Services\CampaignWorkflow;
use App\Services\CreatorProofVideo;
use App\Filament\Support\ProviderOfferActions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class CreatorProfileResource extends ManagedResource
{
    protected static ?string $model = CreatorProfile::class;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';
    protected static ?string $navigationLabel = 'Streamers';
    protected static ?string $modelLabel = 'streamer';
    protected static ?string $pluralModelLabel = 'streamers';
    protected static string|UnitEnum|null $navigationGroup = 'Network';
    protected static ?int $navigationSort = 1;
    protected static ?string $recordTitleAttribute = 'public_name';

    public static function creatorType(): string { return 'streamer'; }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class])->whereIn('creator_type', [static::creatorType(), 'both']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Hidden::make('creator_type')->default(static::creatorType())->dehydrateStateUsing(fn ($state) => $state === 'both' ? 'both' : static::creatorType()),
            Section::make('Creator identity')->description('Internal staff view. Account identities, channel links and contact details are private to administrators.')->schema([
                Select::make('user_id')->relationship('user', 'email', modifyQueryUsing: fn (Builder $query) => $query->where('role', 'creator'))->label('Creator account')->required()->searchable()->preload()->unique(ignoreRecord: true),
                TextInput::make('public_name')->required()->maxLength(120),
                TextInput::make('country')->required()->maxLength(80),
                Hidden::make('language')->default('English'),
                TagsInput::make('languages')->label('Languages')->required()->rules(['array', 'max:12'])
                    ->afterStateHydrated(fn (TagsInput $component, ?CreatorProfile $record) => $component->state($record?->directoryLanguages() ?: ['English']))
                    ->nestedRecursiveRules(['string', 'max:80', 'distinct:ignore_case'])->helperText('Add every language used in their content.'),
                Select::make('platform')->options(fn (?CreatorProfile $record) => $record?->creator_type === 'both' ? ['Twitch' => 'Twitch', 'Kick' => 'Kick', 'Instagram' => 'Instagram', 'Facebook' => 'Facebook', 'YouTube' => 'YouTube', 'TikTok' => 'TikTok'] : static::platformOptions())->required(),
                TextInput::make('channel_url')->url()->required()->maxLength(255),
                TextInput::make('twitch_url')->label('Twitch channel')->url()->maxLength(255)->rules([new StreamingChannelUrl('Twitch')])->helperText('Private channel link; visible to administrators only.')->visible(fn (?CreatorProfile $record) => static::creatorType() === 'streamer' || $record?->creator_type === 'both'),
                TextInput::make('kick_url')->label('Kick channel')->url()->maxLength(255)->rules([new StreamingChannelUrl('Kick')])->visible(fn (?CreatorProfile $record) => static::creatorType() === 'streamer' || $record?->creator_type === 'both'),
                ...array_map(fn (string $field, string $platform) => TextInput::make($field)->label($platform.' profile')->url()->maxLength(255)->rules([new SocialProfileUrl($platform)])->visible(fn (?CreatorProfile $record) => static::creatorType() === 'influencer' || $record?->creator_type === 'both'), array_keys(SocialProfileUrl::FIELDS), array_values(SocialProfileUrl::FIELDS)),
            ])->columns(2)->columnSpanFull(),
            Section::make('Followers by platform')->description('Optional breakdown. Leave an unknown count empty. Total followers is the sum of entered counts, not deduplicated audience reach.')->schema([
                ...array_map(fn (string $platform) => TextInput::make('platform_followers.'.$platform)->label($platform)->numeric()->integer()->minValue(0)->maxValue(2147483647)->nullable()->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set): void {
                        $counts = array_filter($get('platform_followers') ?? [], fn ($count) => is_numeric($count));
                        if ($counts) $set('followers', array_sum($counts));
                    }), array_keys(CreatorProfile::PLATFORM_FIELDS)),
            ])->columns(3)->columnSpanFull(),
            Section::make('Platforms shown in the directory')->description('Display controls only. Hiding a platform retains its channel link, follower data and matching filters.')->schema([
                CheckboxList::make('directory_platforms')->label('Visible platforms')->options(array_combine(array_keys(CreatorProfile::PLATFORM_FIELDS), array_keys(CreatorProfile::PLATFORM_FIELDS)))
                    ->columns(3)->default(['Twitch', 'Kick'])
                    ->afterStateHydrated(fn (CheckboxList $component, ?CreatorProfile $record) => $component->state($record?->directoryDisplayPlatforms() ?? ['Twitch', 'Kick'])),
            ])->columnSpanFull(),
            Section::make('Audience and partnerships')->schema([
                TextInput::make('followers')->label('Total followers')->numeric()->integer()->minValue(0)->maxValue(12884901882)->required()
                    ->readOnly(fn (Get $get) => count(array_filter($get('platform_followers') ?? [], fn ($count) => is_numeric($count))) > 0)
                    ->helperText('Calculated from the platform breakdown when counts are entered; otherwise the existing total is retained.'),
                TextInput::make('average_viewers')->label('Average live viewers')->numeric()->integer()->minValue(0)->maxValue(2147483647)->required()->helperText('Use 0 when no live-viewer figure has been supplied.'),
                TextInput::make('historical_ftds')->label('Historical FTDs')->numeric()->integer()->nullable()->minValue(0)->maxValue(2147483647)
                    ->afterStateHydrated(fn (TextInput $component, ?CreatorProfile $record) => $component->state($record?->historical_ftds))
                    ->helperText('First-time depositors from past campaigns. Staff-only; masked in the directory until revealed. Leave empty if not supplied.'),
                TagsInput::make('audience_geos')->label('Audience GEOs')->placeholder('Add a country')->required(),
                Select::make('niches')->label('Content niches')->multiple()->options(array_combine(CreatorProfile::NICHES, CreatorProfile::NICHES))->maxItems(9)->searchable(),
                TagsInput::make('promotion_markets')->label('Promotion markets')->placeholder('Add a country')->rules(['array', 'max:60'])
                    ->nestedRecursiveRules(['string', 'max:80', 'distinct:ignore_case'])
                    ->helperText('Markets reviewed by your team for campaign matching. Separate from audience GEOs; not an automatic legal approval.'),
                Select::make('vertical')->options(['Gaming' => 'Gaming', 'Esports' => 'Esports', 'iGaming' => 'iGaming'])->required(),
                TextInput::make('rate')->label(static::creatorType() === 'streamer' ? 'From / stream' : 'From / collaboration')->numeric()->minValue(0)->maxValue(9999999999.99)->prefix('€')->required()->helperText('Internal starting rate in EUR. Never included in a business proposal.'),
                Select::make('commercial_model')->options(['Fixed' => 'Fixed', 'Fixed + CPA' => 'Fixed + CPA', 'CPA' => 'CPA', 'Revenue share' => 'Revenue share', 'Open' => 'Open to discussion'])->required(),
                Select::make('availability')->options(['Open' => 'Open', 'Opening soon' => 'Opening soon', 'Unavailable' => 'Unavailable'])->required(),
                Select::make('status')->options(['draft' => 'Application draft', 'pending' => 'Pending review', 'approved' => 'Approved', 'declined' => 'Declined'])->required(),
                Textarea::make('bio')->maxLength(3000)->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $cards = ($table->getLivewire()->directoryView ?? 'list') === 'cards';
        $columns = [
            ViewColumn::make('public_name')->label('Creator')->view('filament.tables.creator-directory-identity')->searchable()->sortable(),
            TextColumn::make('country')->label('Location')->searchable()->sortable(),
            TextColumn::make('language')->label('Languages')->state(fn (CreatorProfile $record) => $record->directoryLanguages())->badge(),
            ViewColumn::make('platform')->label('Platforms')->view('filament.tables.creator-directory-platforms')->disabledClick(),
            TextColumn::make('followers')->label('Total followers')->numeric()->sortable(),
            TextColumn::make('average_viewers')->label('Avg. live viewers')->formatStateUsing(fn ($state, CreatorProfile $record) => $record->creator_type === 'influencer' && ! $state ? '—' : number_format($state))->sortable(),
            ViewColumn::make('historical_ftds')->label('FTDs')->view('filament.tables.creator-directory-ftds')->sortable()->disabledClick(),
            TextColumn::make('rate')->money('EUR')->sortable()->label('Internal starting rate')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('niches')->label('Niches')->state(fn (CreatorProfile $record) => $record->directoryNiches())->badge(),
            TextColumn::make('promotion_markets')->label('Promotion markets')->badge()->placeholder('Not set'),
            TextColumn::make('audience_geos')->label('Audience countries')->badge()->separator(',')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('user.telegram')->label('Telegram')->copyable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('availability')->badge()->color(fn (string $state) => $state === 'Open' ? 'success' : 'gray')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('status')->badge()->color(fn (string $state) => $state === 'approved' ? 'success' : 'warning'),
        ];
        if ($cards) {
            foreach ($columns as $column) $column->hidden();
            $columns[] = Stack::make([ViewColumn::make('directory_profile')->view('filament.tables.creator-directory-card')->searchable(['public_name'])->disabledClick()]);
        }
        return $table
            ->recordAction(null)->recordUrl(null)
            ->heading(fn ($livewire) => number_format($livewire->getFilteredTableQuery()->count()).' '.(static::creatorType() === 'streamer' ? 'streamers' : 'influencers'))
            ->defaultSort($cards ? function (Builder $query, $livewire): Builder {
                $column = $livewire->getTableSortColumn();
                if (! in_array($column, ['public_name', 'country', 'followers', 'average_viewers', 'rate', 'historical_ftds'], true)) return $query->orderByDesc('created_at');
                return $query->orderBy($column, $livewire->getTableSortDirection() === 'asc' ? 'asc' : 'desc');
            } : 'created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->columns($columns)->contentGrid($cards ? ['md' => 2, 'xl' => 3] : null)
            ->filtersLayout(FiltersLayout::AboveContent)->filtersFormColumns(1)->deferFilters(false)
            ->filtersFormSchema(fn (array $filters) => [
                Grid::make(['default' => 2, 'xl' => 4])->schema(array_intersect_key($filters, array_flip(['country', 'language', 'platform', 'niche'])))->columnSpanFull(),
                Section::make('Audience, rates & review')->schema(array_diff_key($filters, array_flip(['country', 'language', 'platform', 'niche'])))
                    ->columns(['md' => 2, 'xl' => 3])->collapsible()->collapsed()->columnSpanFull(),
            ])
            ->filters([
                TrashedFilter::make(),
                SelectFilter::make('country')->options(fn () => CreatorProfile::query()->distinct()->orderBy('country')->pluck('country', 'country')->all())->searchable(),
                SelectFilter::make('language')->label('Language')->options(fn () => CreatorProfile::query()->get(['language', 'languages'])->flatMap->directoryLanguages()->unique()->sort()->mapWithKeys(fn ($language) => [$language => $language])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, string $language) => $q->speaking($language)))->searchable(),
                SelectFilter::make('audience_country')->label('Audience country')->options(fn () => CreatorProfile::query()->whereIn('creator_type', [static::creatorType(), 'both'])->pluck('audience_geos')->flatten()->filter()->unique()->sort()->mapWithKeys(fn ($country) => [$country => $country])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, string $country) => $q->whereJsonContains('audience_geos', $country)))->searchable(),
                Filter::make('budget')->schema([TextInput::make('maximum_rate')->label('Maximum creator rate (EUR)')->numeric()->minValue(0)->maxValue(999999999.99)])
                    ->query(fn (Builder $query, array $data) => $query->when(isset($data['maximum_rate']) && $data['maximum_rate'] !== '' && is_numeric($data['maximum_rate']) && (float) $data['maximum_rate'] >= 0, fn (Builder $q) => $q->where('rate', '<=', (float) $data['maximum_rate'])))
                    ->indicateUsing(fn (array $data) => isset($data['maximum_rate']) && $data['maximum_rate'] !== '' ? 'Maximum rate: EUR '.number_format((float) $data['maximum_rate'], 2) : null),
                SelectFilter::make('platform')->options(array_combine(array_keys(CreatorProfile::PLATFORM_FIELDS), array_keys(CreatorProfile::PLATFORM_FIELDS)))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, string $platform) => $q->onDirectoryPlatform($platform))),
                SelectFilter::make('niche')->options(array_combine(CreatorProfile::NICHES, CreatorProfile::NICHES))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, string $niche) => $q->inDirectoryNiche($niche))),
                SelectFilter::make('promotion_market')->label('Promotion market')->options(fn () => CreatorProfile::query()->pluck('promotion_markets')->flatten()->filter()->unique()->sort()->mapWithKeys(fn ($market) => [$market => $market])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, string $market) => $q->whereJsonContains('promotion_markets', $market)))->searchable(),
                ...array_map(fn (string $column, string $label) => Filter::make($column.'_range')->label($label)
                    ->schema([TextInput::make('minimum')->label($label.' from')->numeric()->integer()->minValue(0)->maxValue(12884901882), TextInput::make('maximum')->label($label.' up to')->numeric()->integer()->minValue(0)->maxValue(12884901882)])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when(is_numeric($data['minimum'] ?? null) && $data['minimum'] >= 0, fn (Builder $q) => $q->where($column, '>=', (int) $data['minimum']))
                        ->when(is_numeric($data['maximum'] ?? null) && $data['maximum'] >= 0, fn (Builder $q) => $q->where($column, '<=', (int) $data['maximum'])))
                    ->indicateUsing(fn (array $data) => array_filter([
                        filled($data['minimum'] ?? null) ? $label.' ≥ '.number_format((float) $data['minimum']) : null,
                        filled($data['maximum'] ?? null) ? $label.' ≤ '.number_format((float) $data['maximum']) : null,
                    ])), ['followers', 'average_viewers'], ['Followers', 'Live viewers']),
                SelectFilter::make('account_verification')->label('Account verification')->options(['verified' => 'Verified account', 'pending' => 'Pending review', 'rejected' => 'Rejected'])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, string $state) => $q->whereHas('user', fn (Builder $user) => $user->where('partner_verification_status', $state)))),
                SelectFilter::make('status')->options(['draft' => 'Application draft', 'pending' => 'Pending review', 'approved' => 'Approved', 'declined' => 'Declined']),
                SelectFilter::make('availability')->options(['Open' => 'Open', 'Opening soon' => 'Opening soon', 'Unavailable' => 'Unavailable']),
            ])
            ->recordActions([
                Action::make('proofVideo')->label('Verification video')->icon('heroicon-o-play-circle')->color('gray')
                    ->visible(fn (CreatorProfile $record) => filled($record->verification_video_path))
                    ->url(fn (CreatorProfile $record) => route('admin.creator-video', $record))->openUrlInNewTab(),
                Action::make('deleteProofVideo')->label('Delete verification video')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->visible(fn (CreatorProfile $record) => filled($record->verification_video_path))
                    ->modalDescription('Permanently deletes this private verification video. The creator will need to upload a replacement before submitting their profile again.')
                    ->action(function (CreatorProfile $record) { app(CreatorProofVideo::class)->delete($record); Notification::make()->title('Verification video deleted')->success()->send(); }),
                EditAction::make()->label('Profile')->visible(fn (?CreatorProfile $record) => $record && !$record->trashed() && !self::committed($record))
                    ->using(function (CreatorProfile $record, array $data): CreatorProfile {
                        return DB::transaction(function () use ($record, $data) {
                            $record = CreatorProfile::withTrashed()->lockForUpdate()->findOrFail($record->id);
                            if ($record->trashed() || self::committed($record)) throw ValidationException::withMessages(['status' => 'Resolve this creator\'s contract or live campaign before changing the profile.']);
                            $record->update($data);
                            return $record;
                        });
                    }),
                ViewAction::make()->label('Profile')->visible(fn (?CreatorProfile $record) => $record && self::committed($record)),
                Action::make('invite')->label('Send invitation')->icon('heroicon-o-paper-airplane')->color('primary')
                    ->visible(fn (CreatorProfile $record) => $record->status === 'approved' && !$record->trashed())
                    ->modalDescription('The creator receives your invitation and compensation terms. Their identity and contacts remain private to administrators.')
                    ->schema([ProviderOfferActions::campaignField(), ...ProviderOfferActions::terms()])
                    ->action(function (CreatorProfile $record, array $data) {
                        try {
                            app(CampaignWorkflow::class)->invite(Brief::findOrFail($data['brief_id']), $record, auth()->user(), $data);
                        } catch (ValidationException $exception) {
                            Notification::make()->title('Invitation could not be sent')->body(collect($exception->errors())->flatten()->first())->warning()->send();
                            throw new Halt;
                        }
                        Notification::make()->title('Invitation sent')->body('The opportunity is now available in the creator portal.')->success()->send();
                    }),
                DeleteAction::make()->label('Delete creator')->requiresConfirmation()
                    ->modalDescription('Removes the creator from matching and retains past campaign history. A provider selected for contracts or a live campaign cannot be deleted until that work is resolved.')
                    ->using(function (CreatorProfile $record): bool {
                        ProviderOfferActions::run(fn () => app(CampaignWorkflow::class)->deleteCreator($record, auth()->user()), 'Creator deleted');
                        return true;
                    }),
                RestoreAction::make()->label('Restore creator')->using(fn (CreatorProfile $record): bool => DB::transaction(function () use ($record) {
                    $record = CreatorProfile::withTrashed()->lockForUpdate()->findOrFail($record->id);
                    $record->status = 'pending';
                    return (bool)$record->restore();
                })),
            ])
            ->toolbarActions([
                BulkAction::make('inviteMany')->label('Send invitations to selected')->icon('heroicon-o-paper-airplane')
                    ->schema([ProviderOfferActions::campaignField(), ...ProviderOfferActions::terms()])
                    ->action(fn (Collection $records, array $data) => ProviderOfferActions::send(Brief::findOrFail($data['brief_id']), $records->modelKeys(), [], $data))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('Build your creator network')->emptyStateDescription('Creator applications appear here for review and campaign matching.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageCreators::route('/')];
    }

    protected static function platformOptions(): array
    {
        return static::creatorType() === 'influencer'
            ? ['Instagram' => 'Instagram', 'Facebook' => 'Facebook', 'TikTok' => 'TikTok', 'YouTube' => 'YouTube']
            : ['Twitch' => 'Twitch', 'Kick' => 'Kick'];
    }

    private static function committed(CreatorProfile $record): bool
    {
        return $record->invitations()->where('selection_status', 'selected')->whereHas('brief', fn ($query) => $query->whereIn('status', ['contracts', 'live']))->exists();
    }
}
