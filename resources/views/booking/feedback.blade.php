{{-- legacy public/booking/feedback.php --}}
@extends('booking.layout', ['title' => 'Rate your stay'])
@section('content')
<section class="site-wrap site-panel site-narrow">
  <p class="site-eyebrow">Guest feedback</p>
  @if (! $stay)
    <h1>Rate your stay</h1><p class="site-muted">This link is not valid. Please use the link from your check-out email.</p>
  @elseif ($stay['answered'])
    <h1>Thank you, {{ $stay['first_name'] }}</h1><p class="site-muted">We received your feedback for your stay from {{ \App\Support\Format::date($stay['arrival']) }} to {{ \App\Support\Format::date($stay['departure']) }}. We hope to see you again.</p>
  @else
    <h1>How was your stay, {{ $stay['first_name'] }}?</h1>
    <p class="site-muted">{{ $stay['type_name'] }} · {{ \App\Support\Format::date($stay['arrival']) }} to {{ \App\Support\Format::date($stay['departure']) }} · {{ $stay['res_no'] }}</p>
    <form method="post" class="site-form">@csrf<input type="hidden" name="t" value="{{ $token }}">
      <fieldset class="site-rating"><legend>Your rating</legend>
        @foreach ([5 => 'Excellent', 4 => 'Good', 3 => 'OK', 2 => 'Poor', 1 => 'Very poor'] as $value => $label)
          <label><input type="radio" name="rating" value="{{ $value }}" required> <b>{{ str_repeat('★', $value) }}</b> {{ $label }}</label>
        @endforeach
      </fieldset>
      <label class="site-field"><span>Tell us more (optional)</span><textarea name="comments" rows="4" maxlength="2000"></textarea></label>
      <button class="ui-button ui-button-primary site-btn" type="submit">Send feedback</button>
    </form>
  @endif
</section>
@endsection
