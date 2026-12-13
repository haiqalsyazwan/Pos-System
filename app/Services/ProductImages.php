<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductImages
{
    /** @param array<string, mixed> $attributes */
    public function saveProduct(Product $product, array $attributes, ?UploadedFile $image, bool $removeImage): void
    {
        $newPath = $image ? $image->store('product-images', 'local') : null;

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
