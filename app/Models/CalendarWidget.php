<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarWidget extends Model
{
    public const THEMES = [
        'paper' => 'Warm paper',
        'sage' => 'Soft sage',
        'lilac' => 'Lilac',
        'ink' => 'Midnight',
    ];

    public const LAYOUTS = [
        'agenda' => 'Upcoming list',
        'month' => 'Month calendar',
    ];

    /** How many months ahead a month calendar can be browsed. */
    public const MONTHS_AHEAD = 11;

    public const APPEARANCE = [
        'layout' => 'agenda',
        'theme' => 'paper',
        'brand' => null,
        'compact' => false,
        'show_description' => false,
        'show_credit' => true,
    ];

    protected $table = 'public.calendar_widgets';

    protected function casts(): array
    {
        return ['appearance' => 'array'];
    }

    public function appearanceSettings(): array
    {
        $appearance = ($this->appearance ?? []) + self::APPEARANCE;
        if (! isset(self::LAYOUTS[$appearance['layout']])) {
            $appearance['layout'] = 'agenda';
        }

        return $appearance;
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }
}
