<?php

namespace App\Integrations;

use App\Integrations\Inbound\SourceTemplates;
use App\Models\Event;
use App\Models\EventTemplate;
use App\Models\FieldTemplate;
use App\Models\ProviderConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SyncHumanitix
{
    public function __construct(private HumanitixClient $client) {}

    public function sync(ProviderConnection $connection): int
    {
        $count = 0;
        foreach ($this->client->events($connection->credentials['api_key']) as $remote) {
            DB::transaction(function () use ($connection, $remote) {
                $active = ProviderConnection::whereKey($connection->id)->lockForUpdate()->firstOrFail();
                if ($active->status === 'disconnected') {
                    throw new HumanitixSyncException('This connection was disconnected.');
                }
                if (! $active->template_id) {
                    // Connections saved before starter templates were automatic get one on their next sync.
                    app(SourceTemplates::class)->assign($active);
                    $active->save();
                }
                $template = EventTemplate::findOrFail($active->template_id);
                $data = ['title' => $remote['name'], 'description' => strip_tags($remote['description'] ?? ''), 'starts_at' => $remote['startDate'] ?? null, 'ends_at' => $remote['endDate'] ?? null, 'timezone' => $remote['timezone'] ?? null, 'location' => $remote['eventLocation']['venueName'] ?? $remote['eventLocation']['address'] ?? $remote['eventLocation']['onlineUrl'] ?? null, 'status' => ($remote['published'] ?? false) ? 'published' : 'draft'];
                $url = isset($remote['url']) && filter_var($remote['url'], FILTER_VALIDATE_URL) && str_starts_with($remote['url'], 'https://') ? $remote['url'] : null;
                $sourceValues = $data + ['source_url' => $url, 'venue_name' => $remote['eventLocation']['venueName'] ?? null, 'address' => $remote['eventLocation']['address'] ?? null];
                $event = Event::withTrashed()->firstOrNew(['provider_connection_id' => $connection->id, 'external_id' => $remote['_id']]);
                if ($event->exists && $event->trashed()) {
                    return;
                }
                $mapped = [];
                $warnings = [];
                foreach (FieldTemplate::whereIn('id', $template->fields ?? [])->get() as $field) {
                    $source = ($active->field_mapping ?? [])[$field->field_id] ?? null;
                    $value = $source ? ($sourceValues[$source] ?? null) : null;
                    $type = match ($field->type) {
                        'number' => 'integer', 'decimal' => 'numeric', 'boolean' => 'boolean', 'date', 'datetime' => 'date', 'email' => 'email', 'url', 'image' => 'url', default => 'string',
                    };
                    $rules = [$field->required ? 'required' : 'nullable', $type];
                    if ($field->type === 'select') {
                        $rules[] = Rule::in($field->options ?? []);
                    }
                    if (Validator::make(['value' => $value], ['value' => $rules])->fails()) {
                        $warnings[] = 'Complete or correct '.$field->label.' in EventJunction.';
                        $value = null;
                    }
                    $mapped[$field->field_id] = $value;
                }
                $overrides = $event->local_overrides ?? [];
                $updates = $data + ['template_id' => $template->id, 'event_data' => $mapped];
                foreach ($overrides as $key) {
                    unset($updates[$key]);
                }
                $event->forceFill($updates + ['source_snapshot' => $data + ['mapping_warnings' => $warnings], 'source' => 'humanitix', 'provider_connection_id' => $connection->id, 'external_id' => $remote['_id'], 'source_url' => $url, 'synced_at' => now()])->save();
            });
            $count++;
        }

        return $count;
    }
}
