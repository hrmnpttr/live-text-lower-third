{{-- Font & ukuran huruf lower third (Admin → Font Lower Third). Diletakkan setelah liturgia.css. --}}
@php($lowerFont = \App\Support\LowerFont::forOutput())
@if ($lowerFont)
<style>
@if ($lowerFont['font_url'])
  @font-face {
    font-family: 'LiturgiaLowerFont';
    src: url("{{ $lowerFont['font_url'] }}") format("{{ $lowerFont['font_format'] }}");
    font-display: block;
  }
  body.out-lower #lt #lt-kicker,
  body.out-lower #lt-content .block-text,
  body.out-lower #lt-content .block-label {
    font-family: 'LiturgiaLowerFont', 'Segoe UI', 'Noto Sans', Arial, sans-serif;
  }
@endif
  body.out-lower #lt-content .block-text {
    font-size: {{ $lowerFont['text_size'] }}px;
    font-weight: {{ $lowerFont['text_weight'] }};
  }
  body.out-lower #lt #lt-kicker {
    font-size: {{ $lowerFont['kicker_size'] }}px;
    font-weight: {{ $lowerFont['kicker_weight'] }};
  }
</style>
@endif
