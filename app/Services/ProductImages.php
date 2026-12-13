<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductImages
{
    public const MAX_UPLOAD_KB = 2048;

    public const MAX_DIMENSION = 4096;

    public static function maxEncodedLength(): int
    {
        return intdiv(self::MAX_UPLOAD_KB * 1024 + 2, 3) * 4;
    }

    public function browserUploadLimit(): int
    {
        $postLimit = ini_parse_quantity((string) ini_get('post_max_size'));

        if ($postLimit <= 0) {
            return self::MAX_UPLOAD_KB * 1024;
        }

        // The JSON request needs room for base64 expansion and the other product fields.
        $remaining = max(0, min($postLimit, self::maxEncodedLength() + 16384) - 16384);

        return min(self::MAX_UPLOAD_KB * 1024, intdiv($remaining * 3, 4));
    }

    /** @param array<string, mixed> $attributes */
    public function saveProduct(Product $product, array $attributes, ?UploadedFile $image, bool $removeImage, ?string $encodedImage = null): void
    {
        $newPath = $encodedImage !== null
            ? $this->storeEncodedImage($encodedImage)
            : $image?->store('product-images', 'local');

        if ($newPath === false) {
            throw ValidationException::withMessages(['image' => 'The picture could not be saved. Please try uploading it again.']);
        }

        try {
            $oldPath = DB::transaction(function () use ($product, $attributes, $newPath, $removeImage): ?string {
                $product = $product->exists ? Product::query()->lockForUpdate()->whereKey($product->getKey())->firstOrFail() : $product;
                $oldPath = $product->image_path;
                $product->fill($attributes);

                if ($newPath !== null || $removeImage) {
                    $product->image_path = $newPath;
                    $product->image_key = null;
                }

                $product->save();

                return $oldPath !== $product->image_path ? $oldPath : null;
            }, 3);
        } catch (Throwable $exception) {
            $this->deleteFile($newPath);

            throw $exception;
        }

        $this->deleteFile($oldPath);
    }

    private function storeEncodedImage(string $encodedImage): string
    {
        $bytes = base64_decode($encodedImage, strict: true);

        if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_UPLOAD_KB * 1024) {
            throw ValidationException::withMessages(['image_data' => 'Choose a valid picture under 2 MB after resizing.']);
        }

        $image = @getimagesizefromstring($bytes);
        $extension = match ($image[2] ?? null) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };

        if ($image === false || $extension === null || $image[0] > self::MAX_DIMENSION || $image[1] > self::MAX_DIMENSION) {
            throw ValidationException::withMessages(['image_data' => 'Choose a JPEG, PNG, or WebP picture up to 4096 pixels per side.']);
        }

        $path = 'product-images/'.Str::random(40).'.'.$extension;

        if (! Storage::disk('local')->put($path, $bytes)) {
            throw ValidationException::withMessages(['image_data' => 'The server could not save the picture. Check that the app’s storage folder is writable.']);
        }

        return $path;
    }

    public function deleteProduct(Product $product): void
    {
        $path = DB::transaction(function () use ($product): ?string {
            $product = Product::query()->lockForUpdate()->whereKey($product->getKey())->firstOrFail();
            $path = $product->image_path;
            $product->delete();

            return $path;
        }, 3);

        $this->deleteFile($path);
    }

    private function deleteFile(?string $path): void
    {
        if ($path !== null) {
            Storage::disk('local')->delete($path);
        }
    }
}
