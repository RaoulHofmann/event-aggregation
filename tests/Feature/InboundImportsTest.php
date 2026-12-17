<?php

namespace Tests\Feature;

use App\Integrations\Inbound\IcalendarEvents;
use App\Integrations\Inbound\ImportException;
use App\Integrations\Inbound\ImportWriter;
use App\Integrations\Inbound\PublicFeedClient;
use App\Integrations\Inbound\TrumbaFeed;
use App\Integrations\Inbound\WordPressEvents;
use App\Jobs\SyncInboundEvents;
use App\Models\Event;
use App\Models\EventTemplate;
use App\Models\FieldTemplate;
use App\Models\ProviderConnection;
use App\Models\User;
use App\Services\ProvisionTeam;
use App\Traits\SchemaManagement;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class InboundImportsTest extends TestCase
{
    use RefreshDatabase, SchemaManagement;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo(CarbonImmutable::parse('2026-11-18T00:00:00Z'));
    }

    private function workspace(): array
    {
        $owner = User::factory()->create();
        $team = app(ProvisionTeam::class)->create($owner, 'Example workspace', true);

        return [$owner, $team];
    }

    private function feed(): string
    {
        return implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//EventJunction//Fixture//EN',
            'BEGIN:VEVENT', 'UID:workshop@example.test', 'DTSTAMP:20261101T000000Z',
            'DTSTART;TZID=Australia/Perth:20261120T100000', 'DTEND;TZID=Australia/Perth:20261120T110000',
            'SUMMARY:Garden workshop', 'RRULE:FREQ=WEEKLY;COUNT=3', 'EXDATE;TZID=Australia/Perth:20261204T100000', 'END:VEVENT',
            'BEGIN:VEVENT', 'UID:workshop@example.test', 'DTSTAMP:20261101T000000Z',
            'RECURRENCE-ID;TZID=Australia/Perth:20261127T100000', 'DTSTART;TZID=Australia/Perth:20261127T120000',
            'DTEND;TZID=Australia/Perth:20261127T130000', 'SUMMARY:Rescheduled workshop', 'END:VEVENT',
            'BEGIN:VEVENT', 'UID:all-day@example.test', 'DTSTAMP:20261101T000000Z',
            'DTSTART;VALUE=DATE:20261122', 'DTEND;VALUE=DATE:20261123', 'SUMMARY:Open day', 'END:VEVENT',
            'END:VCALENDAR', '',
        ]);
    }

    public function test_ics_keeps_all_day_dates_and_expands_series_with_exceptions(): void
    {
        $events = app(IcalendarEvents::class)->read($this->feed(), 'Australia/Perth');
        $this->assertCount(3, $events);
        $byTitle = collect($events)->keyBy(fn ($item) => $item->fields['title']);
        $this->assertSame('2026-11-27T04:00:00+00:00', $byTitle['Rescheduled workshop']->fields['starts_at']);
        $this->assertSame('2026-11-21T16:00:00+00:00', $byTitle['Open day']->fields['starts_at']);
        $this->assertSame('2026-11-22T16:00:00+00:00', $byTitle['Open day']->fields['ends_at']);
        $this->assertTrue($byTitle['Open day']->fields['all_day']);
        $this->assertSame('workshop@example.test', $byTitle['Rescheduled workshop']->metadata['series_uid']);
        $this->assertArrayNotHasKey('series_uid', $byTitle['Open day']->metadata);

        $moved = app(IcalendarEvents::class)->read(str_replace('20261127T120000', '20261127T123000', $this->feed()), 'Australia/Perth');
        $this->assertSame(collect($events)->pluck('key')->all(), collect($moved)->pluck('key')->all());
    }

    public function test_private_and_redirecting_feed_destinations_are_rejected(): void
    {
        $private = new class extends PublicFeedClient
        {
            protected function addresses(string $host): array
            {
                return ['93.184.216.34', '127.0.0.1'];
            }
        };
        Http::fake();
        foreach (['https://internal.test/feed', 'http://public.test/feed', 'https://localhost/feed', 'https://public.test:8443/feed'] as $url) {
            try {
                $private->get($url);
                $this->fail('An unsafe address was accepted.');
            } catch (ImportException) {
                $this->assertTrue(true);
            }
        }
        Http::assertNothingSent();

        $public = new class extends PublicFeedClient
        {
            protected function addresses(string $host): array
            {
                return ['93.184.216.34'];
            }
        };
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['https://public.test/feed?token=fixture' => Http::response('', 302, ['Location' => 'http://127.0.0.1/'])]);
        try {
            $public->get('https://public.test/feed?token=fixture');
            $this->fail('A redirect was accepted.');
        } catch (ImportException) {
            Http::assertSentCount(1);
            Http::assertSent(fn ($request) => $request->url() === 'https://public.test/feed?token=fixture');
        }
    }

    public function test_csv_validates_preview_and_reimport_does_not_overwrite_local_edits(): void
    {
        [$owner, $team] = $this->workspace();
        $csv = fn (string $title) => UploadedFile::fake()->createWithContent('events.csv', "title,starts_at,external_id\n{$title},2026-12-02T10:00,workshop");
        $this->actingAs($owner)->postJson('/integrations/imports/csv/preview', [
            'file' => $csv('Garden workshop'), 'timezone' => 'Australia/Perth',
        ])->assertOk()->assertJsonPath('count', 1)->assertJsonPath('sample.0.starts_at', '2026-12-02T02:00:00+00:00');
        $bad = UploadedFile::fake()->createWithContent('bad.csv', "title,starts_at\nBroken,next Thursday");
        $this->postJson('/integrations/imports/csv/preview', ['file' => $bad, 'timezone' => 'UTC'])
            ->assertOk()->assertJsonPath('count', 0)->assertJsonCount(1, 'errors');
        $this->post('/integrations/imports/csv', ['file' => $csv('Garden workshop'), 'timezone' => 'Australia/Perth'])->assertRedirect();

        $this->setSchema($team->schema_name);
        $event = Event::firstOrFail();
        $event->forceFill(['title' => 'Local title', 'local_overrides' => ['title']])->save();
        DB::select("SELECT set_config('search_path', 'public', false)");
        $this->post('/integrations/imports/csv', ['file' => $csv('Updated upstream'), 'timezone' => 'Australia/Perth'])->assertRedirect();

        $this->getJson('/api/v1/events?source=csv&status=draft')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Local title')->assertJsonPath('data.0.status', 'draft');
        $this->setSchema($team->schema_name);
        $this->assertSame('Updated upstream', $event->fresh()->source_snapshot['title']);
    }

    public function test_website_preview_saves_attributed_draft_with_existing_template_without_fetching_again(): void
    {
        [$owner, $team] = $this->workspace();
        $this->setSchema($team->schema_name);
        $field = FieldTemplate::create(['field_id' => 'original_link', 'label' => 'Original link', 'type' => 'url', 'required' => true]);
        $template = EventTemplate::create(['name' => 'Local listing', 'fields' => [$field->id]]);
        DB::select("SELECT set_config('search_path', 'public', false)");
        $url = 'https://events.example.test/garden-workshop';
        $this->fakeWebsite($url, ['@graph' => [
            ['@type' => 'WebPage'],
            [
                '@type' => ['Thing', 'https://schema.org/EducationEvent'],
                'name' => 'Garden &amp; compost workshop',
                'startDate' => '2026-12-02T10:00:00+08:00',
                'endDate' => '2026-12-02T11:00:00+08:00',
                'location' => ['@type' => 'Place', 'name' => 'Community garden'],
                'description' => 'Full listing copy',
                'image' => 'https://events.example.test/photo.jpg',
                'url' => 'https://somewhere-else.example.test/workshop',
            ],
        ]]);

        $preview = $this->actingAs($owner)->postJson('/integrations/imports/website/preview', [
            'url' => $url, 'timezone' => 'Australia/Perth',
        ])->assertOk()->assertJsonPath('event.title', 'Garden & compost workshop')
            ->assertJsonPath('event.starts_at', '2026-12-02T02:00:00+00:00')
            ->assertJsonPath('event.location', 'Community garden')
            ->assertJsonPath('event.url', $url)
            ->assertJsonPath('event.description', null)
            ->assertJsonMissingPath('event.image')->json('preview');
        $this->setSchema($team->schema_name);
        $this->assertSame(0, Event::count());
        DB::select("SELECT set_config('search_path', 'public', false)");

        $data = ['preview' => $preview, 'template_id' => $template->id, 'field_mapping' => ['original_link' => 'source_url']];
        $this->post('/integrations/imports/website', $data)->assertRedirect(route('integrations.index'));
        $this->postJson('/integrations/imports/website', $data)->assertUnprocessable()
            ->assertJsonValidationErrors('preview');
        $this->getJson('/api/v1/events?source=website&status=draft')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.status', 'draft');
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && $request->url() === $url);
        $this->setSchema($team->schema_name);
        $event = Event::sole();
        $this->assertSame($template->id, $event->template_id);
        $this->assertSame($url, $event->source_url);
        $this->assertSame(['original_link' => $url], $event->event_data);
    }

    public function test_website_import_rejects_multiple_events_and_requires_a_current_workspace_preview(): void
    {
        [$owner, $team] = $this->workspace();
        [$other] = $this->workspace();
        $event = ['@type' => 'Event', 'name' => 'Open day', 'startDate' => '2026-11-22'];
        $url = 'https://events.example.test/open-day';
        $this->fakeWebsite($url, $event);
        $preview = $this->actingAs($owner)->postJson('/integrations/imports/website/preview', [
            'url' => $url, 'timezone' => 'Australia/Perth',
        ])->assertOk()->assertJsonPath('event.all_day', true)
            ->assertJsonPath('event.ends_at', '2026-11-22T16:00:00+00:00')->json('preview');
        $this->actingAs($other)->postJson('/integrations/imports/website', ['preview' => $preview])
            ->assertUnprocessable()->assertJsonValidationErrors('preview');
        $this->actingAs($owner);
        app(ProvisionTeam::class)->create($owner, 'Another workspace');
        $this->postJson('/integrations/imports/website', ['preview' => $preview])
            ->assertUnprocessable()->assertJsonValidationErrors('preview');
        $owner->switchTeam($team);
        $this->actingAs($owner)->postJson('/integrations/imports/website', ['preview' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('preview');
        $this->travel(16)->minutes();
        $this->postJson('/integrations/imports/website', ['preview' => $preview])
            ->assertUnprocessable()->assertJsonValidationErrors('preview');
        $this->postJson('/integrations/imports/website/preview', ['url' => 'https://127.0.0.1/listing', 'timezone' => 'UTC'])
            ->assertUnprocessable()->assertJsonValidationErrors('url');
        $listing = 'https://events.example.test/calendar';
        $this->fakeWebsite($listing, [$event, array_replace($event, ['name' => 'Another event'])]);
        $this->postJson('/integrations/imports/website/preview', ['url' => $listing, 'timezone' => 'UTC'])
            ->assertUnprocessable()->assertJsonPath('errors.url.0', 'This page lists multiple events. Use the link to an individual event.');
    }

    private function fakeWebsite(string $url, array $jsonLd): void
    {
        $this->app->instance(PublicFeedClient::class, new class extends PublicFeedClient
        {
            protected function addresses(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
        Http::fake([$url => Http::response('<!doctype html><script type="application/ld+json">'.json_encode($jsonLd).'</script>')]);
    }

    public function test_owners_create_private_feed_connections_and_members_cannot_read_credentials(): void
    {
        [$owner, $team] = $this->workspace();
        Queue::fake();
        $secretUrl = 'https://calendar.example.test/feed.ics?key=private-token';
        $this->actingAs($owner)->post('/integrations/imports/ics', ['name' => 'Workshops', 'timezone' => 'UTC', 'feed_url' => $secretUrl])->assertRedirect();
        Queue::assertPushedOnce(SyncInboundEvents::class);
        $this->get('/integrations/imports')->assertRedirect(route('integrations.index').'#event-imports');
        $this->get('/integrations')->assertOk()->assertDontSee('private-token')
            ->assertInertia(fn ($page) => $page->component('Integrations/Index')
                ->where('canManage', true)
                ->where('connections.0.provider', 'ics')
                ->has('starterTemplates.wordpress'));
        $this->setSchema($team->schema_name);
        $this->assertStringNotContainsString($secretUrl, DB::table('provider_connections')->value('credentials'));
        DB::select("SELECT set_config('search_path', 'public', false)");

        $member = User::factory()->create();
        $team->users()->attach($member, ['role' => 'editor']);
        $member->switchTeam($team);
        $this->actingAs($member)->get('/integrations/imports')->assertForbidden();
        $this->get('/integrations')->assertOk()->assertInertia(fn ($page) => $page->component('Integrations/Index')
            ->where('canManage', false)
            ->has('connections', 0));
        $this->post('/integrations/imports/ics', ['name' => 'Workshops'])->assertForbidden();
    }

    public function test_published_outlook_calendar_imports_as_a_regular_calendar_feed(): void
    {
        [$owner, $team] = $this->workspace();
        Queue::fake();
        $this->app->instance(PublicFeedClient::class, new class extends PublicFeedClient
        {
            protected function addresses(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
        $url = 'https://outlook.office365.com/owa/calendar/fixture/calendar.ics';
        $feed = implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Microsoft Corporation//Outlook//EN',
            'BEGIN:VEVENT', 'UID:open-day@example.test', 'DTSTAMP:20261101T000000Z',
            'DTSTART;TZID=W. Australia Standard Time:20261203T100000',
            'DTEND;TZID=W. Australia Standard Time:20261203T110000',
            'SUMMARY:Outlook open day', 'END:VEVENT', 'END:VCALENDAR', '',
        ]);
        Http::fake([$url => Http::response($feed, 200, ['Content-Type' => 'text/calendar'])]);

        $this->actingAs($owner)->post('/integrations/imports/ics', [
            'name' => 'Outlook calendar feed', 'timezone' => 'Australia/Perth', 'feed_url' => $url,
        ])->assertRedirect();

        $this->setSchema($team->schema_name);
        $connection = ProviderConnection::firstOrFail();
        $this->assertSame('ics', $connection->provider);
        DB::select("SELECT set_config('search_path', 'public', false)");
        (new SyncInboundEvents($team->id, $connection->id))->handle(app(ImportWriter::class));

        $this->getJson('/api/v1/events?source=ics&status=draft')->assertOk()
            ->assertJsonPath('data.0.title', 'Outlook open day')
            ->assertJsonPath('data.0.starts_at', '2026-12-03T02:00:00+00:00')
            ->assertJsonPath('data.0.status', 'draft');
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === $url && $request->method() === 'GET');
    }

    public function test_trumba_addresses_are_built_from_the_calendar_web_name(): void
    {
        $feed = 'https://www.trumba.com/calendars/sea_campus.ics';
        $this->assertSame($feed, TrumbaFeed::url(' sea_campus '));
        $this->assertSame($feed, TrumbaFeed::url('https://www.trumba.com/calendars/sea_campus'));
        $this->assertSame($feed, TrumbaFeed::url('https://trumba.com/calendars/sea_campus.json'));
        $this->assertSame($feed, TrumbaFeed::url('webcal://www.trumba.com/calendars/sea_campus.ics'));
        $this->assertSame('https://www.trumba.com/calendars/uw.events.ics?filterview=Music', TrumbaFeed::url('http://www.trumba.com/calendars/uw.events.rss?filterview=Music'));

        foreach (['', 'two words', '../secret', 'https://example.org/calendars/sea_campus.ics', 'https://www.trumba.com/eventactions/sea_campus', 'https://user@www.trumba.com/calendars/sea_campus', 'https://www.trumba.com:8443/calendars/sea_campus'] as $input) {
            try {
                TrumbaFeed::url($input);
                $this->fail("Accepted {$input}");
            } catch (ImportException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_trumba_preset_imports_the_calendar_feed_and_keeps_its_name_on_edit(): void
    {
        [$owner, $team] = $this->workspace();
        Queue::fake();
        $this->app->instance(PublicFeedClient::class, new class extends PublicFeedClient
        {
            protected function addresses(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
        $url = 'https://www.trumba.com/calendars/sea_campus.ics';
        $feed = implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Trumba Corporation//Trumba Calendar Services 0.11.0//EN',
            'X-WR-CALNAME:Campus Events',
            'BEGIN:VEVENT', 'UID:http://uid.trumba.com/event/207742942', 'DTSTAMP:20261101T000000Z',
            'DTSTART;TZID=America/Los_Angeles:20261216T193000', 'DTEND;TZID=America/Los_Angeles:20261216T210000',
            'SUMMARY:Faculty concert', 'LOCATION:Meany Hall', 'END:VEVENT', 'END:VCALENDAR', '',
        ]);
        Http::fake([$url => Http::response($feed, 200, ['Content-Type' => 'text/calendar'])]);

        $this->actingAs($owner)->post('/integrations/imports/ics', ['name' => 'Campus', 'timezone' => 'UTC', 'preset' => 'trumba', 'feed_url' => 'https://example.org/feed.ics'])
            ->assertSessionHasErrors('feed_url');
        $this->post('/integrations/imports/ics', ['name' => 'Campus', 'timezone' => 'UTC', 'preset' => 'other', 'feed_url' => $url])
            ->assertSessionHasErrors('preset');
        $this->post('/integrations/imports/ics', ['name' => 'Campus', 'timezone' => 'America/Los_Angeles', 'preset' => 'trumba', 'feed_url' => 'sea_campus'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->setSchema($team->schema_name);
        $connection = ProviderConnection::firstOrFail();
        $this->assertSame('ics', $connection->provider);
        $this->assertSame('trumba', $connection->settings['preset']);
        $this->assertSame($url, $connection->credentials['feed_url']);
        DB::select("SELECT set_config('search_path', 'public', false)");
        (new SyncInboundEvents($team->id, $connection->id))->handle(app(ImportWriter::class));

        $this->getJson('/api/v1/events?source=ics&status=draft')->assertOk()
            ->assertJsonPath('data.0.title', 'Faculty concert')
            ->assertJsonPath('data.0.starts_at', '2026-12-17T03:30:00+00:00');
        Http::assertSent(fn ($request) => $request->url() === $url);

        $this->put("/integrations/imports/{$connection->id}", ['name' => 'Campus events', 'timezone' => 'America/Los_Angeles', 'feed_url' => 'sea_campus'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->put("/integrations/imports/{$connection->id}", ['name' => 'Campus events', 'timezone' => 'America/Los_Angeles', 'feed_url' => 'other_calendar'])
            ->assertSessionHasErrors('feed_url');
        $this->setSchema($team->schema_name);
        $this->assertSame('trumba', $connection->fresh()->settings['preset']);
        DB::select("SELECT set_config('search_path', 'public', false)");
    }

    public function test_wordpress_reads_public_paginated_events_and_preserves_all_day_dates(): void
    {
        $fixture = new class extends PublicFeedClient
        {
            public array $requests = [];

            public function get(string $url, array $query = []): string
            {
                $this->requests[] = [$url, $query['page']];

                return json_encode(['total_pages' => 2, 'events' => [[
                    'id' => $query['page'], 'title' => 'Community &amp; garden',
                    'timezone' => 'Australia/Perth', 'all_day' => true,
                    'start_date' => '2026-11-30 00:00:00', 'end_date' => '2026-11-30 23:59:59',
                    'venue' => ['venue' => 'Community Hall'],
                    'organizer' => [['organizer' => 'Garden Club'], ['organizer' => 'Community Hall']],
                    'categories' => [['name' => 'Outdoors']],
                ]]]);
            }
        };
        $events = (new WordPressEvents($fixture))->read('https://wordpress.example.test/community', 'UTC');
        $this->assertSame([['https://wordpress.example.test/community/wp-json/tribe/events/v1/events', 1], ['https://wordpress.example.test/community/wp-json/tribe/events/v1/events', 2]], $fixture->requests);
        $this->assertSame('Community & garden', $events[0]->fields['title']);
        $this->assertSame('2026-11-30T16:00:00+00:00', $events[0]->fields['ends_at']);
        $this->assertSame(['organiser' => 'Garden Club, Community Hall', 'categories' => 'Outdoors'], $events[0]->metadata);
    }

    public function test_eventbrite_creates_an_editable_template_and_reuses_it_on_refresh(): void
    {
        [$user, $team] = $this->workspace();
        Queue::fake();
        $settings = ['name' => 'Tickets', 'timezone' => 'Australia/Perth', 'organization_id' => '123', 'create_template' => true];
        $this->actingAs($user)->post('/integrations/imports/eventbrite', $settings + ['api_key' => 'eventbrite-fixture'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->setSchema($team->schema_name);
        $connection = ProviderConnection::firstOrFail();
        $template = EventTemplate::findOrFail($connection->template_id);
        $this->assertSame('eventnest', $template->source);
        $this->assertCount(3, $template->fields);
        $mapping = array_flip($connection->field_mapping);
        DB::select("SELECT set_config('search_path', 'public', false)");
        $this->put('/integrations/imports/'.$connection->id, $settings)->assertRedirect()->assertSessionHasNoErrors();
        $this->put('/event-templates/'.$template->id, [
            'name' => 'Editable ticketed events', 'fields' => $template->fields, 'layout' => $template->layout,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $item = [
            'id' => '42', 'name' => ['text' => 'Ticketed workshop'],
            'start' => ['utc' => '2026-12-01T02:00:00Z', 'timezone' => 'Australia/Perth'],
            'url' => 'https://www.eventbrite.com/e/ticketed-workshop',
            'capacity' => 24, 'venue' => ['name' => 'Community Hall'],
        ];
        Http::fake(['https://www.eventbriteapi.com/*' => Http::sequence()
            ->push(['pagination' => ['has_more_items' => true, 'continuation' => 'next'], 'events' => [$item]])
            ->push(['pagination' => ['has_more_items' => false], 'events' => []])
            ->push(['pagination' => ['has_more_items' => false], 'events' => [array_replace($item, ['capacity' => 35])]])
            ->push(['pagination' => ['has_more_items' => false], 'events' => [$item]])]);
        $job = new SyncInboundEvents($team->id, $connection->id);
        $job->handle(app(ImportWriter::class));
        $this->assertSame('public', DB::selectOne('SHOW search_path')->search_path);
        $this->setSchema($team->schema_name);
        $this->assertSame('connected', $connection->fresh()->status);
        $this->assertSame(1, EventTemplate::count());
        $this->assertSame('Editable ticketed events', $template->fresh()->name);
        $event = Event::firstOrFail();
        $this->assertSame($template->id, $event->template_id);
        $this->assertEquals([
            $mapping['source_url'] => $item['url'],
            $mapping['venue_name'] => 'Community Hall',
            $mapping['capacity'] => 24,
        ], $event->event_data);
        $event->forceFill([
            'event_data' => array_replace($event->event_data, [$mapping['capacity'] => 20]),
            'local_overrides' => ['event_data'],
        ])->save();
        $job->handle(app(ImportWriter::class));
        $this->setSchema($team->schema_name);
        $this->assertSame(20, $event->fresh()->event_data[$mapping['capacity']]);
        $this->assertSame(35, $event->fresh()->source_snapshot['capacity']);
        $event->delete();
        $job->handle(app(ImportWriter::class));
        $this->setSchema($team->schema_name);
        $this->assertSame(0, Event::count());
        $this->assertSame(1, Event::withTrashed()->count());
        Http::assertSent(fn ($request) => str_contains($request->url(), '/organizations/123/events/?')
            && ($request['continuation'] ?? '') === 'next' && $request->hasHeader('Authorization', 'Bearer eventbrite-fixture'));
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }

    public function test_scheduled_sources_get_a_starter_template_by_default_and_map_only_their_fields(): void
    {
        [$user, $team] = $this->workspace();
        Queue::fake();
        $form = ['name' => 'Community listings', 'timezone' => 'UTC', 'feed_url' => 'https://wordpress.example.test'];
        $this->actingAs($user)->post('/integrations/imports/wordpress', $form)->assertRedirect()->assertSessionHasNoErrors();
        $this->setSchema($team->schema_name);
        $connection = ProviderConnection::firstOrFail();
        $template = EventTemplate::findOrFail($connection->template_id);
        $this->assertSame('eventnest', $template->source);
        $this->assertSame('WordPress · Community listings', $template->name);
        $this->assertSame($template->id, $connection->settings['starter_template_id']);
        $this->assertEqualsCanonicalizing(['source_url', 'organiser', 'categories'], array_values($connection->field_mapping));
        $this->assertSame(3, FieldTemplate::count());
        $mapping = array_flip($connection->field_mapping);
        DB::select("SELECT set_config('search_path', 'public', false)");
        // Saving again reuses the starter template instead of creating another.
        $this->put('/integrations/imports/'.$connection->id, $form + ['create_template' => true])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->put('/integrations/imports/'.$connection->id, $form)->assertRedirect()->assertSessionHasNoErrors();
        $this->setSchema($team->schema_name);
        $this->assertSame(1, EventTemplate::count());
        $this->assertSame($template->id, $connection->fresh()->template_id);
        DB::select("SELECT set_config('search_path', 'public', false)");
        $this->putJson('/integrations/imports/'.$connection->id, $form + [
            'template_id' => $connection->template_id, 'field_mapping' => [$mapping['organiser'] => 'capacity'],
        ])->assertUnprocessable()->assertJsonValidationErrors('field_mapping.'.$mapping['organiser']);
    }

    public function test_calendar_feed_without_a_template_backfills_one_on_sync(): void
    {
        [$user, $team] = $this->workspace();
        $this->setSchema($team->schema_name);
        $connection = ProviderConnection::create([
            'provider' => 'ics', 'name' => 'Club calendar', 'credentials' => ['feed_url' => 'https://calendar.example.test/club.ics'],
            'settings' => ['revision' => 'fixture', 'timezone' => 'Australia/Perth'], 'status' => 'queued',
        ]);
        $this->assertNull($connection->template_id);
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nX-WR-CALNAME:Club events\r\nBEGIN:VEVENT\r\nUID:club-1\r\nDTSTART:".now()->addWeek()->format('Ymd\\THis\\Z')."\r\nDTEND:".now()->addWeek()->addHour()->format('Ymd\\THis\\Z')."\r\nSUMMARY:Club night\r\nURL:https://club.example.test/night\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $written = app(ImportWriter::class)->write($connection, (new \App\Integrations\Inbound\IcalendarEvents)->read($ics, 'Australia/Perth'));
        $this->assertSame(1, $written);
        $connection->refresh();
        $template = EventTemplate::findOrFail($connection->template_id);
        $this->assertSame('Calendar feed · Club calendar', $template->name);
        $mapping = array_flip($connection->field_mapping);
        $event = Event::firstOrFail();
        $this->assertSame($template->id, $event->template_id);
        $this->assertEquals([$mapping['source_url'] => 'https://club.example.test/night', $mapping['calendar'] => 'Club events'], $event->event_data);
    }

    public function test_events_api_groups_imported_repeats_by_feed_series(): void
    {
        [$owner, $team] = $this->workspace();
        Queue::fake();
        $this->app->instance(PublicFeedClient::class, new class extends PublicFeedClient
        {
            protected function addresses(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
        Http::fake(['https://public.test/feed.ics' => Http::response($this->feed(), 200, ['Content-Type' => 'text/calendar'])]);
        $this->actingAs($owner)->post('/integrations/imports/ics', ['name' => 'Garden', 'timezone' => 'Australia/Perth', 'feed_url' => 'https://public.test/feed.ics'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->setSchema($team->schema_name);
        $connection = ProviderConnection::firstOrFail();
        DB::select("SELECT set_config('search_path', 'public', false)");
        (new SyncInboundEvents($team->id, $connection->id))->handle(app(ImportWriter::class));

        $this->getJson('/api/v1/events?status=draft')->assertOk()->assertJsonCount(3, 'data');
        $grouped = $this->getJson('/api/v1/events?status=draft&group=series')->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.series_id', $connection->id.':workshop@example.test')
            ->assertJsonPath('data.0.recurring', true)
            ->assertJsonPath('data.0.occurrence_count', 2)
            ->assertJsonPath('data.0.event.title', 'Garden workshop')
            ->assertJsonPath('data.0.occurrences.1.title', 'Rescheduled workshop')
            ->assertJsonPath('data.0.occurrences.1.starts_at', '2026-11-27T04:00:00+00:00')
            ->assertJsonPath('data.1.recurring', false)
            ->assertJsonPath('data.1.event.title', 'Open day')
            ->assertJsonPath('data.1.occurrence_count', 1);
        $this->assertSame('event:'.$grouped->json('data.1.event.id'), $grouped->json('data.1.series_id'));
        $this->getJson('/api/v1/events?status=draft&group=series&starts_after=2026-11-25T00:00:00Z')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.occurrence_count', 1)
            ->assertJsonPath('data.0.occurrences.0.title', 'Rescheduled workshop');
        $this->getJson('/api/v1/events?group=series')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/events?group=template')->assertUnprocessable()->assertJsonValidationErrors('group');
    }
}
