{{-- The thank-you email after check-out (App\Mail\StayBillMail); the final bill is attached. --}}
<p>{{ __('Hi :name,', ['name' => $guest]) }}</p>
<p>{{ __('Thank you for your stay. Your final bill is attached.') }}</p>
<p>{{ __('Tell us how it went; it takes a minute.') }}</p>
<p><a href="{{ $link }}">{{ __('Rate your stay') }}</a></p>
<p>{{ $hotel }}</p>
