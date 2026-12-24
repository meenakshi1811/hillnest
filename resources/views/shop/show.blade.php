@extends('layouts.app')

@section('title', $product->name . ' — HillNest')
{{-- The short description alone is too short for a search result, so the full one fills it up. --}}
@section('meta_description', Str::limit(Str::squish(rtrim((string) $product->short_description, '. ').($product->short_description ? '. ' : '').$product->description), 155))
@section('og_type', 'product')
@section('og_image', $product->image_url)

@push('structured_data')
@php
    $productLd = [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $product->name,
        'image' => [$product->image_url],
        'description' => $product->short_description ?: Str::limit($product->description, 300),
        'sku' => $product->slug,
        'brand' => ['@type' => 'Brand', 'name' => 'HillNest'],
        'countryOfOrigin' => 'IN',
        'offers' => [
            '@type' => 'Offer',
            'url' => route('shop.show', $product),
            'priceCurrency' => 'INR',
            'price' => number_format((float) $product->price, 2, '.', ''),
            'availability' => $product->stock > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            'itemCondition' => 'https://schema.org/NewCondition',
            'hasMerchantReturnPolicy' => [
                '@type' => 'MerchantReturnPolicy',
                'applicableCountry' => 'IN',
                'returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted',
            ],
        ],
    ];

    if ($ratingStats['count'] > 0) {
        $productLd['aggregateRating'] = [
            '@type' => 'AggregateRating',
            'ratingValue' => $ratingStats['average'],
            'reviewCount' => $ratingStats['count'],
            'bestRating' => 5,
            'worstRating' => 1,
        ];
    }

    $breadcrumbLd = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => route('home')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Shop', 'item' => route('shop.index')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $product->name, 'item' => route('shop.show', $product)],
        ],
    ];
@endphp
<script type="application/ld+json">
@json($productLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)
</script>
<script type="application/ld+json">
@json($breadcrumbLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)
</script>
@endpush

@section('content')
<section class="product-detail">
    <div class="product-detail-hero">
        <div class="shop-shell">
            <nav class="product-detail-breadcrumb" aria-label="Breadcrumb">
                <a href="{{ route('home') }}">Home</a>
                <span aria-hidden="true">/</span>
                <a href="{{ route('shop.index') }}">Shop</a>
                <span aria-hidden="true">/</span>
                <span>{{ $product->card_title }}</span>
            </nav>
        </div>
    </div>

    <div class="product-detail-body shop-shell">
        <div class="product-detail-grid">
            <div class="product-detail-gallery">
                <div class="product-detail-image-wrap">
                    @if($product->display_badges)
                        <x-product-badges :product="$product" class="product-detail-badges" />
                    @endif
                    <picture>
                        @if($product->image_webp_url)
                            <source srcset="{{ $product->image_webp_url }}" type="image/webp">
                        @endif
                        <img src="{{ $product->image_url }}" alt="{{ $product->name }}">
                    </picture>
                </div>
            </div>

            <div class="product-detail-info">
                <p class="product-detail-eyebrow">{{ $product->size }} · Pure Bilona Ghee</p>
                <h1 class="product-detail-title">{{ $product->name }}</h1>

                {{-- @if($product->reviews_count > 0)
                <div class="product-detail-reviews">
                    <x-star-rating :rating="$product->displayRating()" />
                    <span>{{ number_format($product->reviews_count) }} {{ Str::plural('review', $product->reviews_count) }}</span>
                </div>
                @endif --}}

                @if($product->short_description)
                <p class="product-detail-lead">{{ $product->short_description }}</p>
                @endif

                <div class="product-detail-price-block">
                    <div class="product-detail-price-group">
                        <span class="product-detail-price">₹{{ number_format($product->price, 0) }}</span>
                        @if($product->compare_price && $product->compare_price > $product->price)
                            <span class="product-detail-compare"><span class="product-detail-compare__label">MRP</span> ₹{{ number_format($product->compare_price, 0) }}</span>
                        @endif
                    </div>
                    @if($product->is_on_sale)
                        <span class="product-detail-save">Save {{ $product->discount_percent }}%</span>
                    @endif
                    <p class="product-detail-tax-note">Inclusive of all taxes</p>
                </div>

                <p class="product-detail-stock {{ $product->stock > 0 ? 'product-detail-stock--in' : 'product-detail-stock--out' }}">
                    {{ $product->stock > 0 ? '✓ In stock — ships from upper Shimla' : 'Out of stock' }}
                </p>

                @if($product->stock > 0)
                <x-cart-action :product="$product" :show-quantity="true" variant="page" />
                @endif

                @inject('shippingService', 'App\Services\ShippingService')
                <ul class="product-detail-delivery">
                    @if($shippingService->freeDeliveryLabel())
                    <li>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 3h15v13H1z"/><path d="M16 8h4l3 5v3h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                        <span>{{ $shippingService->freeDeliveryLabel() }}</span>
                    </li>
                    @endif
                    <li>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.3 7.7 12 12.5l8.7-4.8"/><path d="M12 22.5V12.5"/></svg>
                        <span>Dispatched from Upper Shimla in 1–2 working days · <a href="{{ route('shipping') }}">Delivery details</a></span>
                    </li>
                </ul>

                <ul class="product-detail-trust">
                    <li>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22c4-3 7-7 7-12a7 7 0 0 0-14 0c0 5 3 9 7 12z"/><path d="M12 22V9"/><path d="M12 14l-3-3M12 12l3-3"/></svg>
                        <span>Pure A2 Bilona</span>
                    </li>
                    <li>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 20 6-11 4 6 3-4 5 9z"/><path d="m8 11 1-2 1.5 2.3"/></svg>
                        <span>From Upper Shimla</span>
                    </li>
                    <li>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="3" width="12" height="4" rx="1"/><path d="M7 7v12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2V7"/><path d="M7 12h10"/></svg>
                        <span>Small-batch crafted</span>
                    </li>
                </ul>
            </div>
        </div>

        <div class="product-detail-panels">
            <div class="product-detail-main-col">
                <article class="product-detail-panel">
                    <p class="product-detail-panel__eyebrow">About this ghee</p>
                    <h2>Description</h2>
                    <div class="product-detail-panel__content">
                        <p class="product-detail-description">{{ $product->description }}</p>
                    </div>
                </article>

                @php($store = config('hillnest.store'))
                <article class="product-detail-panel">
                    <p class="product-detail-panel__eyebrow">Product information</p>
                    <h2>Details &amp; declarations</h2>
                    <dl class="product-detail-specs">
                        <div>
                            <dt>Product</dt>
                            <dd>Cow Ghee (A2 Bilona)</dd>
                        </div>
                        @if($product->net_quantity)
                        <div>
                            <dt>Net quantity</dt>
                            <dd>{{ $product->net_quantity }}</dd>
                        </div>
                        @endif
                        <div>
                            <dt>MRP</dt>
                            <dd>₹{{ number_format($product->mrp, 2) }} (inclusive of all taxes)</dd>
                        </div>
                        @if(! empty($store['best_before']))
                        <div>
                            <dt>Best before</dt>
                            <dd>{{ $store['best_before'] }}</dd>
                        </div>
                        @endif
                        <div>
                            <dt>Country of origin</dt>
                            <dd>{{ $store['country_of_origin'] }}</dd>
                        </div>
                        <div>
                            <dt>Manufactured &amp; packed by</dt>
                            <dd>{{ $store['name'] }}, {{ implode(', ', $store['address']) }}</dd>
                        </div>
                        @if($store['fssai_license'])
                        <div>
                            <dt>FSSAI Lic. No.</dt>
                            <dd>{{ $store['fssai_license'] }}</dd>
                        </div>
                        @endif
                        <div>
                            <dt>Customer care</dt>
                            <dd>
                                <a href="mailto:{{ $store['email'] }}">{{ $store['email'] }}</a>
                                @if($store['phone'])
                                    · <a href="tel:{{ preg_replace('/[^\d+]/', '', $store['phone']) }}">{{ $store['phone'] }}</a>
                                @endif
                                <br><a href="{{ route('contact') }}">All contact options</a>
                            </dd>
                        </div>
                    </dl>
                </article>

                <article class="product-detail-panel product-detail-care">
                    <p class="product-detail-panel__eyebrow">Storage &amp; handling</p>
                    <h2>Keep it pure</h2>
                    <p class="product-detail-care__intro">A little care goes a long way. Follow these simple habits to protect the aroma, texture, and shelf life of your HillNest ghee.</p>
                    <ul class="product-detail-care__list">
                        <li>
                            <span class="product-detail-care__icon" aria-hidden="true">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 7h14v11a3 3 0 0 1-3 3H8a3 3 0 0 1-3-3V7z"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M5 12h14"/><path d="M9 16h6"/></svg>
                            </span>
                            <div>
                                <strong>Do not refrigerate</strong>
                                <p>Store your ghee outside the fridge, in a cool, dry place away from direct sunlight. Refrigeration can harden the texture and is not needed for pure bilona ghee.</p>
                            </div>
                        </li>
                        <li>
                            <span class="product-detail-care__icon" aria-hidden="true">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M8 14c0 2.2 1.8 4 4 4s4-1.8 4-4"/><path d="M7 10V8a5 5 0 0 1 10 0v2"/><path d="M5 10h14v2a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-2z"/><path d="M4 4l16 16"/></svg>
                            </span>
                            <div>
                                <strong>Never touch with bare hands</strong>
                                <p>Always use a clean, dry spoon. Moisture and bare hands can introduce bacteria and shorten the shelf life of your ghee.</p>
                            </div>
                        </li>
                    </ul>
                </article>
            </div>

            <aside class="product-detail-highlights">
                <p class="product-detail-panel__eyebrow">Why HillNest</p>
                <h2>Crafted with care</h2>
                <p class="product-detail-highlights__intro">How we make HillNest ghee in our village — the same way families in Upper Shimla have done for generations.</p>
                <ul>
                    <li>
                        <span class="product-detail-highlights__icon" aria-hidden="true">01</span>
                        <div>
                            <strong>Fresh milk from village homes</strong>
                            <p>Each morning, A2 milk is collected from local families in Chhajpur whose free-grazing cows feed on high-altitude pastures.</p>
                        </div>
                    </li>
                    <li>
                        <span class="product-detail-highlights__icon" aria-hidden="true">02</span>
                        <div>
                            <strong>Curd set the traditional way</strong>
                            <p>Milk is gently warmed and cultured overnight in earthen pots — no machines, no additives, only time and natural cultures.</p>
                        </div>
                    </li>
                    <li>
                        <span class="product-detail-highlights__icon" aria-hidden="true">03</span>
                        <div>
                            <strong>Hand-churned bilona</strong>
                            <p>Village women hand-churn the curd in wooden bilona churners until rich butter separates — slow, patient work that cannot be rushed.</p>
                        </div>
                    </li>
                    <li>
                        <span class="product-detail-highlights__icon" aria-hidden="true">04</span>
                        <div>
                            <strong>Slow-cooked over wood fire</strong>
                            <p>Butter is clarified in small batches over a wood fire, releasing the golden colour and nutty aroma that define true Himalayan ghee.</p>
                        </div>
                    </li>
                    <li>
                        <span class="product-detail-highlights__icon" aria-hidden="true">05</span>
                        <div>
                            <strong>Packed in our village</strong>
                            <p>Every jar is strained, cooled, and sealed by hand in our village workshop before it leaves Upper Shimla for your kitchen.</p>
                        </div>
                    </li>
                </ul>
            </aside>
        </div>

        @if($reviews->count())
        <div class="product-detail-reviews-section" id="reviews">
            <div class="product-detail-reviews-section__head">
                <p class="product-detail-panel__eyebrow">Customer voices</p>
                <h2>What families are saying</h2>
                <x-star-rating :rating="$ratingStats['average']" :count="$ratingStats['count']" show-value />
            </div>

            <div class="product-reviews-grid">
                @foreach($reviews as $review)
                <article class="product-review-card">
                    <div class="product-review-card__top">
                        <x-star-rating :rating="$review->rating" />
                        <time datetime="{{ $review->created_at->toIso8601String() }}">{{ $review->created_at->format('d M Y') }}</time>
                    </div>
                    @if($review->comment)
                        <blockquote class="product-review-card__text">"{{ $review->comment }}"</blockquote>
                    @endif
                    @if($review->hasImages())
                        <div class="review-photos">
                            @foreach($review->imageUrls() as $url)
                                <a href="{{ $url }}" class="review-photos__item" target="_blank" rel="noopener noreferrer">
                                    <img src="{{ $url }}" loading="lazy" alt="Review photo from {{ $review->user->publicDisplayName() }}">
                                </a>
                            @endforeach
                        </div>
                    @endif
                    <footer class="product-review-card__author">
                        <span class="product-review-card__avatar" aria-hidden="true">{{ strtoupper(substr($review->user->name, 0, 1)) }}</span>
                        <cite>{{ $review->user->publicDisplayName() }}</cite>
                        <span class="product-review-card__badge">Verified Buyer</span>
                    </footer>
                </article>
                @endforeach
            </div>
        </div>
        @endif

        @if($related->count())
        <div class="product-detail-related">
            <div class="product-detail-related__header">
                <p class="shop-eyebrow">Complete your pantry</p>
                <h2 class="section-title">You May Also <em>Like</em></h2>
            </div>
            <div class="collection-showcase">
                <div class="shop-products-grid">
                    @foreach($related as $item)
                        <x-product-card :product="$item" />
                    @endforeach
                </div>
            </div>
        </div>
        @endif
    </div>
</section>

@if($product->stock > 0)
{{-- Phone only: keeps "Add to Cart" in reach once the main button scrolls away. --}}
<div class="pdp-sticky" data-pdp-sticky aria-hidden="true">
    <div class="pdp-sticky__info">
        <span class="pdp-sticky__name">{{ $product->card_title }}</span>
        <span class="pdp-sticky__price">₹{{ number_format($product->price, 0) }}</span>
    </div>
    <button type="button" class="pdp-sticky__btn" data-pdp-sticky-btn tabindex="-1">Add to Cart</button>
</div>
@endif
@endsection

@push('scripts')
<script>
  // Phones: the info panels below the buy box fold into an accordion (Description starts open).
  (function () {
    var phone = window.matchMedia('(max-width: 640px)');
    var panels = document.querySelectorAll('.product-detail-panel, .product-detail-highlights');

    panels.forEach(function (panel, i) {
      var h2 = panel.querySelector('h2');
      if (!h2) return;
      var id = 'pdp-panel-' + i;
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'pdp-acc__btn';
      btn.setAttribute('aria-controls', id);
      btn.innerHTML = '<span>' + h2.innerHTML + '</span><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
      h2.innerHTML = '';
      h2.appendChild(btn);

      var body = document.createElement('div');
      body.className = 'pdp-acc__body';
      body.id = id;
      while (h2.nextSibling) body.appendChild(h2.nextSibling);
      panel.appendChild(body);
      panel.classList.add('pdp-acc');
      if (i === 0) panel.classList.add('is-open');

      btn.addEventListener('click', function () {
        if (!phone.matches) return;
        panel.classList.toggle('is-open');
        sync();
      });
    });

    function sync() {
      panels.forEach(function (panel) {
        var btn = panel.querySelector('.pdp-acc__btn');
        if (!btn) return;
        var open = !phone.matches || panel.classList.contains('is-open');
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.tabIndex = phone.matches ? 0 : -1;
      });
    }
    (phone.addEventListener ? phone.addEventListener('change', sync) : phone.addListener(sync));
    sync();
  })();

  (function () {
    var bar = document.querySelector('[data-pdp-sticky]');
    var main = document.querySelector('.product-detail__cart');
    if (!bar || !main || !('IntersectionObserver' in window)) return;
    var btn = bar.querySelector('[data-pdp-sticky-btn]');

    function syncLabel() {
      btn.textContent = main.classList.contains('cart-action--in-cart') ? 'View Cart' : 'Add to Cart';
    }

    new IntersectionObserver(function (entries) {
      var show = !entries[0].isIntersecting && entries[0].boundingClientRect.top < 0;
      bar.classList.toggle('is-visible', show);
      bar.setAttribute('aria-hidden', show ? 'false' : 'true');
      btn.tabIndex = show ? 0 : -1;
      document.body.classList.toggle('has-pdp-sticky', show);
    }).observe(main);

    new MutationObserver(syncLabel).observe(main, { attributes: true, attributeFilter: ['class'] });
    syncLabel();

    btn.addEventListener('click', function () {
      var add = main.querySelector('[data-cart-add]');
      if (add) { add.click(); return; }
      window.location.href = @json(route('cart.index'));
    });
  })();
</script>
<script>
  if (typeof fbq === 'function') {
    fbq('track', 'ViewContent', {
      content_ids: ['{{ $product->id }}'],
      content_name: @json($product->name),
      content_type: 'product',
      value: {{ (float) $product->price }},
      currency: 'INR'
    }, { eventID: @json($metaEventId) });
  }

  if (typeof gtag === 'function') {
    gtag('event', 'view_item', {
      currency: 'INR',
      value: {{ (float) $product->price }},
      items: [{
        item_id: '{{ $product->id }}',
        item_name: @json($product->name),
        item_brand: 'HillNest',
        price: {{ (float) $product->price }}
      }]
    });
  }
</script>
@endpush
