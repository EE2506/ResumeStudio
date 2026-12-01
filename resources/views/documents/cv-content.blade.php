@foreach ($cvLayout as ['key' => $group, 'title' => $heading, 'hidden' => $hidden])
    @continue($hidden)
    @if ($group === 'basics')
        <header>
            <h1>{{ $name }}</h1>
            @if ($heading !== 'Personal Information') <h2>{{ $heading }}</h2> @endif
            <p class="contact">
                @if ($basics['location']) <span>{{ $basics['location'] }}</span> @endif
                @if ($basics['email']) <a href="mailto:{{ $basics['email'] }}">{{ $basics['email'] }}</a> @endif
                @if ($phone) <a href="tel:{{ $phone }}">{{ $basics['phone'] }}</a>
                @elseif ($basics['phone']) <span>{{ $basics['phone'] }}</span> @endif
                @foreach ($websites as $index => $website) <a href="{{ $website }}">{{ $basics['website_labels'][$index] !== '' ? $basics['website_labels'][$index] : $website }}</a> @endforeach
            </p>
        </header>
    @elseif ($group === 'profile')
        @if ($summary !== '' || array_filter($cv['profile'], fn ($value) => $value !== ''))
            <h2>{{ $heading }}</h2>
            @if ($summary !== '') <p>{!! nl2br(e($summary)) !!}</p> @endif
            @foreach ($cvFields['profile'] as $key => $field)
                @if (($cv['profile'][$key] ?? '') !== '')
                    <p><strong>{{ $field['label'] }}</strong> {!! nl2br(e($cv['profile'][$key])) !!}</p>
                @endif
            @endforeach
        @endif
    @elseif ($group === 'experience')
        @if ($experience)
            <h2>{{ $heading }}</h2>
            @foreach (\App\Support\CvSections::chronological($experience) as $role)
                @php
                    $period = implode(' – ', array_filter([$role['start_date'], $role['current'] ? 'Present' : $role['end_date']]));
                    $bullets = \App\Models\Document::skillLines($role['achievements']);
                @endphp
                <div class="role-opening">
                    <h3>{{ $role['title'] }} · {{ $role['company'] }}</h3>
                    @if (!empty($role['company_address'])) <p class="period">{{ $role['company_address'] }}</p> @endif
                    @if ($period) <p class="period">{{ $period }}</p> @endif
                    @if ($bullets) <ul><li>{{ $bullets[0] }}</li></ul> @endif
                </div>
                @if (count($bullets) > 1)
                    <ul>@foreach (array_slice($bullets, 1) as $bullet)<li>{{ $bullet }}</li>@endforeach</ul>
                @endif
            @endforeach
        @endif
    @elseif ($group === 'skills')
        @if ($skills)
            <h2>{{ $heading }}</h2>
            <p>{{ implode(' · ', $skills) }}</p>
        @endif
    @elseif ($group === 'custom_sections')
        @if ($sections && $heading !== 'Custom Sections') <h2>{{ $heading }}</h2> @endif
        @foreach ($sections as $section)
            <h2>{{ $section['title'] }}</h2>
            @if ($section['body'] !== '') <p>{!! nl2br(e($section['body'])) !!}</p> @endif
        @endforeach
    @elseif ($cv[$group] ?? [])
        <h2>{{ $heading }}</h2>
        @php($titleKey = $group === 'projects' ? 'name' : 'title')
        @foreach ($sortCvEntries ? \App\Support\CvSections::chronological($cv[$group]) : $cv[$group] as $entry)
            <h3>{{ $entry[$titleKey] }}</h3>
            @foreach ($cvFields[$group] as $key => $field)
                @if ($key !== $titleKey && ($entry[$key] ?? '') !== '')
                    @if ($field['type'] === 'url')
                        @if (\Illuminate\Support\Str::isUrl($entry[$key], ['http', 'https']))
                            <p><a href="{{ $entry[$key] }}">{{ $field['label'] }}</a></p>
                        @endif
                    @else
                        <p><strong>{{ $field['label'] }}</strong> {!! nl2br(e($entry[$key])) !!}</p>
                    @endif
                @endif
            @endforeach
        @endforeach
    @endif
@endforeach
