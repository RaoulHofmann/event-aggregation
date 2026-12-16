<?php

namespace App\Integrations\Inbound;

use App\Models\EventTemplate;
use App\Models\FieldTemplate;
use App\Models\ProviderConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Starter event templates for integrations. Every connected source gets an
 * editable workspace template whose custom fields are filled from values the
 * source provides beyond the built-in title, dates, location and description.
 */
class SourceTemplates
{
    public const PROVIDER_NAMES = [
        'google_calendar' => 'Google Calendar',
        'humanitix' => 'Humanitix',
        'ics' => 'Calendar feed',
        'eventbrite' => 'Eventbrite',
        'wordpress' => 'WordPress',
    ];

    public const DEFINITIONS = [
        'google_calendar' => [
            'source_url' => ['label' => 'Google Calendar link', 'type' => 'url'],
            'calendar' => ['label' => 'Calendar', 'type' => 'text'],
        ],
        'humanitix' => [
            'source_url' => ['label' => 'Ticket link', 'type' => 'url'],
            'venue_name' => ['label' => 'Venue name', 'type' => 'text'],
            'address' => ['label' => 'Address', 'type' => 'text'],
        ],
        'ics' => [
            'source_url' => ['label' => 'Event link', 'type' => 'url'],
            'calendar' => ['label' => 'Calendar', 'type' => 'text'],
        ],
        'eventbrite' => [
            'source_url' => ['label' => 'Ticket link', 'type' => 'url'],
            'venue_name' => ['label' => 'Venue name', 'type' => 'text'],
            'capacity' => ['label' => 'Capacity', 'type' => 'number'],
        ],
        'wordpress' => [
            'source_url' => ['label' => 'Listing link', 'type' => 'url'],
            'organiser' => ['label' => 'Organiser', 'type' => 'text'],
            'categories' => ['label' => 'Categories', 'type' => 'text'],
        ],
    ];

    /** Source keys a template field may be mapped to for this provider. */
    public static function sources(string $provider): array
    {
        return [...InboundSources::MAPPING, ...array_keys(self::DEFINITIONS[$provider] ?? [])];
    }

    /**
     * Point a connection at its starter template, creating the template the first
     * time. Call inside a transaction holding a lock on the connection row; the
     * caller saves the connection.
     */
    public function assign(ProviderConnection $connection, ?string $name = null): void
    {
        $settings = $connection->settings ?? [];
        $starterId = $settings['starter_template_id'] ?? null;
        $mapping = $settings['starter_template_mapping'] ?? [];
        if (! $starterId || ! EventTemplate::whereKey($starterId)->exists()) {
            [$starterId, $mapping] = $this->create($connection->provider, $name ?? $connection->name ?? self::PROVIDER_NAMES[$connection->provider]);
        } elseif ($connection->template_id === $starterId) {
            $mapping = $connection->field_mapping ?? $mapping;
        }
        $connection->fill([
            'template_id' => $starterId,
            'field_mapping' => $mapping,
            'settings' => array_replace($settings, ['starter_template_id' => $starterId, 'starter_template_mapping' => $mapping]),
        ]);
    }

    /** Called inside the connection save transaction. */
    public function create(string $provider, string $connectionName): array
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtext(current_schema()), hashtext('inbound_source_templates'))");

        $providerName = self::PROVIDER_NAMES[$provider];
        $base = in_array($connectionName, [$providerName, 'My '.$providerName.' account'], true) ? $providerName.' events' : $providerName.' · '.Str::limit($connectionName, 150);
        $name = $base;
        $suffix = 2;
        while (EventTemplate::withTrashed()->where('name', $name)->exists()) {
            $name = $base.' ('.$suffix++.')';
        }

        $ids = [];
        $mapping = [];
        foreach (self::DEFINITIONS[$provider] as $source => $definition) {
            $field = FieldTemplate::create([
                'label' => $definition['label'].' · '.$name,
                'field_id' => $provider.'_'.$source.'_'.Str::ulid(),
                'type' => $definition['type'],
                'required' => false,
            ]);
            $ids[] = $field->id;
            $mapping[$field->field_id] = $source;
        }

        $template = EventTemplate::create([
            'name' => $name,
            'description' => 'Starter fields for events imported from '.$providerName.'. Edit it like any other template.',
            'source' => 'eventnest',
            'fields' => $ids,
            'layout' => array_chunk($ids, 2),
        ]);

        return [$template->id, $mapping];
    }
}
