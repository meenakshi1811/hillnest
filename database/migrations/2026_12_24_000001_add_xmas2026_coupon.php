<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Christmas offer promoted by the Christmas theme (config/themes.php):
     * 15% off for every customer, once per customer, through 31 Dec 2026.
     * It is an ordinary coupon, so it is validated and applied by CouponService
     * and can be edited, extended or deleted in Admin → Coupons.
     */
    public function up(): void
    {
        if (DB::table('coupons')->where('code', 'XMAS2026')->exists()) {
            return;
        }

        DB::table('coupons')->insert([
            'code' => 'XMAS2026',
            'user_id' => null,
            'for_all' => true,
            'type' => 'percent',
            'value' => 15,
            // Same convention as the admin form: the coupon stops working at the start of this date.
            'expires_at' => '2027-01-01 00:00:00',
            'notes' => 'Christmas 2026 offer, promoted on the homepage by the Christmas theme.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Keep the coupon once it has been used, so past orders still point at it.
        $coupon = DB::table('coupons')->where('code', 'XMAS2026')->first();

        if ($coupon
            && ! DB::table('coupon_redemptions')->where('coupon_id', $coupon->id)->exists()
            && ! DB::table('orders')->where('coupon_id', $coupon->id)->exists()) {
            DB::table('coupons')->where('id', $coupon->id)->delete();
        }
    }
};
