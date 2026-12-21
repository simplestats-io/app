@php use App\Models\StatsUser; @endphp
@component('mail::message')
@include('emails.partials.project-header', [
    'image' => 'undraw_happy-announcement_23nf.png',
    'title' => ($isFirstPayment ? 'Your first payment: ' : 'New payment: ').$amount,
    'subtitle' => 'Received at '.$statsPayment->time->format('H:i:s'),
])

@if($isFirstPayment)
Congrats, you just received your first tracked payment{!! $originSentence !!}.
@endif

@include('emails.partials.project-alert-details', ['userId' => $statsPerson instanceof StatsUser ? $statsPerson->id : null])

@if($isFirstPayment)
This is what {{ config('app.name') }} is built for: every payment is linked back to the channel that brought the customer. With every new payment your dashboard shows more clearly which sources and campaigns earn you money, not just traffic.

@component('mail::button', ['url' => route('dashboard')])
See your revenue by channel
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
