<?php

namespace Tests\Feature;

use App\Models\CalendarWidget;
use App\Models\Event;
use App\Models\ProviderConnection;
use App\Models\User;
use App\Services\ProvisionTeam;
use App\Traits\SchemaManagement;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ConnectionColourTest extends TestCase
{
    use RefreshDatabase, SchemaManagement;

    private function workspace(): array
    {
        $owner = User::factory()->create();
        $team = app(ProvisionTeam::class)->create($owner, 'Colourful workspace', true);

        return [$owner, $team];
    }

    private function connection($team): ProviderConnection
    {
        $this->setSchema($team->schema_name);
        $connection = ProviderConnection::firstOrFail();
        DB::select("SELECT set_config('search_path', 'public', false)");

        return $connection;
    }

    public function test_owners_choose_a_colour_when_connecting_and_editing_humanitix(): void
    {
        [$owner, $team] = $this->workspace();
        Queue::fake();
        $this->actingAs($owner)->post('/integrations', ['name' => 'Tickets', 'api_key' => 'test-key', 'colour' => 'not-a-colour'])
            ->assertSessionHasErrors('colour');
        $this->post('/integrations', ['name' => 'Tickets', 'api_key' => 'test-key', 'colour' => 'rose'])->assertRedirect(route('integrations.index'));
        $connection = $this->connection($team);
        $this->assertSame('rose', $connection->colour);

        $this->get('/integrations')->assertOk()->assertInertia(fn ($page) => $page
            ->where('connections.0.colour', 'rose')
            ->where('colours.rose.hex', '#e11d48'));

        $this->put('/integrations/'.$connection->id, ['name' => 'Tickets'])->assertRedirect();
        $this->assertSame('rose', $this->connection($team)->colour);
        $this->put('/integrations/'.$connection->id, ['name' => 'Tickets', 'colour' => 'sky'])->assertRedirect();
        $this->assertSame('sky', $this->connection($team)->colour);
        $this->put('/integrations/'.$connection->id, ['name' => 'Tickets', 'colour' => null])->assertRedirect();
        $this->assertNull($this->connection($team)->colour);
    }

    public function test_feed_connections_keep_their_colour_when_edited(): void
    {
        [$owner, $team] = $this->workspace();
        Queue::fake();
        Http::preventStrayRequests();
        $this->actingAs($owner)->post('/integrations/imports/ics', ['name' => 'Workshops', 'timezone' => 'UTC', 'feed_url' => 'https://calendar.example.test/feed.ics', 'colour' => 'violet'])
            ->assertRedirect();
        $connection = $this->connection($team);
        $this->assertSame('violet', $connection->colour);

        $this->put('/integrations/imports/'.$connection->id, ['name' => 'Workshops', 'timezone' => 'UTC'])->assertRedirect();
        $this->assertSame('violet', $this->connection($team)->colour);
        $this->put('/integrations/imports/'.$connection->id, ['name' => 'Workshops', 'timezone' => 'UTC', 'colour' => 'amber'])->assertRedirect();
        $this->assertSame('amber', $this->connection($team)->colour);
        $this->put('/integrations/imports/'.$connection->id, ['name' => 'Workshops', 'timezone' => 'UTC', 'colour' => 'pink'])->assertSessionHasErrors('colour');
    }

    public function test_imported_events_show_their_connection_colour_in_the_widget(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19T03:00:00Z'));
        [$owner, $team] = $this->workspace();
        $this->setSchema($team->schema_name);
        $feed = ProviderConnection::create(['provider' => 'ics', 'name' => 'Feed', 'credentials' => [], 'status' => 'connected', 'colour' => 'sky']);
        $plain = ProviderConnection::create(['provider' => 'wordpress', 'name' => 'Blog', 'credentials' => [], 'status' => 'connected']);
        Event::create(['event_data' => []])->forceFill(['title' => 'Feed talk', 'status' => 'published', 'timezone' => 'Australia/Perth', 'starts_at' => '2026-11-25 02:00:00', 'source' => 'ics', 'provider_connection_id' => $feed->id, 'external_id' => 'feed-1'])->save();
        Event::create(['event_data' => []])->forceFill(['title' => 'Blog talk', 'status' => 'published', 'timezone' => 'Australia/Perth', 'starts_at' => '2026-11-26 02:00:00', 'source' => 'wordpress', 'provider_connection_id' => $plain->id, 'external_id' => 'blog-1'])->save();
        DB::statement('SET search_path TO public');

        $this->actingAs($owner)->put('/events/widget', ['title' => 'Talks'])->assertRedirect();
        $url = route('widgets.upcoming.show', CalendarWidget::firstOrFail()->public_id, absolute: false);
        $this->app['auth']->forgetGuards();

        $agenda = $this->get($url)->assertOk()->assertSee('Feed talk')->assertSee('Blog talk')->getContent();
        $this->assertSame(1, substr_count($agenda, 'has-colour colour-sky'));
        $this->assertStringNotContainsString('colour-amber', $agenda);

        $this->actingAs($owner)->put('/events/widget', ['title' => 'Talks', 'appearance' => [
            'layout' => 'month', 'theme' => 'ink', 'brand' => null, 'compact' => false, 'show_description' => false, 'show_credit' => true,
        ]])->assertRedirect();
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertOk()->assertSee('class="has-colour colour-sky"', false);
    }
}
