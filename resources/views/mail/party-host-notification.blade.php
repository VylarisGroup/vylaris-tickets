@extends('mail.layout', ['reseller' => $party->organizer->reseller, 'footer' => $party->hostLabel()])
@section('content')
<h1 style="font-size:20px;margin:0 0 12px">{{ $guest->name }}: {{ $guest->responseLabel() }}</h1>
<p>{{ $previous ? 'Die Antwort hat sich geändert (vorher: '.$previous.').' : 'Neue Antwort auf deine Einladung' }} <strong>{{ $party->title }}</strong>.</p>
@if ($guest->response === 'yes' && $guest->companions)<p>Begleitung ({{ $guest->companions }}): {{ implode(', ', $guest->companion_names ?? []) }}</p>@endif
@if ($guest->message)<p style="border-left:3px solid #cbd5e1;padding-left:12px;color:#334155">{{ $guest->message }}</p>@endif
<p style="color:#475569">Stand: {{ $counts['yes_people'] }} Personen zugesagt, {{ $counts['maybe'] }} vielleicht, {{ $counts['no'] }} abgesagt, {{ $counts['open'] }} offen.</p>
<p><a href="{{ $url }}" style="display:inline-block;background:#1867f8;color:#fff;text-decoration:none;padding:10px 18px;border-radius:8px;font-weight:bold">Gästeliste öffnen</a></p>
<p style="font-size:12px;color:#64748b">Diese Benachrichtigung lässt sich in den Einstellungen der Einladung ausschalten.</p>
@endsection
