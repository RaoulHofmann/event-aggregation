<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class ProviderConnection extends Model
{
    /**
     * Colours a connection can give its imported events. The keys are stored; the widget
     * stylesheet has a matching class for each key, and the API returns the hex value.
     */
    public const COLOURS = [
        'emerald' => ['label' => 'Green', 'hex' => '#059669'],
        'teal' => ['label' => 'Teal', 'hex' => '#0d9488'],
        'sky' => ['label' => 'Blue', 'hex' => '#0284c7'],
        'indigo' => ['label' => 'Indigo', 'hex' => '#4f46e5'],
        'violet' => ['label' => 'Purple', 'hex' => '#7c3aed'],
        'rose' => ['label' => 'Rose', 'hex' => '#e11d48'],
        'orange' => ['label' => 'Orange', 'hex' => '#ea580c'],
        'amber' => ['label' => 'Amber', 'hex' => '#b45309'],
        'slate' => ['label' => 'Grey', 'hex' => '#475569'],
    ];

    protected $fillable = ['provider', 'name', 'credentials', 'status', 'last_synced_at', 'last_error', 'template_id', 'field_mapping', 'settings', 'colour'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'field_mapping' => 'array', 'credentials' => 'encrypted:array', 'last_synced_at' => 'datetime'];
    }

    public static function colourRules(): array
    {
        return ['nullable', 'string', Rule::in(array_keys(self::COLOURS))];
    }

    /** The palette key for a hex colour returned by EventOccurrences. */
    public static function colourKey(?string $hex): ?string
    {
        foreach (self::COLOURS as $key => $colour) {
            if ($colour['hex'] === $hex) {
                return $key;
            }
        }

        return null;
    }
}
