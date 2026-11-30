<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    @if ($publicView ?? false)
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow, noarchive">
    @endif
    <title>{{ $documentLabel }}</title>
    <style>
        @page { margin: 42pt; }
        body { margin: 0; color: #242a2b; font: 10pt/1.35 'DejaVu Sans', sans-serif; word-wrap: break-word; }
        h1 { margin: 0 0 7pt; font: bold 24pt 'DejaVu Serif', serif; }
        h2 { margin: 15pt 0 6pt; padding-bottom: 3pt; border-bottom: 0.5pt solid #aabbb7; color: #176b63; font-size: 11pt; }
        h2, h3 { page-break-after: avoid; }
        h3 { margin: 7pt 0 2pt; font-size: 10pt; }
        p, ul { margin: 0 0 4pt; }
        ul { padding-left: 15pt; }
        li { margin-bottom: 2pt; }
        a { color: #125950; }
        .contact { margin-bottom: 8pt; color: #465654; font-size: 9pt; }
        .contact span, .contact a { margin-right: 9pt; }
        .period { color: #465654; font-size: 9pt; }
        .role-opening { page-break-inside: avoid; }
        .role-opening ul { margin-bottom: 0; }
        .modern-two-column header { padding: 10pt 0; border-top: 3pt solid #245b55; border-bottom: 1pt solid #aabbb7; }
        .editorial-serif header { padding: 14pt; background: #faf4ea; border-bottom: 2pt solid #763c42; }
        .editorial-serif h1 { font-size: 32pt; font-weight: normal; }
        .editorial-serif h2, .editorial-serif a { color: #763c42; }
        .portfolio-grid header { border-bottom: 2pt solid #3e5c7c; }
        .portfolio-grid h2, .portfolio-grid a { color: #294964; }
        .portfolio-grid .panel { padding: 8pt; margin-top: 8pt; border-top: 1pt solid #526d8b; background: #edf2f7; }
        .panel.compact { display: inline-block; vertical-align: top; width: 44%; margin-right: 2%; page-break-inside: avoid; }
        .resume-layout { position: relative; }
        .resume-layout.has-rail { min-height: 205pt; }
        .has-rail .resume-main { margin-left: 34%; }
        .skills-rail { position: absolute; top: 0; left: 0; width: 26%; padding: 8pt; background: #eef3f1; }
        .skills-rail h2 { margin-top: 0; }
        .editorial-serif .skills-rail { background: #faf4ea; }
        @if ($publicView ?? false)
        body { box-sizing: border-box; max-width: 53rem; margin: 0 auto; padding: clamp(1rem, 5vw, 3rem); font-size: 1rem; overflow-wrap: anywhere; }
        h2 { font-size: 1.1rem; }
        h3 { font-size: 1rem; }
        .contact, .period { font-size: 0.875rem; }
        .resume-layout.has-rail { min-height: 0; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 2.1fr); align-items: start; gap: 1rem; }
        .has-rail .resume-main { margin-left: 0; }
        .skills-rail { position: static; width: auto; }
        .publish-download { display: inline-block; margin-top: 1.5rem; }
        @media (max-width: 35rem) {
            .resume-layout.has-rail { grid-template-columns: minmax(0, 1fr); }
            .panel.compact { display: block; width: auto; margin-right: 0; }
        }
        @endif
    </style>
</head>
<body class="{{ $template }}">
    <header>
    <h1>{{ $name }}</h1>
    <p class="contact">
        @if ($basics['location']) <span>{{ $basics['location'] }}</span> @endif
        @if ($basics['email']) <a href="mailto:{{ $basics['email'] }}">{{ $basics['email'] }}</a> @endif
        @if ($phone) <a href="tel:{{ $phone }}">{{ $basics['phone'] }}</a>
        @elseif ($basics['phone']) <span>{{ $basics['phone'] }}</span> @endif
        @if ($website) <a href="{{ $website }}">{{ $website }}</a> @endif
    </p>
    </header>

    <div class="resume-layout{{ $rail ? ' has-rail' : '' }}">
        @if ($rail)
            <aside class="skills-rail">
                <h2>Skills</h2>
                <ul>@foreach ($rail as $skill)<li>{{ $skill }}</li>@endforeach</ul>
            </aside>
        @endif
        <div class="resume-main">

    @if ($summary !== '' || array_filter($cv['profile'], fn ($value) => $value !== ''))
        <h2>{{ $documentLabel === 'CV' ? 'Professional Profile' : 'Professional Summary' }}</h2>
        @if ($summary !== '') <p>{!! nl2br(e($summary)) !!}</p> @endif
        @foreach ($cvFields['profile'] as $key => $field)
            @if (($cv['profile'][$key] ?? '') !== '')
                <p><strong>{{ $field['label'] }}</strong> {!! nl2br(e($cv['profile'][$key])) !!}</p>
            @endif
        @endforeach
    @endif

    @if ($experience)
        <h2>Experience</h2>
        @foreach ($experience as $role)
            @php
                $period = implode(' – ', array_filter([
                    $role['start_date'] ? date('M Y', strtotime($role['start_date'].'-01')) : '',
                    $role['current'] ? 'Present' : ($role['end_date'] ? date('M Y', strtotime($role['end_date'].'-01')) : ''),
                ]));
                $bullets = array_values(array_filter(array_map('trim', explode("\n", $role['achievements'])), fn ($line) => $line !== ''));
            @endphp
            <div class="role-opening">
                <h3>{{ $role['title'] }} · {{ $role['company'] }}</h3>
                @if ($period) <p class="period">{{ $period }}</p> @endif
                @if ($bullets) <ul><li>{{ $bullets[0] }}</li></ul> @endif
            </div>
            @if (count($bullets) > 1)
                <ul>
                    @foreach (array_slice($bullets, 1) as $bullet) <li>{{ $bullet }}</li> @endforeach
                </ul>
            @endif
        @endforeach
    @endif
        </div>
    </div>

    @if (count($skills) > count($rail))
        <h2>{{ $rail ? 'Additional Skills' : 'Skills' }}</h2>
        <p>{{ implode(' · ', array_slice($skills, count($rail))) }}</p>
    @endif

    @foreach (['projects' => ['Projects', 'name'], 'certifications' => ['Certifications and Licenses', 'title']] as $group => [$heading, $titleKey])
        @if ($cv[$group])
            <h2>{{ $heading }}</h2>
            @foreach ($cv[$group] as $entry)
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

    @foreach ($sections as $section)
        <section @class(['panel' => $template === 'portfolio-grid', 'compact' => $template === 'portfolio-grid' && mb_strlen($section['title'].$section['body']) <= 200 && substr_count($section['body'], "\n") <= 3])>
        <h2>{{ $section['title'] }}</h2>
        @if ($section['body'] !== '') <p>{!! nl2br(e($section['body'])) !!}</p> @endif
        </section>
    @endforeach
    @if ($downloadUrl ?? null)
        <a class="publish-download" href="{{ $downloadUrl }}">Download PDF</a>
    @endif
</body>
</html>
