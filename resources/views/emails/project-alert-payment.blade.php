@php use App\Helpers\MarkdownHelper; use App\Models\StatsUser; @endphp
@component('mail::message')
![Chart]({{ asset('images/undraw/undraw_happy-announcement_23nf.png') }})<br>
<br>
@if($isFirstPayment)
# Your first payment came in on {{ $projectName }}

Congrats, **{{ $projectName }}** just received its first tracked payment{!! $originSentence !!}.
@else
# New payment received on {{ $projectName }}

## You've just received a new payment on {{ $projectName }}.
@endif
@if(filled($projectDomain))

<p style="font-size:14px">
@include('emails.partials.project-identity', ['showName' => false])
</p>
@endif

@component('mail::table')
| Details|&nbsp;|
|:-------|:-----|
|**Amount**|{{ Number::currency($statsPayment->gross/100, in: $statsPayment->currency, precision: 2) }}|
@if($statsPerson instanceof StatsUser)
|**User ID**|{{ $statsPerson->id }}|
@endif
|**Time**|{{ $statsPayment->time->format('H:i:s') }}|
@foreach($statsTypes as $statsType)
@if($statsPerson && ($stat = $statsPerson->stats['stats'.ucfirst(Str::camel($statsType['type']))] ?? null))
|**{{ str($statsType['title'])->singular() }}**|{{ MarkdownHelper::escape($stat['name']) }}|
@endif
@endforeach
@endcomponent

@if($isFirstPayment)
This is what {{ config('app.name') }} is built for: every payment is linked back to the channel that brought the customer. With every new payment your dashboard shows more clearly which sources and campaigns earn you money, not just traffic.

@component('mail::button', ['url' => route('dashboard')])
See your revenue by channel
@endcomponent
@else
<p style="text-align: center">Want to see more details?</p>
@component('mail::button', ['url' => route('dashboard')])
View Dashboard
@endcomponent
@endif

---

@include('emails.partials.self-hosted-funding')
<small>Don't want to receive these notifications? <a href="{{ route('notifications.index') }}" target="_blank">Change notification settings</a></small>
@endcomponent
