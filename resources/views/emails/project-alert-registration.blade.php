@php use App\Helpers\MarkdownHelper; @endphp
@component('mail::message')
![Chart]({{ asset('images/undraw/undraw_winners_fre4.png') }})<br>
<br>
@if($isFirstRegistration)
# Your first registration came in on {{ $projectName }}

Congrats, **{{ $projectName }}** just got its first tracked registration{!! $originSentence !!}.
@else
# New registration on {{ $projectName }}

## Someone just registered on {{ $projectName }}.
@endif
@if(filled($projectDomain))

<p style="font-size:14px">
@include('emails.partials.project-identity', ['showName' => false])
</p>
@endif

@component('mail::table')
| Details|&nbsp;|
|:-------|:-----|
|**User ID**|{{ $statsUser->id }}|
|**Time**|{{ $statsUser->time->format('H:i:s') }}|
@foreach($statsTypes as $statsType)
@if($stat = $statsUser->stats['stats'.ucfirst(Str::camel($statsType['type']))] ?? null)
|**{{ str($statsType['title'])->singular() }}**|{{ MarkdownHelper::escape($stat['name']) }}|
@endif
@endforeach
@endcomponent

@if($isFirstRegistration)
From now on {{ config('app.name') }} links every registration to the channel that brought the user. Your dashboard shows which sources and campaigns bring you signups{{ $tracksPayments ? ', and once payments come in, which of them turn into paying customers' : '' }}.

@component('mail::button', ['url' => route('dashboard')])
See your signups by channel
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
