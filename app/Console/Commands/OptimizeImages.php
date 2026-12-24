<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductReview;
use App\Services\ImageOptimizer;
use Illuminate\Console\Command;

/** One-off for photos uploaded before uploads were converted automatically. Originals are kept. */
class OptimizeImages extends Command
{
    protected $signature = 'images:optimize';

    protected $description = 'Make smaller WebP copies of existing product and review photos';

    public function handle(ImageOptimizer $images): int
    {
        $made = 0;

        foreach (Product::query()->whereNotNull('image')->lazyById() as $product) {
            $webp = preg_replace('/\.(png|jpe?g)$/i', '.webp', $product->image);

            if ($webp !== $product->image && ! str_starts_with($webp, 'http') && ! is_file(public_path($webp))) {
                $made += (int) $images->toWebp(public_path($product->image), public_path($webp));
            }
        }

        foreach (ProductReview::query()->whereNotNull('images')->lazyById() as $review) {
            $paths = collect($review->images)->map(function ($path) use ($images, &$made) {
                $webp = is_string($path) ? preg_replace('/\.(png|jpe?g)$/i', '.webp', $path) : $path;

                if ($webp === $path || str_starts_with($path, 'http') || ! $images->toWebp(public_path($path), public_path($webp))) {
                    return $path;
                }

                $made++;

                return $webp;
            })->all();

            if ($paths !== $review->images) {
                $review->update(['images' => $paths]);
            }
        }

        $this->info("{$made} photo(s) converted.");

        return self::SUCCESS;
    }
}
