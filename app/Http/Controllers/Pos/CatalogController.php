<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Register;
use App\Models\Supplier;
use App\Services\ProductImages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class CatalogController extends Controller
{
    public function __construct(private ProductImages $productImages) {}

    private const MODELS = [
        'products' => Product::class,
        'categories' => Category::class,
        'customers' => Customer::class,
        'suppliers' => Supplier::class,
        'registers' => Register::class,
    ];

    public function index(Request $request, string $resource): Response
    {
        Gate::authorize("view {$resource}");
        $query = self::MODELS[$resource]::query();
        $search = trim($request->string('q')->substr(0, 100)->toString());

        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($resource === 'products') {
            $query->with('category:id,name')->withExists('recipeIngredients');

            if (Gate::denies('edit products') && Gate::denies('view inventory')) {
                $query->select(['id', 'category_id', 'name', 'sku', 'barcode', 'selling_price', 'stock_quantity', 'image_key', 'image_path', 'is_active'])
                    ->where('is_active', true)->whereNull('ingredient_unit');
            }
        }

        return Inertia::render('pos/catalog', [
            'resource' => $resource,
            'records' => $query->orderBy('name')->paginate(20)->withQueryString(),
            'filters' => ['q' => $search],
            'categories' => Gate::allows('view categories') && $resource === 'products'
                ? Category::query()->orderBy('name')->get(['id', 'name']) : [],
            'suppliers' => Gate::allows('view suppliers') && $resource === 'products'
                ? Supplier::query()->orderBy('name')->get(['id', 'name']) : [],
            'pictureUpload' => $resource === 'products' ? [
                'maxBytes' => $this->productImages->browserUploadLimit(),
                'maxDimension' => ProductImages::MAX_DIMENSION,
            ] : null,
        ]);
    }

    public function store(Request $request, string $resource): RedirectResponse
    {
        Gate::authorize("create {$resource}");
        $model = new (self::MODELS[$resource]);
        $data = $this->validated($request, $resource, $model);

        if ($resource === 'customers') {
            $data['customer_code'] ??= 'C-'.Str::ulid();
        }

        $this->save($request, $model, $data);

        return to_route('pos.catalog', $resource)->with('notice', 'Record created.');
    }

    public function update(Request $request, string $resource, int $id): RedirectResponse
    {
        Gate::authorize("edit {$resource}");
        $model = self::MODELS[$resource]::query()->findOrFail($id);
        $data = $this->validated($request, $resource, $model);

        if ($resource === 'customers') {
            $data['customer_code'] ??= $model->getAttribute('customer_code');
        }

        $this->save($request, $model, $data);

        return back()->with('notice', 'Changes saved.');
    }

    public function destroy(string $resource, int $id): RedirectResponse
    {
        Gate::authorize("delete {$resource}");

        try {
            $model = self::MODELS[$resource]::query()->findOrFail($id);

            if ($model instanceof Product) {
                $this->productImages->deleteProduct($model);
            } else {
                $model->delete();
            }
        } catch (QueryException $exception) {
            if (! str_contains(strtolower($exception->getMessage()), 'foreign key constraint')) {
                throw $exception;
            }

            throw ValidationException::withMessages(['record' => 'This record is used in transaction history. Mark it inactive instead.']);
        }

        return to_route('pos.catalog', $resource)->with('notice', 'Record deleted.');
    }

    public function image(Product $product): HttpResponse
    {
        abort_unless($product->is_active || Gate::any(['edit products', 'view inventory']), 404);
        $path = $product->image_path;
        abort_if($path === null, 404);

        $mime = match (pathinfo($path, PATHINFO_EXTENSION)) {
            'jpeg', 'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => abort(404),
        };
        $picture = Storage::disk('local')->get($path);
        abort_if($picture === null, 404);

        return response($picture, 200, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /** @param array<string, mixed> $data */
    private function save(Request $request, Model $model, array $data): void
    {
        if ($model instanceof Product) {
            $encodedImage = $data['image_data'] ?? null;
            unset($data['image'], $data['image_data'], $data['remove_image']);
            $image = $request->file('image');
            $this->productImages->saveProduct($model, $data, $image instanceof UploadedFile ? $image : null,
                $request->boolean('remove_image'), is_string($encodedImage) ? $encodedImage : null);

            return;
        }

        $model->fill($data)->save();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, string $resource, Model $model): array
    {
        if ($resource === 'products' && $request->except(['_method', '_token']) === []) {
            throw ValidationException::withMessages([
                'product' => 'The server received an empty product form. Try saving again. If it only happens with a picture, try a smaller one.',
            ]);
        }

        $unique = fn (string $column) => Rule::unique($resource, $column)->ignore($model->getKey());
        $amount = ['required', 'numeric', 'decimal:0,2', 'between:0,999999.99'];
        $contact = [
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
        ];
        $rules = match ($resource) {
            'products' => [
                'category_id' => ['required', 'integer', 'exists:categories,id'],
                'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
                'ingredient_unit' => [$model->exists ? 'prohibited' : 'nullable', Rule::in(['g', 'ml', 'pc'])],
                'sku' => ['required', 'string', 'max:80', $unique('sku')],
                'barcode' => ['nullable', 'string', 'max:80', $unique('barcode')],
                'cost_price' => $amount,
                'ingredient_cost' => [
                    $model->getAttribute('ingredient_unit') || (! $model->exists && $request->filled('ingredient_unit')) ? 'nullable' : 'prohibited',
                    'numeric', 'decimal:0,6', 'between:0,999999.999999',
                ],
                'selling_price' => $amount,
                'minimum_stock' => ['required', 'integer', 'between:0,999999'],
                'description' => ['nullable', 'string', 'max:500'],
                'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.ProductImages::MAX_UPLOAD_KB,
                    'dimensions:max_width='.ProductImages::MAX_DIMENSION.',max_height='.ProductImages::MAX_DIMENSION],
                'image_data' => ['nullable', 'string', 'max:'.ProductImages::maxEncodedLength(), 'prohibits:image'],
                'remove_image' => ['sometimes', 'boolean'],
            ],
            'categories' => ['name' => ['required', 'string', 'max:160', $unique('name')], 'description' => ['nullable', 'string', 'max:500']],
            'customers' => [
                ...$contact,
                'email' => ['nullable', 'email', 'max:255', $unique('email')],
                'customer_code' => ['nullable', 'string', 'max:80', $unique('customer_code')],
            ],
            'suppliers' => [...$contact, 'company_name' => ['nullable', 'string', 'max:160']],
            'registers' => [
                'code' => ['required', 'string', 'max:80', $unique('code')],
                'location' => ['nullable', 'string', 'max:160'],
                'description' => ['nullable', 'string', 'max:500'],
            ],
            default => abort(404),
        };

        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'is_active' => ['required', 'boolean'],
            ...$rules,
        ], [
            'image.uploaded' => 'The server could not receive the picture. Try uploading a smaller JPEG, PNG, or WebP image.',
        ]);
    }
}
