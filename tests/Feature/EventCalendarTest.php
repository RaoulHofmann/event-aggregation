<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventTemplate;
use App\Models\FieldTemplate;
use App\Models\User;
use App\Services\EventOccurrences;
use App\Services\ProvisionTeam;
use App\Traits\SchemaManagement;
use Carbon\CarbonImmutable as Date;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class EventCalendarTest extends TestCase
{
    use RefreshDatabase, SchemaManagement;

    private function workspace(): User
    {
        $user = User::factory()->create();
        $team = app(ProvisionTeam::class)->create($user, 'Calendar', true);
        $this->setSchema($team->schema_name);
        $this->actingAs($user);

        return $user;
    }

    private function series(array $overrides = []): Event
    {
        $event = Event::create(['event_data' => []])->forceFill(array_replace([
            'title' => 'Weekly class', 'source' => 'eventnest', 'timezone' => 'America/New_York',
            'starts_at' => Date::parse('2027-03-07 10:00', 'America/New_York')->utc(),
            'ends_at' => Date::parse('2027-03-07 11:00', 'America/New_York')->utc(),
            'recurrence' => ['frequency' => 'weekly', 'interval' => 1, 'weekdays' => [7], 'count' => 3],
        ], $overrides));
        $event->save();

        return $event;
    }

    public function test_weekly_series_preserves_wall_clock_across_dst_and_stable_ids(): void
    {
        $this->workspace();
        $event = $this->series();
        $items = app(EventOccurrences::class)->forEvent($event, Date::parse('2027-03-01'), Date::parse('2027-04-01'));
        $this->assertCount(3, $items);
        $this->assertSame('2027-03-07T15:00:00+00:00', $items[0]['starts_at']);
        $this->assertSame('2027-03-14T14:00:00+00:00', $items[1]['starts_at']);
        $this->assertSame($event->id.'@2027-03-14', $items[1]['id']);
    }

    public function test_month_end_and_leap_day_skip_invalid_dates(): void
    {
        $this->workspace();
        $service = app(EventOccurrences::class);
        $event = $this->series(['starts_at' => Date::parse('2028-01-31T10:00Z'), 'ends_at' => Date::parse('2028-01-31T11:00Z'), 'timezone' => 'UTC', 'recurrence' => ['frequency' => 'monthly', 'interval' => 1, 'count' => 3]]);
        $items = $service->forEvent($event, Date::parse('2028-01-01'), Date::parse('2028-07-01'));
        $this->assertSame(['2028-01-31', '2028-03-31', '2028-05-31'], array_column($items, 'occurrence_date'));
        $event->forceFill(['starts_at' => Date::parse('2028-02-29T10:00Z'), 'ends_at' => Date::parse('2028-02-29T11:00Z'), 'recurrence' => ['frequency' => 'yearly', 'interval' => 1, 'count' => 2]]);
        $this->assertSame(['2028-02-29', '2032-02-29'], array_column($service->forEvent($event, Date::parse('2028-01-01'), Date::parse('2033-01-01')), 'occurrence_date'));
    }

    public function test_moved_occurrences_enter_new_window_and_skips_do_not_shift_count(): void
    {
        $this->workspace();
        $event = $this->series();
        DB::table('event_exceptions')->insert([
            ['event_id' => $event->id, 'occurrence_date' => '2027-03-07', 'cancelled' => false, 'starts_at' => '2027-05-01 14:00:00+00', 'ends_at' => '2027-05-01 15:00:00+00'],
            ['event_id' => $event->id, 'occurrence_date' => '2027-03-14', 'cancelled' => true, 'starts_at' => null, 'ends_at' => null],
        ]);
        $service = app(EventOccurrences::class);
        $this->assertCount(1, $service->window(Date::parse('2027-05-01'), Date::parse('2027-05-02')));
        $this->assertSame(['2027-03-21'], array_column($service->forEvent($event, Date::parse('2027-03-01'), Date::parse('2027-04-01')), 'occurrence_date'));
    }

    public function test_basic_event_needs_no_template_and_published_events_need_schedule(): void
    {
        $this->workspace();
        DB::select("SELECT set_config('search_path','public',false)");
        $this->post('/events', ['title' => 'Basic draft', 'event_data' => [], 'status' => 'draft'])->assertRedirect();
        $this->postJson('/events', ['title' => 'Incomplete', 'event_data' => [], 'status' => 'published'])->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->getJson('/api/v1/events?status=draft')->assertOk()->assertJsonPath('data.0.title', 'Basic draft')->assertJsonPath('data.0.template.id', null);
    }

    public function test_event_list_defaults_to_published_events_soonest_first(): void
    {
        $this->workspace();
        $later = $this->series(['title' => 'Later', 'status' => 'published', 'recurrence' => null, 'starts_at' => Date::parse('2027-05-01T10:00Z'), 'ends_at' => Date::parse('2027-05-01T11:00Z')]);
        $sooner = $this->series(['title' => 'Sooner', 'status' => 'published', 'recurrence' => null, 'starts_at' => Date::parse('2027-04-01T10:00Z'), 'ends_at' => Date::parse('2027-04-01T11:00Z')]);
        $draft = $this->series(['title' => 'Draft', 'status' => 'draft', 'recurrence' => null, 'starts_at' => Date::parse('2027-03-01T10:00Z'), 'ends_at' => Date::parse('2027-03-01T11:00Z')]);
        $cancelled = $this->series(['title' => 'Cancelled', 'status' => 'cancelled', 'recurrence' => null, 'starts_at' => Date::parse('2027-02-01T10:00Z'), 'ends_at' => Date::parse('2027-02-01T11:00Z')]);
        $unscheduled = $this->series(['title' => 'Unscheduled', 'status' => 'draft', 'recurrence' => null, 'starts_at' => null, 'ends_at' => null]);

        $ids = fn (string $query) => array_column($this->getJson('/api/v1/events'.$query)->assertOk()->json('data'), 'id');

        $this->assertSame([$sooner->id, $later->id], $ids(''));
        $this->assertSame([$draft->id, $unscheduled->id], $ids('?status=draft'));
        $this->assertSame([$cancelled->id], $ids('?status=cancelled'));
        $this->assertSame([$cancelled->id, $draft->id, $sooner->id, $later->id, $unscheduled->id], $ids('?status=all'));
        $this->assertSame([$later->id, $sooner->id, $draft->id, $cancelled->id, $unscheduled->id], $ids('?status=all&sort=-starts_at'));
        $this->assertSame([$unscheduled->id, $cancelled->id, $draft->id, $sooner->id, $later->id], $ids('?status=all&sort=-id'));
        $this->assertSame([$sooner->id], $ids('?per_page=1'));
        $this->getJson('/api/v1/events?status=archived')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/api/v1/events?sort=title')->assertUnprocessable()->assertJsonValidationErrors('sort');
    }

    public function test_occurrence_api_bounds_isolation_and_soft_deletes(): void
    {
        $user = $this->workspace();
        $event = $this->series();
        DB::select("SELECT set_config('search_path','public',false)");
        $this->getJson('/api/v1/occurrences?from=2027-03-01&to=2027-04-01')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/occurrences?from=2027-01-01&to=2028-01-01')->assertUnprocessable();
        $originalTeam = $user->currentTeam;
        app(ProvisionTeam::class)->create($user, 'Other', false);
        $this->getJson('/api/v1/occurrences?from=2027-03-01&to=2027-04-01')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/events/'.$event->id)->assertNotFound();
        $user->switchTeam($originalTeam);
        $this->delete('/events/'.$event->id)->assertRedirect();
        $this->getJson('/api/v1/occurrences?from=2027-03-01&to=2027-04-01')->assertJsonCount(0, 'data');
    }

    public function test_occurrence_api_defaults_its_window_and_reads_unencoded_offsets(): void
    {
        $this->workspace();
        $this->travelTo(Date::parse('2027-03-05T12:00:00Z'));
        $this->series();
        DB::select("SELECT set_config('search_path','public',false)");
        $this->getJson('/api/v1/occurrences')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/occurrences?from=2027-03-10')->assertOk()->assertJsonCount(2, 'data');
        // "+" in an unencoded query string arrives as a space.
        $this->getJson('/api/v1/occurrences?from=2027-03-10T00:00:00+08:00&to=2027-04-01T00:00:00+08:00')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/occurrences?from=2027-03-10T00:00:00%2B08:00&to=2027-04-01T00:00:00%2B08:00')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/occurrences?from=2027-03-10&to=2027-03-10')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->getJson('/api/v1/occurrences?from=soon')->assertUnprocessable()->assertJsonValidationErrors('from');
    }

    public function test_events_api_groups_a_native_series_with_its_occurrences(): void
    {
        $this->workspace();
        $series = $this->series(['status' => 'published']);
        $single = $this->series(['title' => 'Launch', 'status' => 'published', 'recurrence' => null, 'starts_at' => Date::parse('2027-03-10T09:00Z'), 'ends_at' => Date::parse('2027-03-10T10:00Z')]);
        $this->series(['title' => 'Draft series', 'status' => 'draft']);
        DB::table('event_exceptions')->insert(['event_id' => $series->id, 'occurrence_date' => '2027-03-14', 'cancelled' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::select("SELECT set_config('search_path','public',false)");

        $this->getJson('/api/v1/events?group=series')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.series_id', 'event:'.$series->id)
            ->assertJsonPath('data.0.recurring', true)
            ->assertJsonPath('data.0.event.recurrence.frequency', 'weekly')
            ->assertJsonPath('data.0.occurrence_count', 2)
            ->assertJsonPath('data.0.occurrences.0.id', $series->id.'@2027-03-07')
            ->assertJsonPath('data.0.occurrences.1.id', $series->id.'@2027-03-21')
            ->assertJsonPath('data.1.series_id', 'event:'.$single->id)
            ->assertJsonPath('data.1.recurring', false)
            ->assertJsonPath('data.1.occurrences.0.starts_at', '2027-03-10T09:00:00+00:00');
        // A series that started earlier still matches while it has later dates.
        $this->getJson('/api/v1/events?group=series&starts_after=2027-03-15T00:00:00Z')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.series_id', 'event:'.$series->id)
            ->assertJsonPath('data.0.occurrences.0.id', $series->id.'@2027-03-21');
        $this->getJson('/api/v1/events?group=series&sort=-starts_at&per_page=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.series_id', 'event:'.$single->id);
        $this->getJson('/api/v1/events?group=series&status=all')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_exception_validation_and_imported_events_are_protected(): void
    {
        $this->workspace();
        $event = $this->series();
        DB::select("SELECT set_config('search_path','public',false)");
        $this->postJson('/events/'.$event->id.'/exceptions', ['occurrence_date' => '2027-03-08', 'cancelled' => true])->assertUnprocessable();
        $this->post('/events/'.$event->id.'/exceptions', ['occurrence_date' => '2027-03-14', 'cancelled' => true])->assertRedirect();
        $this->getJson('/api/v1/occurrences?from=2027-03-01&to=2027-04-01')->assertJsonCount(2, 'data');
        $this->setSchema(auth()->user()->currentTeam->schema_name);
        $event->forceFill(['source' => 'humanitix', 'recurrence' => null])->save();
        DB::select("SELECT set_config('search_path','public',false)");
        $this->postJson('/events/'.$event->id.'/exceptions', ['occurrence_date' => '2027-03-21', 'cancelled' => true])->assertForbidden();
    }

    public function test_all_day_and_overlap_end_boundaries(): void
    {
        $this->workspace();
        $event = $this->series(['starts_at' => Date::parse('2027-03-13 00:00', 'America/New_York')->utc(), 'ends_at' => Date::parse('2027-03-15 00:00', 'America/New_York')->utc(), 'all_day' => true, 'recurrence' => ['frequency' => 'weekly', 'weekdays' => [6], 'interval' => 1, 'count' => 2]]);
        $items = app(EventOccurrences::class)->forEvent($event, Date::parse('2027-03-01'), Date::parse('2027-04-01'));
        $this->assertSame('2027-03-22', $items[1]['end_date']);
        $this->assertCount(0, app(EventOccurrences::class)->forEvent($event, Date::parse('2027-03-22 00:00', 'America/New_York'), Date::parse('2027-03-23 00:00', 'America/New_York')));
    }

    public function test_repeat_until_monthly_weekday_and_interval(): void
    {
        $this->workspace();
        $event = $this->series(['starts_at' => Date::parse('2027-01-12T10:00Z'), 'ends_at' => Date::parse('2027-01-12T11:00Z'), 'timezone' => 'UTC', 'recurrence' => ['frequency' => 'monthly', 'monthly_mode' => 'weekday', 'interval' => 2, 'count' => 20, 'until' => '2027-05-11']]);
        $items = app(EventOccurrences::class)->forEvent($event, Date::parse('2027-01-01'), Date::parse('2028-01-01'));
        $this->assertSame(['2027-01-12', '2027-03-09', '2027-05-11'], array_column($items, 'occurrence_date'));
    }

    public function test_repeat_preview_and_invalid_rules(): void
    {
        $this->workspace();
        DB::select("SELECT set_config('search_path','public',false)");
        $data = ['title' => 'Preview', 'event_data' => [], 'starts_at' => '2027-03-07T10:00', 'ends_at' => '2027-03-07T11:00', 'timezone' => 'America/New_York', 'recurrence' => ['frequency' => 'daily', 'interval' => 2, 'count' => 3]];
        $this->postJson('/events/preview', $data)->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.2.occurrence_date', '2027-03-11');
        $this->getJson('/api/v1/events')->assertJsonPath('meta.total', 0);
        $data['recurrence']['interval'] = 0;
        $this->postJson('/events', $data)->assertUnprocessable()->assertJsonValidationErrors('recurrence.interval');
        $data['recurrence'] = ['frequency' => 'weekly', 'interval' => 1, 'count' => 3, 'weekdays' => []];
        $this->postJson('/events', $data)->assertUnprocessable()->assertJsonValidationErrors('recurrence.weekdays');
    }

    public function test_series_schedule_cannot_detach_existing_exceptions(): void
    {
        $user = $this->workspace();
        $event = $this->series();
        DB::table('event_exceptions')->insert(['event_id' => $event->id, 'occurrence_date' => '2027-03-14', 'cancelled' => true]);
        DB::select("SELECT set_config('search_path','public',false)");
        $data = ['title' => 'Changed', 'event_data' => [], 'starts_at' => '2027-03-07T12:00', 'ends_at' => '2027-03-07T13:00', 'timezone' => 'America/New_York', 'recurrence' => $event->recurrence];
        $this->putJson('/events/'.$event->id, $data)->assertUnprocessable()->assertJsonValidationErrors('recurrence');
        $this->getJson('/api/v1/occurrences?from=2027-03-01&to=2027-04-01')->assertJsonCount(2, 'data');
    }

    public function test_basic_templates_and_legacy_dates_remain_safe(): void
    {
        $user = $this->workspace();
        DB::select("SELECT set_config('search_path','public',false)");
        $this->post('/event-templates', ['name' => 'Workshop', 'fields' => [], 'layout' => [[], []]])->assertRedirect();
        $this->setSchema($user->currentTeam->schema_name);
        $field = FieldTemplate::create(['label' => 'Legacy start', 'field_id' => 'start_date', 'type' => 'datetime', 'required' => false]);
        $template = EventTemplate::create(['name' => 'Legacy', 'fields' => [$field->id], 'layout' => [[$field->id], []]]);
        $event = Event::create(['template_id' => $template->id, 'event_data' => ['start_date' => '2026-01-01T10:00']]);
        DB::select("SELECT set_config('search_path','public',false)");
        $this->put('/events/'.$event->id, ['title' => 'Still undated', 'template_id' => $template->id, 'event_data' => $event->event_data, 'starts_at' => null])->assertRedirect();
        $this->getJson('/events/'.$event->id)->assertJsonPath('event_data.start_date', '2026-01-01T10:00')->assertJsonPath('starts_at', null);
        $this->postJson('/events', ['title' => 'DST gap', 'event_data' => [], 'starts_at' => '2027-03-14T02:30', 'timezone' => 'America/New_York'])->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->postJson('/event-templates', ['name' => 'Invalid layout', 'fields' => [$field->id], 'layout' => [[], []]])->assertUnprocessable()->assertJsonValidationErrors('layout');
    }

    public function test_schedule_preview_does_not_require_unfinished_custom_answers(): void
    {
        $this->workspace();
        $field = FieldTemplate::create(['label' => 'Audience', 'field_id' => 'audience', 'type' => 'text', 'required' => true]);
        $template = EventTemplate::create(['name' => 'Workshop', 'fields' => [$field->id], 'layout' => [[$field->id], []]]);
        DB::select("SELECT set_config('search_path','public',false)");
        $payload = ['title' => 'Preview only', 'template_id' => $template->id, 'event_data' => [], 'starts_at' => '2026-11-21T10:00', 'ends_at' => '2026-11-21T12:00', 'timezone' => 'Australia/Perth', 'recurrence' => ['frequency' => 'weekly', 'weekdays' => [6], 'interval' => 1, 'count' => 3]];
        $this->postJson('/events/preview', $payload)->assertOk()->assertJsonCount(3, 'data');
        $this->postJson('/events', $payload)->assertUnprocessable()->assertJsonValidationErrors('event_data.audience');
        $this->getJson('/api/v1/events')->assertJsonPath('meta.total', 0);
    }

    public function test_events_page_opens_a_linked_event_from_the_dashboard(): void
    {
        $this->workspace();
        $series = $this->series();
        $undated = Event::create(['event_data' => []])->forceFill(['title' => 'Someday', 'source' => 'google_calendar', 'status' => 'draft']);
        $undated->save();

        $this->get('/events?event='.$series->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('focusEvent.event_id', $series->id)
            ->where('focusEvent.occurrence_date', '2027-03-07')
            ->where('focusEvent.recurring', true)
            ->etc());
        $this->get('/events?event='.$undated->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('focusEvent.event_id', $undated->id)
            ->where('focusEvent.starts_at', null)
            ->etc());
        $this->get('/events?event=999999')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('focusEvent', null)->etc());
        $this->get('/events')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('focusEvent', null)->etc());
    }
}
