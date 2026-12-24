<?php

namespace App\Services;

use App\Models\Coupon;
use Illuminate\Support\Facades\View;

/**
 * Resolves the active storefront theme from config/themes.php.
 * Registered as a singleton so the promo coupon is looked up once per request.
 */
class ThemeService
{
    public const DEFAULT = 'default';

    protected Coupon|false|null $promoCoupon = null;

    public function key(): string
    {
        $active = (string) config('themes.active', self::DEFAULT);

        return is_array(config("themes.themes.{$active}")) ? $active : self::DEFAULT;
    }

    public function isDefault(): bool
    {
        return $this->key() === self::DEFAULT;
    }

    public function get(string $setting, mixed $default = null): mixed
    {
        return config("themes.themes.{$this->key()}.{$setting}", $default);
    }

    /**
     * Versioned stylesheet URLs to load after style.css: the shared seasonal
     * layout (offer banner, ticker) and the theme's own sheet. None for default.
     *
     * @return list<string>
     */
    public function stylesheetUrls(): array
    {
        if ($this->isDefault()) {
            return [];
        }

        return array_values(array_filter([
            $this->assetUrl('css/themes/base.css'),
            $this->assetUrl($this->get('stylesheet')),
        ]));
    }

    /** Versioned URL of the theme script, or null when the theme has none. */
    public function scriptUrl(): ?string
    {
        return $this->assetUrl($this->get('script'));
    }

    /** Name of an optional theme partial (themes.<key>.<name>), when the theme provides it. */
    public function partial(string $name): ?string
    {
        $view = "themes.{$this->key()}.{$name}";

        return ! $this->isDefault() && View::exists($view) ? $view : null;
    }

    /**
     * Only while the offer banner is on show, so the homepage never loses
     * both its hero and its heading once the promo coupon ends.
     */
    public function hidesHomeHero(): bool
    {
        return (bool) $this->get('hide_home_hero', false) && $this->promoCoupon() !== null;
    }

    /** @return array<string, mixed> */
    public function promo(): array
    {
        return (array) $this->get('promo', []);
    }

    /**
     * The promoted coupon, only while it is an all-customer coupon that can still
     * be used. Same rule as the sale banner, so nothing expired is advertised.
     */
    public function promoCoupon(): ?Coupon
    {
        if ($this->promoCoupon === null) {
            $code = $this->promo()['coupon_code'] ?? null;
            $coupon = $code ? Coupon::where('code', strtoupper(trim($code)))->first() : null;

            $this->promoCoupon = $coupon && $coupon->for_all && $coupon->isAvailable() ? $coupon : false;
        }

        return $this->promoCoupon ?: null;
    }

    /**
     * Announcement ticker lines for the theme, with {coupon} and {shipping}
     * filled in, and dropped when there is nothing to say.
     *
     * @return list<string>
     */
    public function tickerMessages(?string $shippingLabel = null): array
    {
        $promo = $this->promo();
        $coupon = $this->promoCoupon();

        $lines = array_map(function ($line) use ($promo, $coupon, $shippingLabel) {
            return match ($line) {
                '{coupon}' => $coupon
                    ? strtr((string) ($promo['ticker_coupon'] ?? 'Extra {value} off with code {code}'), [
                        '{value}' => $coupon->value_label,
                        '{code}' => $coupon->code,
                    ])
                    : null,
                '{shipping}' => $shippingLabel ? '🚚 '.$shippingLabel : null,
                default => (string) $line,
            };
        }, (array) ($promo['ticker'] ?? []));

        return array_values(array_filter($lines));
    }

    protected function assetUrl(?string $path): ?string
    {
        if (! $path || ! is_file(public_path($path))) {
            return null;
        }

        return asset($path).'?v='.filemtime(public_path($path));
    }
}
