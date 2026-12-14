<x-mail::message>
{!! $report !!}

@if ($opsUrl)
<x-mail::button :url="$opsUrl">
Open the Ops page
</x-mail::button>
@endif

Sent by the EVCS Licensees API after the nightly run.
</x-mail::message>
