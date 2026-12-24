{{--
  Seasonal offer banner for the homepage. Driven by the active theme's promo
  settings (config/themes.php); shows nothing for the default theme, or once
  the promoted coupon has expired, been used up or been removed.
--}}
@inject('theme', 'App\Services\ThemeService')
@php
  $promo = $theme->promo();
  $promoCoupon = $theme->promoCoupon();
@endphp
@if($promo && $promoCoupon)
<section class="theme-promo" id="theme-offer" aria-labelledby="theme-promo-title">
  <div class="theme-promo__backdrop" aria-hidden="true"></div>
  @if($promoArt = $theme->partial('promo-art'))
    @include($promoArt)
  @endif

  <div class="theme-promo__inner">
    <div class="theme-promo__content">
      @if(! empty($promo['eyebrow']))
        <span class="theme-promo__eyebrow">{{ $promo['eyebrow'] }}</span>
      @endif
      {{-- The page heading when the theme hides the homepage hero, so the page keeps one <h1>. --}}
      @php
        $promoHeading = $theme->hidesHomeHero() ? 'h1' : 'h2';
      @endphp
      <{{ $promoHeading }} class="theme-promo__title" id="theme-promo-title">{{ $promo['headline'] ?? 'A special offer for you' }}</{{ $promoHeading }}>
      @if(! empty($promo['text']))
        <p class="theme-promo__text">{{ $promo['text'] }}</p>
      @endif
      <a href="{{ route('shop.index') }}" class="btn-primary theme-promo__cta"><span>{{ $promo['cta_label'] ?? 'Shop Now' }}</span></a>
    </div>

    <div class="theme-promo__ticket" role="group" aria-label="Coupon {{ $promoCoupon->code }}">
      <p class="theme-promo__value">
        <strong>{{ $promoCoupon->value_label }}</strong>
        <span>OFF</span>
      </p>
      <p class="theme-promo__value-note">on your order</p>

      <div class="theme-promo__code-row">
        <code class="theme-promo__code" data-promo-code>{{ $promoCoupon->code }}</code>
        <button type="button" class="theme-promo__copy" data-copy-coupon="{{ $promoCoupon->code }}" aria-label="Copy coupon code {{ $promoCoupon->code }}">
          <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
          <span data-copy-label>Copy Code</span>
        </button>
      </div>
      <p class="theme-promo__status" data-copy-status role="status" aria-live="polite"></p>

      <p class="theme-promo__terms">
        Apply it in your cart or at checkout.
        Once per customer
        {{-- Coupons stop working at the start of their expiry date, so the last full day is the day before. --}}
        @if($promoCoupon->expires_at)
          · valid till {{ $promoCoupon->expires_at->copy()->subSecond()->format('j M Y') }}
        @endif
      </p>
    </div>
  </div>
</section>

@push('scripts')
<script src="{{ asset('js/theme-promo.js') }}?v={{ filemtime(public_path('js/theme-promo.js')) }}" defer></script>
@endpush
@endif
