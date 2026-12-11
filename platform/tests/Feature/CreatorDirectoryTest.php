<?php

namespace Tests\Feature;

use App\Filament\Resources\CreatorProfileResource\Pages\ManageCreators;
use App\Filament\Resources\InfluencerProfileResource\Pages\ManageInfluencers;
use App\Models\CreatorProfile;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CreatorDirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('d', 32))]);
        $this->withoutVite();
    }

    private function staff(): User
    {
        $staff = User::factory()->create(['role' => 'admin']);
        $this->actingAs($staff);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        return $staff;
    }

    private function creator(array $overrides = []): CreatorProfile
    {
        return CreatorProfile::create(array_replace([
            'user_id' => User::factory()->create(['role' => 'creator'])->id,
            'creator_type' => 'streamer', 'public_name' => 'Private matching profile',
            'country' => 'Canada', 'language' => 'English', 'platform' => 'Twitch',
            'channel_url' => 'https://www.twitch.tv/private_creator', 'twitch_url' => 'https://www.twitch.tv/private_creator',
            'followers' => 48000, 'average_viewers' => 1200, 'audience_geos' => ['Germany'],
            'vertical' => 'iGaming', 'rate' => 650, 'commercial_model' => 'Fixed + CPA',
            'availability' => 'Open', 'status' => 'approved',
        ], $overrides));
    }

    public function test_existing_profiles_keep_their_totals_and_unknown_secondary_counts_are_not_invented(): void
    {
        $profile = $this->creator(['kick_url' => 'https://kick.com/private_creator']);
        $this->assertSame(['English'], $profile->directoryLanguages());
        $this->assertSame(['iGaming'], $profile->directoryNiches());
        $this->assertSame(48000, $profile->directoryChannels()[0]['followers']);
        $this->assertNull($profile->directoryChannels()[1]['followers']);
        $profile->update(['bio' => 'An unrelated update']);
        $this->assertSame(48000, $profile->fresh()->followers);
    }

    public function test_staff_can_save_multiple_languages_platform_counts_niches_and_promotion_markets(): void
    {
        $profile = $this->creator();
        $this->staff();
        Livewire::test(ManageCreators::class)->callTableAction('edit', $profile, data: [
            'languages' => ['Portuguese', 'English'], 'platform_followers' => ['Twitch' => 310000, 'Kick' => 205000],
            'niches' => ['Casino', 'Sports betting'], 'promotion_markets' => ['Brazil', 'Portugal'],
        ])->assertHasNoActionErrors();
        $profile->refresh();
        $this->assertSame(['Portuguese', 'English'], $profile->languages);
        $this->assertSame('Portuguese', $profile->language);
        $this->assertSame(515000, $profile->followers);
        $this->assertSame(['Twitch' => 310000, 'Kick' => 205000], $profile->platform_followers);
        $this->assertSame(['Casino', 'Sports betting'], $profile->niches);
        $this->assertSame(['Brazil', 'Portugal'], $profile->promotion_markets);
    }

    public function test_filters_match_secondary_platform_and_language_and_combine_with_the_existing_budget_filter(): void
    {
        $shown = $this->creator(['languages' => ['English', 'Spanish'], 'platform_followers' => ['Twitch' => 30000, 'Kick' => 20000], 'niches' => ['Casino', 'Poker'], 'promotion_markets' => ['Canada']]);
        $wrong = $this->creator(['languages' => ['French'], 'niches' => ['Gaming'], 'promotion_markets' => ['France'], 'rate' => 1900]);
        $otherRole = $this->creator(['creator_type' => 'influencer', 'platform' => 'Instagram', 'twitch_url' => null, 'channel_url' => 'https://www.instagram.com/private_creator', 'languages' => ['Spanish'], 'niches' => ['Casino']]);
        $this->staff();
        Livewire::test(ManageCreators::class)->filterTable('language', 'Spanish')->filterTable('platform', 'Kick')
            ->filterTable('niche', 'Casino')->filterTable('promotion_market', 'Canada')
            ->filterTable('followers_range', ['minimum' => 40000, 'maximum' => 60000])
            ->filterTable('average_viewers_range', ['minimum' => 1000, 'maximum' => 1500])
            ->filterTable('budget', ['maximum_rate' => 800])
            ->assertCanSeeTableRecords([$shown])->assertCanNotSeeTableRecords([$wrong, $otherRole]);
        Livewire::test(ManageInfluencers::class)->filterTable('niche', 'Casino')
            ->assertCanSeeTableRecords([$otherRole])->assertCanNotSeeTableRecords([$shown]);
    }

    public function test_staff_can_create_a_profile_with_a_calculated_breakdown(): void
    {
        $account = User::factory()->create(['role' => 'creator']);
        $this->staff();
        Livewire::test(ManageCreators::class)->callAction('create', data: [
            'user_id' => $account->id, 'public_name' => 'New private profile', 'country' => 'Canada',
            'languages' => ['French', 'English'], 'platform' => 'Twitch',
            'channel_url' => 'https://www.twitch.tv/new_private_creator',
            'twitch_url' => 'https://www.twitch.tv/new_private_creator',
            'platform_followers' => ['Twitch' => 35000, 'Kick' => 15000], 'followers' => 0, 'average_viewers' => 850,
            'audience_geos' => ['Canada'], 'niches' => ['Slots'], 'promotion_markets' => ['Canada'],
            'vertical' => 'iGaming', 'rate' => 500, 'commercial_model' => 'Fixed', 'availability' => 'Open', 'status' => 'pending',
        ])->assertHasNoActionErrors();
        $profile = $account->creatorProfile;
        $this->assertSame(50000, $profile->followers);
        $this->assertSame('French', $profile->language);
        $this->assertSame(['French', 'English'], $profile->languages);
    }

    public function test_untrusted_legacy_urls_do_not_become_clickable_staff_links(): void
    {
        $profile = $this->creator(['channel_url' => 'javascript:alert(1)', 'twitch_url' => 'https://twitch.tv.evil.example/person', 'kick_url' => 'https://kick.com/user?redirect=evil']);
        foreach ($profile->directoryChannels() as $channel) $this->assertNull($channel['url']);
    }

    public function test_staff_chooses_display_platforms_without_removing_links_or_matching_data(): void
    {
        $profile = $this->creator(['creator_type' => 'both', 'instagram_url' => 'https://www.instagram.com/private_creator', 'tiktok_url' => 'https://www.tiktok.com/@private_creator', 'historical_ftds' => 85]);
        $this->assertSame(['Twitch'], array_column($profile->directoryVisibleChannels(), 'platform'));
        $this->assertArrayNotHasKey('historical_ftds', $profile->toArray());
        $this->staff();
        Livewire::test(ManageCreators::class)->callTableAction('edit', $profile, data: [
            'directory_platforms' => ['Twitch', 'Kick', 'TikTok'], 'historical_ftds' => 127,
        ])->assertHasNoActionErrors();
        $profile->refresh();
        $this->assertSame(127, $profile->historical_ftds);
        $this->assertSame(['Twitch', 'TikTok'], array_column($profile->directoryVisibleChannels(), 'platform'));
        $this->assertSame('https://www.instagram.com/private_creator', $profile->instagram_url);
        $this->assertTrue(CreatorProfile::onDirectoryPlatform('Instagram')->whereKey($profile)->exists());
        $profile->update(['directory_platforms' => []]);
        $this->assertSame([], $profile->directoryVisibleChannels());
        $this->assertNotEmpty($profile->directoryChannels());
    }

    public function test_ftds_are_staff_only_and_hidden_by_default_in_the_directory(): void
    {
        $profile = $this->creator(['historical_ftds' => 87531]);
        $this->staff();
        Livewire::test(ManageCreators::class)->assertSee('Reveal')->assertSee('x-show="revealed" x-cloak', false)
            ->assertSee('87,531')->assertDontSee('From / stream')->assertDontSee('From / collaboration');
        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee('87,531')->assertDontSee('87531');
        foreach ([-1, 1.5, 'not a count'] as $invalid) {
            try { $profile->fresh()->update(['historical_ftds' => $invalid]); $this->fail('An invalid FTD total was accepted.'); }
            catch (ValidationException $exception) { $this->assertArrayHasKey('historical_ftds', $exception->errors()); }
        }
        $this->assertSame(87531, $profile->fresh()->historical_ftds);
    }

    public function test_legacy_and_secondary_channel_links_remain_searchable_by_platform(): void
    {
        $primary = $this->creator();
        $secondary = $this->creator(['kick_url' => 'https://kick.com/another_creator']);
        $this->staff();
        Livewire::test(ManageCreators::class)->filterTable('platform', 'Kick')
            ->assertCanSeeTableRecords([$secondary])->assertCanNotSeeTableRecords([$primary]);
        Livewire::test(ManageCreators::class)->filterTable('language', 'English')->filterTable('niche', 'iGaming')
            ->assertCanSeeTableRecords([$primary, $secondary]);
    }

    public function test_card_and_list_views_keep_filters_sorting_search_and_selection(): void
    {
        $first = $this->creator(['public_name' => 'Matching Alpha', 'followers' => 30000, 'niches' => ['Casino']]);
        $second = $this->creator(['public_name' => 'Matching Beta', 'followers' => 60000, 'niches' => ['Casino']]);
        $excluded = $this->creator(['public_name' => 'Other', 'niches' => ['Gaming']]);
        $this->staff();
        foreach ([ManageCreators::class, ManageInfluencers::class] as $page) {
            if ($page === ManageInfluencers::class) {
                $first->update(['creator_type' => 'both']);
                $second->update(['creator_type' => 'both']);
            }
            $directory = Livewire::test($page)->filterTable('niche', 'Casino')->searchTable('Matching')
                ->sortTable('followers', 'asc')->selectTableRecords([$first->id]);
            $directory->call('setDirectoryView', 'cards')->assertSet('directoryView', 'cards')
                ->assertSee('data-directory-profile="'.$first->id.'"', false)
                ->assertCanSeeTableRecords([$first, $second], inOrder: true)->assertCanNotSeeTableRecords([$excluded]);
            $this->assertSame([(string) $first->id], array_map('strval', $directory->get('selectedTableRecords')));
            $directory->call('setDirectoryView', 'list')->assertSet('directoryView', 'list')
                ->assertCanSeeTableRecords([$first, $second], inOrder: true)->assertCanNotSeeTableRecords([$excluded]);
        }
    }

    public function test_invalid_breakdowns_cannot_overwrite_existing_profile_data(): void
    {
        $profile = $this->creator();
        foreach ([
            ['platform_followers' => ['Twitch' => -1]], ['platform_followers' => ['Unapproved platform' => 10]],
            ['platform_followers' => ['Kick' => 1.5]], ['platform_followers' => ['Twitch' => 2147483648]],
            ['languages' => ['English', 'english']], ['niches' => ['PRIVATE_EXTRA_FIELD']],
            ['promotion_markets' => ['Canada', 'canada']], ['languages' => 'not an array'],
        ] as $values) {
            try { $profile->fresh()->update($values); $this->fail('Invalid directory data was accepted.'); }
            catch (ValidationException $exception) { $this->assertNotEmpty($exception->errors()); }
            $this->assertSame(48000, $profile->fresh()->followers);
            $this->assertNull($profile->fresh()->platform_followers);
        }
    }

    public function test_older_profile_edits_do_not_leave_a_stale_language_or_follower_breakdown(): void
    {
        $profile = $this->creator(['languages' => ['English', 'Spanish'], 'platform_followers' => ['Twitch' => 30000, 'Kick' => 10000]]);
        $profile->update(['language' => 'German', 'followers' => 55000]);
        $this->assertNull($profile->languages);
        $this->assertNull($profile->platform_followers);
        $this->assertSame(['German'], $profile->directoryLanguages());
        $this->assertSame(55000, $profile->followers);
    }

    public function test_staff_only_directories_and_private_metadata_never_appear_on_the_public_site(): void
    {
        $profile = $this->creator(['public_name' => 'PRIVATE_DIRECTORY_NAME_773', 'languages' => ['PRIVATE_DIRECTORY_LANGUAGE_773'], 'promotion_markets' => ['PRIVATE_DIRECTORY_MARKET_773']]);
        foreach (['business', 'agency', 'creator'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/admin/creator-profiles')->assertForbidden();
            $this->get('/admin/influencer-profiles')->assertForbidden();
        }
        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee($profile->public_name)->assertDontSee('PRIVATE_DIRECTORY_LANGUAGE_773')->assertDontSee('PRIVATE_DIRECTORY_MARKET_773');
        $this->staff();
        $this->get('/admin/creator-profiles')->assertOk()->assertSee($profile->public_name);
    }
}
