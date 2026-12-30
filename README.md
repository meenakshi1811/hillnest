# Hillnest — Pure Bilona Ghee from Upper Shimla

E-commerce platform for **Hillnest**, a Himalayan brand selling pure bilona cow ghee (with apple orchard products planned for the future).

Built with **Laravel 12**, **Tailwind CSS 4**, and **Vite**.

## Features

- Modern storefront (home, shop, product pages, about)
- Session-based shopping cart & checkout (Cash on Delivery)
- User registration & login — track orders in account
- Admin portal: dashboard, orders, customers, products, earnings reports

## Quick Start (XAMPP)

1. **Database** — Create a MySQL database (e.g. `hillnest_db`) in phpMyAdmin.

2. **Environment** — In `.env` set:
   ```
   DB_DATABASE=hillnest_db
   DB_USERNAME=root
   DB_PASSWORD=
   APP_URL=http://localhost/hillnest/public
   ```

3. **Install & setup** (from project folder):
   ```bash
   composer dump-autoload
   php artisan migrate --seed
   npm install
   npm run build
   ```

4. **Logo** — Place your logo in either:
   - `public/images/logo.png` (recommended), or
   - `images/logo.png` at project root (auto-copied to public)

5. **Open in browser:**
   - Store: `http://localhost/hillnest/public`
   - Admin: login with credentials below, then visit `/admin`

## Default Admin Login

The seeder creates `admin@hillnest.in` and prints a random password once. To choose your own,
set `ADMIN_PASSWORD` in `.env` before the first `php artisan db:seed`.

## Customer Flow

1. Browse ghee products → Add to cart
2. Checkout (guest or logged-in)
3. Register/login to view **My Orders**

## Admin URLs

| Section | URL |
|---------|-----|
| Dashboard | `/admin` |
| Orders | `/admin/orders` |
| Customers | `/admin/users` |
| Products | `/admin/products` |
| Reports | `/admin/reports` |

## Products Seeded

- Pure Bilona Cow Ghee — 250g, 500g, 1kg, 2kg

Edit prices, stock, and descriptions from the admin products section.

## Seasonal Themes

The storefront look is switched in one place: `config/themes.php` (or `SITE_THEME` in `.env`).

| `SITE_THEME` | Result |
|--------------|--------|
| `newyear` | Midnight-and-gold colours, gold garland, fireworks, confetti, ticker and the NEWYEAR2027 offer banner on the homepage |
| `christmas` | Festive colours, Christmas lights, snowfall, ticker and the XMAS2026 offer banner on the homepage |
| `default` | The original HillNest design, exactly as before |

After changing it, run `php artisan config:clear` (needed if config is cached).

Theme files sit on top of the original design and never replace it:
`public/css/themes/` (stylesheets), `public/js/themes/` (decorations),
`resources/views/themes/<theme>/` (optional artwork).
To add a theme (Diwali, Holi…), add an entry to `config/themes.php` and a stylesheet scoped to `html[data-theme="<theme>"]`.

The promoted coupon is a normal coupon (Admin → Coupons), validated on the server at the cart, checkout and payment.
`NEWYEAR2027` (15% off, once per customer, valid till 15 Jan 2027) and `XMAS2026` (15% off, once per customer, valid till 31 Dec 2026) are created by `php artisan migrate`.

## Development

```bash
php artisan serve
npm run dev
```

---

© Hillnest — Upper Shimla, Himachal Pradesh
