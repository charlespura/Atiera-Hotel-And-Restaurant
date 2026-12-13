{{-- The read-only product walkthrough on the sign-in page (legacy components/system-demo.php). Videos: HelpController::demos(). --}}
@php
    $demoLibrary = [];
    foreach (\App\Http\Controllers\Shared\HelpController::demos() as $demo) {
        $demoLibrary[$demo['key']] = $demo + ['download' => $demo['key'] === 'story' ? 'Atiera-HR3-Story.mp4' : 'Atiera-HR3-Demonstration.mp4'];
    }
    $demoDefault = $demoLibrary['story'] ?? reset($demoLibrary);
@endphp
@if ($demoDefault)
<link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/system-demo.css') }}">
<dialog id="system-demo" class="system-demo" aria-labelledby="system-demo-title">
  <div class="system-demo-heading">
    <div>
      <p class="system-demo-eyebrow">ATIERA HOTEL &amp; RESTAURANT / HR3</p>
      <h2 id="system-demo-title">See your workspace in action.</h2>
      <p>A narrated walkthrough of the actual system · Names masked · Forms shown without submitting</p>
    </div>
    <button class="ui-icon-button system-demo-close" type="button" data-demo-close aria-label="Close demonstration" autofocus>✕</button>
  </div>
  <div class="system-demo-versions" role="group" aria-label="Choose demonstration">
    @foreach ($demoLibrary as $demoKey => $demoVariant)
      <button type="button" data-demo-version="{{ $demoKey }}" aria-pressed="{{ $demoKey === $demoDefault['key'] ? 'true' : 'false' }}">{{ $demoVariant['label'] }}</button>
    @endforeach
  </div>
  <video id="system-demo-video" class="system-demo-video" controls playsinline preload="none" poster="{{ $demoDefault['poster'] }}">
    <source src="{{ $demoDefault['source'] }}" type="video/mp4">
    Your browser does not support this video. <a data-demo-download href="{{ $demoDefault['source'] }}">Download the demonstration</a>.
  </video>
  <div hidden data-demo-library="{{ json_encode($demoLibrary) }}"></div>
  <p class="system-demo-status" data-demo-status role="status"></p>
  @foreach ($demoLibrary as $demoKey => $demoVariant)
  <div data-demo-panel="{{ $demoKey }}" @if ($demoKey !== $demoDefault['key']) hidden @endif>
    <nav class="system-demo-chapters" aria-label="{{ $demoVariant['label'] }} chapters">
      @foreach ($demoVariant['chapters'] as $demoIndex => $demoChapter)
        <button type="button" data-demo-seek="{{ (float) $demoChapter['start'] }}" @if ($demoIndex === 0) aria-current="true" @endif>
          <span>{{ sprintf('%02d', $demoIndex + 1) }}</span>{{ $demoChapter['chapter'] }}
        </button>
      @endforeach
    </nav>
    <div class="system-demo-footer">
      <details class="system-demo-transcript">
        <summary>Read the transcript</summary>
        @foreach ($demoVariant['chapters'] as $demoChapter)
          <h3>{{ $demoChapter['chapter'] }}</h3>
          <p>{{ $demoChapter['narration'] }}</p>
        @endforeach
      </details>
      <a href="{{ $demoVariant['source'] }}" download="{{ $demoVariant['download'] }}" data-native-navigation>Download this video ↗</a>
    </div>
  </div>
  @endforeach
</dialog>
<script src="{{ \App\Support\Asset::v('assets/js/system-demo.js') }}" defer></script>
@endif
