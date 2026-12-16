<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ProvisionTeam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_users_get_interactive_api_docs_from_the_openapi_spec(): void
    {
        $this->get('/developers/api')->assertRedirect(route('login'));

        $user = User::factory()->create();
        app(ProvisionTeam::class)->create($user, 'Programme');

        $this->actingAs($user)->get('/developers/api')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Developers/ApiDocs')
            ->where('workspaceName', 'Programme')
            ->has('spec.paths./api/v1/events.get')
            ->has('spec.paths./api/v1/occurrences.get')
            ->has('spec.components.schemas.EventWrite')
            ->has('baseUrl'));
    }

    public function test_read_endpoints_accept_the_signed_in_session_so_docs_can_send_requests(): void
    {
        $user = User::factory()->create();
        app(ProvisionTeam::class)->create($user, 'Programme');

        $this->actingAs($user, 'web')->getJson('/api/v1/events')->assertOk()->assertJsonStructure(['data']);
    }
}
