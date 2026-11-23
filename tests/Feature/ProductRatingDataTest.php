<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductRatingDataTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Hill Nest Pure Bilona Ghee — 500gm',
            'slug' => 'hill-nest-pure-bilona-ghee-500gm',
            'description' => 'Pure A2 bilona ghee.',
            'price' => 899,
            'stock' => 10,
            'is_active' => true,
        ], $attributes));
    }

    private function review(Product $product, int $rating, bool $approved = true): void
    {
        $user = User::factory()->create();
        $order = Order::create([
            'order_number' => 'HN-TEST-'.$user->id,
            'user_id' => $user->id,
            'customer_name' => 'Test Customer',
            'customer_email' => $user->email,
            'customer_phone' => '9999999999',
            'shipping_address' => 'Village Road',
            'city' => 'Shimla',
            'state' => 'Himachal Pradesh',
            'pincode' => '171001',
            'subtotal' => 899,
            'shipping_fee' => 0,
            'discount_amount' => 0,
            'total' => 899,
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'status' => 'delivered',
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'product_size' => '500gm',
            'unit_price' => 899,
            'quantity' => 1,
            'line_total' => 899,
        ]);
        ProductReview::create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'rating' => $rating,
            'is_approved' => $approved,
        ]);
    }

    public function test_stored_review_count_without_real_reviews_is_not_sent_to_google(): void
    {
        $product = $this->product(['reviews_count' => 1847]);

        $this->get(route('shop.show', $product))
            ->assertOk()
            ->assertDontSee('aggregateRating', false)
            ->assertDontSee('1847', false);
    }

    public function test_rating_data_counts_only_approved_reviews(): void
    {
        $product = $this->product(['reviews_count' => 1847, 'average_rating' => 0]);
        $this->review($product, 5);
        $this->review($product, 4);
        $this->review($product, 1, approved: false);

        $this->get(route('shop.show', $product))
            ->assertOk()
            ->assertSee('"aggregateRating":{"@type":"AggregateRating","ratingValue":4.5,"reviewCount":2', false)
            ->assertDontSee('1847', false);
    }
}
