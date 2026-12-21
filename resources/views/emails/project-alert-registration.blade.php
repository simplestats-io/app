@component('mail::message')
@include('emails.partials.project-header', [
    'image' => 'undraw_winners_fre4.png',
    'title' => $isFirstRegistration ? 'Your first registration' : 'New registration',
    'subtitle' => 'Signed up at '.$statsUser->time->format('H:i:s'),
])

@if($isFirstRegistration)
Congrats, you just got your first tracked registration{!! $originSentence !!}.
@endif

@include('emails.partials.project-alert-details', ['userId' => $statsUser->id, 'statsPerson' => $statsUser])

@if($isFirstRegistration)
From now on {{ config('app.name') }} links every registration to the channel that brought the user. Your dashboard shows which sources and campaigns bring you signups{{ $tracksPayments ? ', and once payments come in, which of them turn into paying customers' : '' }}.

@component('mail::button', ['url' => route('dashboard')])
See your signups by channel
@endcomponent
@else
@component('mail::button', ['url' => route('dashboard')])
View dashboard
@endcomponent
@endif

---

@include('emails.partials.self-hosted-funding')
<small>Don't want to receive these notifications? <a href="{{ route('notifications.index') }}" target="_blank">Change notification settings</a></small>
@endcomponent
