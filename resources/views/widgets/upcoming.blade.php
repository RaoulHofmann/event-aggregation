<!DOCTYPE html>
<html lang="en" class="theme-{{ $appearance['theme'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $detail ? $detail['title'].' · '.$title : $title }}</title>
    <link rel="stylesheet" href="/embed-agenda.css?v=4">
</head>
<body>
    <main class="agenda{{ $appearance['compact'] ? ' compact' : '' }}{{ $example ? ' example' : '' }}">
        <header class="masthead">
            <div>
                @if ($appearance['brand'])<p class="brand">{{ $appearance['brand'] }}</p>@endif
                @if ($detail)<p class="agenda-name">{{ $title }}</p>@else<h1>{{ $title }}</h1>@endif
            </div>
            @if ($example)<span>Example calendar</span>@endif
        </header>
        @if ($showBack)<a class="back" href="{{ $back }}"><span aria-hidden="true">←</span> Back to events</a>@endif
        @if ($detail)
            <article class="detail">
                <div class="detail-content">
                    <h1>{{ $detail['title'] }}</h1>
                    <dl class="event-facts">
                        <div>
                            <dt>When</dt>
                            <dd><time datetime="{{ $detail['starts'] }}">{{ $detail['date'] }}<span>{{ $detail['time'] }}</span></time></dd>
                        </div>
                        @if ($detail['location'])
                            <div><dt>Where</dt><dd>{{ $detail['location'] }}</dd></div>
                        @endif
                    </dl>
                </div>
                @if ($detail['cover'] || $detail['description'])
                    <div class="detail-story">
                        @if ($detail['cover'])<img class="cover" src="{{ $detail['cover'] }}" alt="">@endif
                        @if ($detail['description'])<p class="description">{{ $detail['description'] }}</p>@endif
                    </div>
                @endif
            </article>
        @elseif ($calendar)
            <section class="month" aria-labelledby="month-label">
                <nav class="month-nav" aria-label="Choose month">
                    @if ($calendar['previous'])<a href="{{ $calendar['previous'] }}" rel="prev" aria-label="Previous month, {{ $calendar['previousLabel'] }}"><span aria-hidden="true">‹</span></a>@else<span class="disabled" aria-hidden="true">‹</span>@endif
                    <h2 id="month-label">{{ $calendar['label'] }}</h2>
                    @if ($calendar['next'])<a href="{{ $calendar['next'] }}" rel="next" aria-label="Next month, {{ $calendar['nextLabel'] }}"><span aria-hidden="true">›</span></a>@else<span class="disabled" aria-hidden="true">›</span>@endif
                </nav>
                <div class="weekdays" aria-hidden="true">
                    @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)<span>{{ $weekday }}</span>@endforeach
                </div>
                <ol class="month-grid">
                    @foreach ($calendar['weeks'] as $week)
                        @foreach ($week as $day)
                            <li class="day{{ $day['outside'] ? ' outside' : '' }}{{ $day['today'] ? ' today' : '' }}{{ $day['items'] ? ' busy' : '' }}"@if ($day['outside']) aria-hidden="true"@endif>
                                <time class="day-number" datetime="{{ $day['date'] }}"><span class="day-label">{{ $day['label'] }}</span><span class="day-short" aria-hidden="true">{{ $day['day'] }}</span></time>
                                @if ($day['items'])
                                    <ul>
                                        @foreach ($day['items'] as $item)
                                            <li><a href="{{ $item['url'] }}"@if ($item['colour']) class="has-colour colour-{{ $item['colour'] }}"@endif><span class="chip-time">{{ $item['short_time'] }}</span> {{ $item['title'] }}</a></li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    @endforeach
                </ol>
                @if ($calendar['empty'])<p class="empty">No events in {{ $calendar['label'] }}.</p>@endif
            </section>
        @elseif ($items)
            <ol>
                @foreach ($items as $item)
                    <li @if ($item['colour']) class="has-colour colour-{{ $item['colour'] }}" @endif>
                        <div class="date" aria-hidden="true"><strong>{{ $item['day'] }}</strong><span>{{ $item['month'] }}</span></div>
                        <div class="event">
                            <h2><a href="{{ $item['url'] }}">{{ $item['title'] }}</a></h2>
                            <time datetime="{{ $item['starts'] }}">{{ $item['date'] }} · {{ $item['time'] }}</time>
                            @if ($item['location'])<p>{{ $item['location'] }}</p>@endif
                        </div>
                        @if ($item['cover'])<img class="thumbnail" src="{{ $item['cover'] }}" alt="" loading="lazy">@endif
                        <span class="next" aria-hidden="true">›</span>
                    </li>
                @endforeach
            </ol>
        @else
            <p class="empty">{{ $message ?? 'No upcoming events.' }}</p>
        @endif
        @if ($appearance['show_credit'])
            <footer><a href="/" target="_blank" rel="noopener noreferrer">EventJunction</a></footer>
        @endif
    </main>
</body>
</html>
