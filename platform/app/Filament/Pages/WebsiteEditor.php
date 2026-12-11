<?php

namespace App\Filament\Pages;

use App\Models\SitePageRevision;
use App\Rules\SiteLink;
use App\Services\SiteContent;
use App\Support\Countries;
use App\Support\CreatorPreviewClips;
use App\Support\SiteContentDefaults;
use App\Support\SiteAppearance;
use BackedEnum;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use UnitEnum;

class WebsiteEditor extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-paint-brush';
    protected static string|UnitEnum|null $navigationGroup = 'Website';
    protected static ?string $navigationLabel = 'Website editor';
    protected static ?int $navigationSort = 1;
    protected static ?string $title = 'Website editor';
    protected string $view = 'filament.pages.website-editor';

    #[Locked]
    public string $editingPage = 'home';

    #[Locked]
    public int $previewVersion = 0;

    public array $data = [];
    public ?string $revisionId = null;
    public string $previewTarget = 'home';

    private const BLOCK_LABELS = [
        'hero' => ['Hero & partnership preview', 'heroicon-o-sparkles'],
        'geo_strip' => ['Audience countries', 'heroicon-o-globe-alt'],
        'audiences' => ['Companies, agencies & creators', 'heroicon-o-users'],
        'industries' => ['Industries', 'heroicon-o-puzzle-piece'],
        'process' => ['How it works', 'heroicon-o-list-bullet'],
        'results' => ['Campaign results gallery', 'heroicon-o-chart-bar'],
        'faq' => ['Questions & answers', 'heroicon-o-question-mark-circle'],
        'cta' => ['Call to action', 'heroicon-o-megaphone'],
    ];

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public function mount(): void
    {
        $this->guardStaff();
        $this->fillDraft();
    }

    public function hydrate(): void
    {
        $this->guardStaff();
    }

    public function getSubheading(): ?string
    {
        return 'Edit your content, arrange sections and preview the draft before publishing.';
    }

    public function form(Schema $schema): Schema
    {
        if ($this->editingPage === 'settings') {
            return $schema->components(static::fields(SiteContentDefaults::settings()))->statePath('data');
        }

        if (array_key_exists($this->editingPage, SiteContentDefaults::LEGAL_PAGES)) {
            $defaults = SiteContentDefaults::for($this->editingPage);
            return $schema->components([
                Section::make('Search & sharing')->schema(static::fields($defaults['seo'], 'seo.'))->collapsible()->collapsed(),
                TextInput::make('title')->label('Page title')->required()->maxLength(200),
                RichEditor::make('body')->label('Page content')->json()->minHeight(420)
                    ->toolbarButtons([['bold', 'italic', 'underline', 'strike', 'link', 'clearFormatting'], ['h2', 'h3'], ['bulletList', 'orderedList', 'blockquote'], ['undo', 'redo']])
                    ->linkProtocols(['https', 'mailto', 'tel'])->columnSpanFull()
                    ->helperText('The page title supplies H1. Use H2 for sections and H3 for subsections. Save a draft to preview it, then publish when ready.'),
            ])->statePath('data');
        }

        $blocks = [];
        foreach (SiteContentDefaults::home()['blocks'] as $block) {
            [$label, $icon] = self::BLOCK_LABELS[$block['type']];
            $blocks[] = Block::make($block['type'])->label($label)->icon($icon)->maxItems(1)
                ->schema(static::fields($block['data']))->columns(2);
        }

        return $schema->components([
            Section::make('Search & sharing')->schema(static::fields(SiteContentDefaults::home()['seo'], 'seo.'))->collapsible()->collapsed(),
            Builder::make('blocks')->label('Page sections')->blocks($blocks)
                ->blockIcons()->blockNumbers(false)->collapsible()->collapsed()
                ->reorderableWithButtons()->addActionLabel('Add section')->maxItems(8)
                ->helperText('Drag sections to reorder them. Turn off a section to hide it without deleting its content.'),
        ])->statePath('data');
    }

    public function selectPage(string $page): void
    {
        $this->guardStaff();
        abort_unless(in_array($page, ['home', 'settings', ...array_keys(SiteContentDefaults::LEGAL_PAGES)], true), 404);
        $this->editingPage = $page;
        if ($page === 'home') $this->previewTarget = 'home';
        $this->revisionId = null;
        unset($this->cachedSchemas['form']);
        $this->fillDraft();
        $this->previewVersion++;
    }

    public function saveDraft(): void
    {
        $this->guardStaff();
        $content = $this->form->getState();
        $this->persist(fn () => app(SiteContent::class)->saveDraft(auth()->user(), $this->editingPage, $content));
        $this->previewVersion++;
        Notification::make()->title('Draft saved')->body('The preview is updated. Your published site is unchanged.')->success()->send();
    }

    public function publish(): void
    {
        $this->guardStaff();
        $content = $this->form->getState();
        $this->persist(fn () => app(SiteContent::class)->publish(auth()->user(), $this->editingPage, $content));
        $this->previewVersion++;
        Notification::make()->title('Website content published')->body('The published site now uses this version.')->success()->send();
    }

    public function restoreRevision(): void
    {
        $this->guardStaff();
        $revision = SitePageRevision::query()->whereKey($this->revisionId)
            ->whereHas('page', fn ($query) => $query->where('slug', $this->editingPage))->firstOrFail();
        app(SiteContent::class)->restoreRevision(auth()->user(), $revision->id);
        $this->fillDraft();
        $this->previewVersion++;
        Notification::make()->title('Version restored to draft')->body('Review the preview, then publish when ready.')->success()->send();
    }

    public function revisionOptions(): array
    {
        $this->guardStaff();
        return SitePageRevision::query()->whereHas('page', fn ($query) => $query->where('slug', $this->editingPage))
            ->latest()->limit(20)->get()->mapWithKeys(fn (SitePageRevision $revision) => [
                $revision->id => $revision->created_at->format('d M Y, H:i').' · Version '.$revision->id,
            ])->all();
    }

    public function previewUrl(): string
    {
        $target = in_array($this->previewTarget, ['home', 'login', 'register'], true) ? $this->previewTarget : 'home';
        return url('/admin/website-preview/'.$this->editingPage).'?'.http_build_query(['v' => $this->previewVersion, 'view' => $target]);
    }

    public function updatedPreviewTarget(string $target): void
    {
        $this->guardStaff();
        abort_unless(in_array($target, ['home', 'login', 'register'], true), 404);
        $this->previewVersion++;
    }

    private function guardStaff(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    private function fillDraft(): void
    {
        $this->form->fill(app(SiteContent::class)->getDraft($this->editingPage));
    }

    private function persist(\Closure $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            $messages = [];
            $keys = array_keys($this->data['blocks'] ?? []);
            foreach ($exception->errors() as $path => $errors) {
                $path = preg_replace_callback('/^blocks\.(\d+)\./', fn (array $match) => 'blocks.'.($keys[(int) $match[1]] ?? $match[1]).'.', $path);
                $messages['data.'.$path] = $errors;
            }
            throw ValidationException::withMessages($messages);
        }
    }

    /** Build human-labelled form fields from the same typed defaults used publicly. */
    private static function fields(array $defaults, string $prefix = ''): array
    {
        $fields = [];
        foreach ($defaults as $key => $value) {
            $name = $prefix.$key;
            $label = static::fieldLabel($key);
            if ($key === 'appearance' && $prefix === '') {
                $fields[] = Section::make('Main colors')->description('Choose the starting theme and the accent used on each background. Visitors can switch themes.')
                    ->schema([
                        Select::make('appearance.default_theme')->label('Default website theme')
                            ->options(['dark' => 'Dark', 'light' => 'Light'])->required()
                            ->default(SiteAppearance::DEFAULTS['default_theme'])->in(SiteAppearance::THEMES)->columnSpanFull(),
                        ColorPicker::make('appearance.light_accent')->label('Light background accent')->hex()->required()
                            ->default(SiteAppearance::DEFAULTS['light_accent'])->rules(['regex:'.SiteAppearance::HEX_PATTERN])
                            ->helperText('Accent on light backgrounds. Use a full six-digit hex color, such as #0a5cff.'),
                        ColorPicker::make('appearance.dark_accent')->label('Dark background accent')->hex()->required()
                            ->default(SiteAppearance::DEFAULTS['dark_accent'])->rules(['regex:'.SiteAppearance::HEX_PATTERN])
                            ->helperText('Accent on dark backgrounds. Use a full six-digit hex color, such as #c5f65c.'),
                    ])->columns(2)->collapsible();
                continue;
            }
            if ($key === 'name' && isset($defaults['code'])) $label = 'Country name';
            if ($key === 'label' && count($defaults) === 1) $label = 'Region name';
            if (is_bool($value)) {
                $fields[] = Toggle::make($name)->label($key === 'enabled' ? 'Show this section' : $label)->default($value)->columnSpanFull();
                continue;
            }
            if (in_array($key, ['video_path', 'poster_path'], true)) {
                $upload = FileUpload::make($name)->label($key === 'video_path' ? 'Public preview video' : 'Preview poster')
                    ->disk('public')->directory('site-content/reels')->visibility('public')->columnSpanFull();
                if ($key === 'video_path') {
                    $upload->acceptedFileTypes(['video/mp4', 'video/webm'])->maxSize(12288)
                        ->helperText('Public MP4 or WebM, up to 12 MB. Use a short, muted clip you have permission to publish. Empty uses the selected sample format.');
                } else {
                    $upload->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->image()->maxSize(2048)
                        ->imagePreviewHeight('130')->helperText('Public JPG, PNG or WebP, up to 2 MB. Empty uses the selected sample poster.');
                }
                $fields[] = $upload;
                continue;
            }
            if (in_array($key, ['video_source_url', 'link_url'], true)) {
                $field = TextInput::make($name)->label($key === 'video_source_url' ? 'Video source link (optional)' : 'Open this link when clicked (optional)')
                    ->default($value)->maxLength(2048)->columnSpanFull();
                if ($key === 'video_source_url') {
                    $field->placeholder('https://media.example.com/preview.mp4')->rules([new \App\Rules\PublicVideoSource()])
                        ->helperText('Direct public HTTPS MP4 or WebM. This overrides the upload and sample footage. A YouTube, Twitch or Kick watch-page link belongs in the next field.');
                } else {
                    $field->placeholder('https://www.youtube.com/watch?v=...')->rules([new SiteLink()])
                        ->helperText('Optional destination for this exact clip, such as its YouTube, Twitch or Kick page. Empty leaves the preview unlinked.');
                }
                $fields[] = $field;
                continue;
            }
            if ($key === 'sample_clip') {
                $fields[] = Select::make($name)->label('Fallback sample footage')->options(CreatorPreviewClips::options($value))->default($value)->required();
                continue;
            }
            if ($key === 'image_path' || $key === 'logo_path') {
                $fields[] = FileUpload::make($name)->label($key === 'logo_path' ? 'Brand logo' : 'Section image')
                    ->disk('public')->directory('site-content')->visibility('public')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                    ->image()->maxSize(4096)->imagePreviewHeight('150')->columnSpanFull()
                    ->helperText('JPG, PNG, WebP or GIF, up to 4 MB. Leave empty to use the original design.');
                continue;
            }
            if (is_array($value)) {
                if (array_is_list($value)) {
                    $sample = $value[0] ?? ['text' => ''];
                    $repeater = Repeater::make($name)->label($label)->default($value)->maxItems(static::listLimit($key))
                        ->collapsible()->collapsed()->reorderableWithButtons()->columnSpanFull();
                    if ($key === 'clips') $repeater->minItems(2)->itemNumbers()->helperText('Use the arrow buttons to order the two video rows. The first half appears in the upper row, the remainder in the lower row. Each row shows about 2.2 previews and moves in the opposite direction. Each clip keeps its own source and optional watch link. Clip titles remain available as accessible labels. Private creator verification videos are never used here.');
                    if (is_array($sample)) {
                        $repeater->schema(static::fields($sample))->columns(2)
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? $state['question'] ?? $state['label'] ?? $state['name'] ?? $state['text'] ?? null);
                    } else {
                        $repeater->simple(TextInput::make('text')->label($label)->required()->maxLength(5000));
                    }
                    $fields[] = $repeater;
                } else {
                    $fields[] = Section::make($label)->schema(static::fields($value, $name.'.'))->columns(2)->collapsible()->collapsed();
                }
                continue;
            }
            if (is_int($value)) {
                $fields[] = TextInput::make($name)->label($label)->default($value)->required()->numeric()->integer()->minValue(0)->maxValue(10000000);
                continue;
            }
            if ($key === 'icon') {
                $fields[] = Select::make($name)->label('Icon')->options(array_combine(SiteContentDefaults::ICONS, array_map(fn ($icon) => str($icon)->replace('_', ' ')->title()->toString(), SiteContentDefaults::ICONS)))
                    ->required()->searchable()->default($value);
                continue;
            }
            if ($key === 'code') {
                $fields[] = Select::make($name)->label('Country flag')->options(fn () => Countries::options())->required()->searchable()->default($value);
                continue;
            }
            if ($prefix === 'contact.' && $key === 'email') {
                $fields[] = TextInput::make($name)->label('Contact email on record')->email()->maxLength(254)
                    ->default($value)->helperText('Not displayed on the Contact page. Form messages are saved in Contact messages; configure their email notifications in Email settings.');
                continue;
            }
            $long = in_array($key, ['body', 'mobile_body', 'description', 'answer', 'privacy_note', 'channel_help', 'password_help', 'site_description'], true) || ($prefix === 'contact.' && $key === 'title');
            $field = $long ? Textarea::make($name)->rows(3)->columnSpanFull() : TextInput::make($name);
            $field->label($key === 'mobile_body' ? 'Mobile matching description' : $label)->default($value)->maxLength(5000);
            if ($value !== '' && $value !== null && ! in_array($key, ['suffix', 'body_emphasis'], true)) $field->required();
            if ($key === 'body_emphasis') $field->helperText('An exact phrase from the description to show in bold. Leave empty for plain text.');
            if ($key === 'url' || str_ends_with($key, '_url')) $field->maxLength(2048)->rules([new SiteLink()]);
            if ($prefix === 'seo.') $field->maxLength($key === 'title' ? 200 : 500);
            $fields[] = $field;
        }
        return $fields;
    }

    private static function listLimit(string $key): int
    {
        return match ($key) {
            'items', 'countries', 'preview_countries' => 30,
            'benefits' => 3,
            'clips' => CreatorPreviewClips::MAX_CLIPS,
            default => 12,
        };
    }

    private static function fieldLabel(string $key): string
    {
        return [
            'seo' => 'Search & sharing', 'brand_name' => 'Brand name', 'brand_tagline' => 'Brand tagline',
            'navigation' => 'Main navigation', 'header' => 'Header buttons', 'footer' => 'Footer', 'contact' => 'Contact page', 'network_stats' => 'Network statistics', 'count' => 'Displayed count', 'is_demo' => 'Show sample-data label',
            'creator_reels' => 'Creator video showcase', 'clips' => 'Public preview clips', 'format' => 'Format caption',
            'creator_orbit' => 'Creator connections visual',
            'site_intro' => 'First-visit introduction',
            'brand_spotlight' => 'Brands & streamers spotlight', 'card_title' => 'Overlay card title', 'card_status' => 'Overlay card status',
            'auth_story' => 'Sign-in & registration story', 'auth' => 'Account page copy', 'labels' => 'Form labels',
            'login' => 'Sign-in page', 'register' => 'Registration page', 'eyebrow' => 'Small heading',
            'title_line_1' => 'Headline · first line', 'title_line_2' => 'Headline · second line',
            'market_label' => 'Hero category label', 'benefits' => 'Hero partnership benefits',
            'primary_label' => 'Primary button text', 'primary_url' => 'Primary button link',
            'secondary_label' => 'Secondary button text', 'secondary_url' => 'Secondary button link',
            'url' => 'Link', 'label' => 'Link text', 'code' => 'Country code', 'name' => 'Name',
            'image_alt' => 'Image description', 'preview_countries' => 'Preview card flags',
            'countries' => 'Countries in the strip', 'perks' => 'Partnership benefits',
        ][$key] ?? str($key)->replace('_', ' ')->headline()->toString();
    }
}
