import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import ActionDialog from '@/components/pos/action-dialog';
import {
    encodeProductPicture,
    prepareProductPicture,
} from '@/components/pos/prepare-product-picture';
import type { PictureUpload } from '@/components/pos/prepare-product-picture';
import type { Choice, PageData } from '@/components/pos/types';
import {
    Empty,
    FormErrors,
    Modal,
    PageHeading,
    Pagination,
    ProductImage,
    SearchBox,
    Status,
    Table,
    usePos,
} from '@/components/pos/ui';

type Resource =
    | 'products'
    | 'categories'
    | 'customers'
    | 'suppliers'
    | 'registers';
type RecordData = {
    id: number;
    name: string;
    is_active: boolean;
    category?: Choice;
    ingredient_unit?: string | null;
    recipe_ingredients_exists?: boolean;
    [key: string]: unknown;
};
type Field = {
    key: string;
    label: string;
    type?: 'money' | 'number' | 'email' | 'select' | 'textarea';
    required?: boolean;
};
type Props = {
    resource: Resource;
    records: PageData<RecordData>;
    filters: { q: string };
    categories: Choice[];
    suppliers: Choice[];
    pictureUpload: PictureUpload | null;
};
const descriptions: Record<
    Resource,
    { title: string; single: string; description: string; fields: Field[] }
> = {
    products: {
        title: 'Products',
        single: 'product',
        description: 'Manage SKUs, prices, and register availability.',
        fields: [
            { key: 'sku', label: 'SKU', required: true },
            { key: 'barcode', label: 'Barcode' },
            {
                key: 'category_id',
                label: 'Category',
                type: 'select',
                required: true,
            },
            { key: 'supplier_id', label: 'Supplier', type: 'select' },
            {
                key: 'selling_price',
                label: 'Selling price',
                type: 'money',
                required: true,
            },
            {
                key: 'cost_price',
                label: 'Unit cost',
                type: 'money',
                required: true,
            },
            {
                key: 'minimum_stock',
                label: 'Low-stock threshold',
                type: 'number',
                required: true,
            },
            { key: 'description', label: 'Description', type: 'textarea' },
        ],
    },
    categories: {
        title: 'Categories',
        single: 'category',
        description: 'Organize products and the register filters.',
        fields: [
            { key: 'description', label: 'Description', type: 'textarea' },
        ],
    },
    customers: {
        title: 'Customers',
        single: 'customer',
        description: 'Manage customer details for receipts and order history.',
        fields: [
            { key: 'customer_code', label: 'Customer code (optional)' },
            { key: 'email', label: 'Email', type: 'email' },
            { key: 'phone', label: 'Phone' },
            { key: 'address', label: 'Address', type: 'textarea' },
        ],
    },
    suppliers: {
        title: 'Suppliers',
        single: 'supplier',
        description: 'Manage supplier contacts used on purchase orders.',
        fields: [
            { key: 'company_name', label: 'Company' },
            { key: 'email', label: 'Email', type: 'email' },
            { key: 'phone', label: 'Phone' },
            { key: 'address', label: 'Address', type: 'textarea' },
        ],
    },
    registers: {
        title: 'Registers',
        single: 'register',
        description: 'Set up tills and manage register availability.',
        fields: [
            { key: 'code', label: 'Register code', required: true },
            { key: 'location', label: 'Location' },
            { key: 'description', label: 'Description', type: 'textarea' },
        ],
    },
};

function Editor({
    resource,
    selected,
    categories,
    suppliers,
    pictureUpload,
    close,
}: Pick<Props, 'resource' | 'categories' | 'suppliers' | 'pictureUpload'> & {
    selected: RecordData | null;
    close: () => void;
}) {
    const definition = descriptions[resource];
    const fields: Field[] = [
        { key: 'name', label: 'Name', required: true },
        ...definition.fields,
    ];
    const defaults = Object.fromEntries(
        fields.map((field) => {
            const value = selected?.[field.key];
            const fallback =
                field.type === 'money' || field.type === 'number' ? '0' : '';
            return [
                field.key,
                typeof value === 'string' || typeof value === 'number'
                    ? String(value)
                    : fallback,
            ];
        }),
    );
    const form = useForm<Record<string, string | boolean | null>>({
        ...defaults,
        ...(resource === 'products' && !selected
            ? { ingredient_unit: '' }
            : {}),
        is_active: selected?.is_active ?? true,
        ...(resource === 'products'
            ? {
                  image_data: null,
                  remove_image: false,
                  ingredient_cost:
                      typeof selected?.ingredient_cost === 'string'
                          ? selected.ingredient_cost
                          : '',
              }
            : {}),
    });
    const url = `/catalog/${resource}`;
    const fileInput = useRef<HTMLInputElement>(null);
    const pictureRequest = useRef(0);
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);
    const [preparingPicture, setPreparingPicture] = useState(false);
    const [pictureError, setPictureError] = useState<string | null>(null);
    const [pictureResized, setPictureResized] = useState(false);
    const hasPicture = typeof form.data.image_data === 'string';
    const existingImage =
        typeof selected?.image_key === 'string' ? selected.image_key : null;
    const existingUrl =
        typeof selected?.image_url === 'string' ? selected.image_url : null;

    async function selectPicture(image: File) {
        if (!pictureUpload) {
            return;
        }

        const request = ++pictureRequest.current;
        setPreparingPicture(true);
        setPictureError(null);
        setPictureResized(false);
        form.clearErrors('image', 'image_data');

        try {
            const prepared = await prepareProductPicture(image, pictureUpload);
            const encoded = await encodeProductPicture(prepared);
            if (request === pictureRequest.current) {
                setPreviewUrl(URL.createObjectURL(prepared));
                setPictureResized(prepared !== image);
                form.setData((current) => ({
                    ...current,
                    image_data: encoded,
                    remove_image: false,
                }));
            }
        } catch (error) {
            if (request === pictureRequest.current) {
                if (fileInput.current) {
                    fileInput.current.value = '';
                }
                setPictureError(
                    error instanceof Error
                        ? error.message
                        : 'Could not prepare the picture. Try another file.',
                );
            }
        } finally {
            if (request === pictureRequest.current) {
                setPreparingPicture(false);
            }
        }
    }

    useEffect(
        () => () => {
            pictureRequest.current++;
        },
        [],
    );

    function fieldValue(key: string) {
        const value = form.data[key];
        return typeof value === 'string' ? value : '';
    }

    useEffect(() => {
        return () => {
            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
            }
        };
    }, [previewUrl]);

    return (
        <Modal
            open
            close={close}
            title={`${selected ? 'Edit' : 'Add'} ${definition.single}`}
        >
            <form
                className="pos-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (preparingPicture || pictureError) {
                        return;
                    }

                    const options = { preserveScroll: true, onSuccess: close };
                    if (resource === 'products') {
                        form.transform((data) =>
                            selected ? { ...data, _method: 'PUT' } : data,
                        );
                        form.post(selected ? `${url}/${selected.id}` : url, {
                            ...options,
                            forceFormData: true,
                        });
                    } else if (selected) {
                        form.put(`${url}/${selected.id}`, options);
                    } else {
                        form.post(url, options);
                    }
                }}
            >
                <div className="pos-field-grid">
                    {fields.map((field) => (
                        <label
                            key={field.key}
                            className={
                                field.type === 'textarea' ||
                                field.key === 'name'
                                    ? 'pos-field-wide'
                                    : undefined
                            }
                        >
                            {field.label}
                            {field.type === 'select' ? (
                                <select
                                    value={fieldValue(field.key)}
                                    required={field.required}
                                    onChange={(event) =>
                                        form.setData(
                                            field.key,
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">
                                        Select {field.label.toLowerCase()}
                                    </option>
                                    {(field.key === 'category_id'
                                        ? categories
                                        : suppliers
                                    ).map((choice) => (
                                        <option
                                            key={choice.id}
                                            value={choice.id}
                                        >
                                            {choice.name}
                                        </option>
                                    ))}
                                </select>
                            ) : field.type === 'textarea' ? (
                                <textarea
                                    maxLength={500}
                                    value={fieldValue(field.key)}
                                    onChange={(event) =>
                                        form.setData(
                                            field.key,
                                            event.target.value,
                                        )
                                    }
                                />
                            ) : (
                                <input
                                    required={field.required}
                                    value={fieldValue(field.key)}
                                    onChange={(event) =>
                                        form.setData(
                                            field.key,
                                            event.target.value,
                                        )
                                    }
                                    type={
                                        field.type === 'money'
                                            ? 'number'
                                            : field.type || 'text'
                                    }
                                    min={
                                        field.type === 'number' ||
                                        field.type === 'money'
                                            ? 0
                                            : undefined
                                    }
                                    step={
                                        field.type === 'money'
                                            ? '0.01'
                                            : undefined
                                    }
                                />
                            )}
                        </label>
                    ))}
                </div>
                {resource === 'products' && !selected && (
                    <label>
                        Stock unit
                        <select
                            value={fieldValue('ingredient_unit')}
                            onChange={(event) => {
                                form.setData(
                                    'ingredient_unit',
                                    event.target.value,
                                );
                                if (!event.target.value)
                                    form.setData('ingredient_cost', '');
                            }}
                        >
                            <option value="">Sellable product</option>
                            <option value="g">Ingredient · grams (g)</option>
                            <option value="ml">
                                Ingredient · millilitres (ml)
                            </option>
                            <option value="pc">Ingredient · pieces (pc)</option>
                        </select>
                        <small>
                            Ingredients are only used in recipes and inventory.
                            Recipe quantities, purchases, and adjustments use
                            this unit.
                        </small>
                    </label>
                )}
                {resource === 'products' &&
                    (selected?.ingredient_unit ||
                        form.data.ingredient_unit) && (
                        <label>
                            Recipe cost per{' '}
                            {String(
                                selected?.ingredient_unit ||
                                    form.data.ingredient_unit,
                            )}
                            <input
                                type="number"
                                min="0"
                                max="999999.999999"
                                step="0.000001"
                                value={fieldValue('ingredient_cost')}
                                onChange={(event) =>
                                    form.setData(
                                        'ingredient_cost',
                                        event.target.value,
                                    )
                                }
                            />
                            <small>
                                Optional. Enter the cost per stock unit,
                                including fractions of a cent. If blank, recipes
                                use the unit cost above.
                            </small>
                        </label>
                    )}
                {resource === 'products' && selected?.ingredient_unit && (
                    <p className="pos-muted">
                        Ingredient stock unit: {selected.ingredient_unit}
                    </p>
                )}
                {resource === 'products' && (
                    <div className="pos-photo-field">
                        <ProductImage
                            image={
                                form.data.remove_image ? null : existingImage
                            }
                            url={
                                hasPicture
                                    ? previewUrl
                                    : form.data.remove_image
                                      ? null
                                      : existingUrl
                            }
                            className="pos-photo-preview"
                        />
                        <div className="pos-photo-controls">
                            <label>
                                Product picture
                                <input
                                    ref={fileInput}
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    aria-describedby="product-picture-help"
                                    disabled={
                                        preparingPicture || form.processing
                                    }
                                    onChange={(event) => {
                                        const image = event.target.files?.[0];
                                        if (image) {
                                            void selectPicture(image);
                                        }
                                    }}
                                />
                            </label>
                            <p id="product-picture-help" className="pos-muted">
                                JPEG, PNG, or WebP. Large photos are resized
                                automatically.
                            </p>
                            {preparingPicture && (
                                <p className="pos-muted" role="status">
                                    Preparing picture…
                                </p>
                            )}
                            {pictureResized && (
                                <p className="pos-muted" role="status">
                                    Picture resized for upload.
                                </p>
                            )}
                            {pictureError && (
                                <button
                                    type="button"
                                    className="pos-text-link"
                                    onClick={() => setPictureError(null)}
                                >
                                    Dismiss upload error
                                </button>
                            )}
                            {(hasPicture ||
                                (!form.data.remove_image &&
                                    (existingImage || existingUrl))) && (
                                <button
                                    type="button"
                                    className="pos-text-link"
                                    onClick={() => {
                                        pictureRequest.current++;
                                        setPreparingPicture(false);
                                        setPictureError(null);
                                        setPictureResized(false);
                                        form.clearErrors('image', 'image_data');
                                        if (fileInput.current) {
                                            fileInput.current.value = '';
                                        }
                                        setPreviewUrl(null);
                                        form.setData({
                                            ...form.data,
                                            image_data: null,
                                            remove_image: Boolean(
                                                existingImage || existingUrl,
                                            ),
                                        });
                                    }}
                                >
                                    Remove picture
                                </button>
                            )}
                        </div>
                    </div>
                )}
                <label className="pos-check-label">
                    <input
                        type="checkbox"
                        checked={Boolean(form.data.is_active)}
                        onChange={(event) =>
                            form.setData('is_active', event.target.checked)
                        }
                    />{' '}
                    Active
                </label>
                <FormErrors
                    errors={{
                        ...form.errors,
                        ...(pictureError ? { image: pictureError } : {}),
                    }}
                />
                <div className="pos-form-footer">
                    <button
                        type="button"
                        className="pos-button"
                        onClick={close}
                    >
                        Cancel
                    </button>
                    <button
                        className="pos-button pos-primary"
                        disabled={
                            form.processing ||
                            preparingPicture ||
                            Boolean(pictureError)
                        }
                    >
                        Save {definition.single}
                    </button>
                </div>
            </form>
        </Modal>
    );
}

export default function Catalog(props: Props) {
    const { resource, records, filters } = props;
    const { can, format } = usePos();
    const { url } = usePage();
    const [editing, setEditing] = useState<RecordData | null | undefined>(() =>
        can(`create ${resource}`) &&
        new URLSearchParams(url.split('?')[1]).has('new')
            ? null
            : undefined,
    );
    const [deleting, setDeleting] = useState<RecordData | null>(null);
    const info = descriptions[resource];
    const isProduct = resource === 'products';
    const headers = [
        'Name',
        ...(isProduct
            ? ['Category', 'Price', 'Stock']
            : resource === 'customers'
              ? ['Email', 'Phone']
              : resource === 'suppliers'
                ? ['Company', 'Email']
                : resource === 'registers'
                  ? ['Code', 'Location']
                  : ['Description']),
        'Status',
        '',
    ];
    const field = (row: RecordData, key: string) => {
        const value = row[key];
        return typeof value === 'string' || typeof value === 'number'
            ? String(value)
            : '—';
    };

    return (
        <>
            <Head title={info.title} />
            <div className="pos-content">
                <PageHeading
                    title={info.title}
                    description={info.description}
                    action={
                        can(`create ${resource}`) && (
                            <button
                                type="button"
                                className="pos-button pos-primary"
                                onClick={() => setEditing(null)}
                            >
                                <Plus size={17} /> Add {info.single}
                            </button>
                        )
                    }
                />
                <section className="pos-surface">
                    <div className="pos-surface-heading">
                        <SearchBox
                            url={`/catalog/${resource}`}
                            initial={filters.q}
                            placeholder={`Search ${resource}…`}
                        />
                    </div>
                    {records.data.length ? (
                        <Table headers={headers}>
                            {records.data.map((row) => (
                                <tr key={row.id}>
                                    <td>
                                        <span className="pos-table-name">
                                            {isProduct && (
                                                <ProductImage
                                                    url={
                                                        typeof row.image_url ===
                                                        'string'
                                                            ? row.image_url
                                                            : null
                                                    }
                                                    image={
                                                        typeof row.image_key ===
                                                        'string'
                                                            ? row.image_key
                                                            : null
                                                    }
                                                />
                                            )}
                                            <span>
                                                <strong>{row.name}</strong>
                                                {(isProduct ||
                                                    resource ===
                                                        'customers') && (
                                                    <small>
                                                        {field(
                                                            row,
                                                            isProduct
                                                                ? 'sku'
                                                                : 'customer_code',
                                                        )}
                                                    </small>
                                                )}
                                            </span>
                                        </span>
                                    </td>
                                    {isProduct ? (
                                        <>
                                            <td>{row.category?.name ?? '—'}</td>
                                            <td>
                                                {row.ingredient_unit
                                                    ? 'Ingredient'
                                                    : format(
                                                          field(
                                                              row,
                                                              'selling_price',
                                                          ),
                                                      )}
                                            </td>
                                            <td>
                                                {row.recipe_ingredients_exists
                                                    ? 'Recipe'
                                                    : [
                                                          field(
                                                              row,
                                                              'stock_quantity',
                                                          ),
                                                          row.ingredient_unit,
                                                      ]
                                                          .filter(Boolean)
                                                          .join(' ')}
                                            </td>
                                        </>
                                    ) : resource === 'customers' ? (
                                        <>
                                            <td>{field(row, 'email')}</td>
                                            <td>{field(row, 'phone')}</td>
                                        </>
                                    ) : resource === 'suppliers' ? (
                                        <>
                                            <td>
                                                {field(row, 'company_name')}
                                            </td>
                                            <td>{field(row, 'email')}</td>
                                        </>
                                    ) : resource === 'registers' ? (
                                        <>
                                            <td>{field(row, 'code')}</td>
                                            <td>{field(row, 'location')}</td>
                                        </>
                                    ) : (
                                        <td className="max-w-80 truncate">
                                            {field(row, 'description')}
                                        </td>
                                    )}
                                    <td>
                                        <Status
                                            value={
                                                row.is_active
                                                    ? 'active'
                                                    : 'inactive'
                                            }
                                        />
                                    </td>
                                    <td>
                                        <div className="pos-table-actions">
                                            {resource === 'suppliers' &&
                                                can('view purchases') && (
                                                    <Link
                                                        href={`/catalog/suppliers/${row.id}/purchases`}
                                                        className="pos-text-link"
                                                        aria-label={`Purchase history for ${row.name}`}
                                                    >
                                                        Order history
                                                    </Link>
                                                )}
                                            {isProduct &&
                                                !row.ingredient_unit &&
                                                can('edit products') &&
                                                can('view inventory') && (
                                                    <Link
                                                        href={`/catalog/products/${row.id}/recipe`}
                                                        className="pos-text-link"
                                                        aria-label={`Recipe for ${row.name}`}
                                                    >
                                                        Recipe
                                                    </Link>
                                                )}
                                            {can(`edit ${resource}`) && (
                                                <button
                                                    type="button"
                                                    className="pos-icon-button"
                                                    aria-label={`Edit ${row.name}`}
                                                    onClick={() =>
                                                        setEditing(row)
                                                    }
                                                >
                                                    <Pencil size={15} />
                                                </button>
                                            )}
                                            {can(`delete ${resource}`) && (
                                                <button
                                                    type="button"
                                                    className="pos-icon-button pos-danger"
                                                    aria-label={`Delete ${row.name}`}
                                                    onClick={() =>
                                                        setDeleting(row)
                                                    }
                                                >
                                                    <Trash2 size={15} />
                                                </button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </Table>
                    ) : (
                        <Empty title={`No ${resource} found`}>
                            {filters.q ? 'Try a different search.' : undefined}
                        </Empty>
                    )}
                    <Pagination data={records} />
                </section>
            </div>
            {editing !== undefined && (
                <Editor
                    {...props}
                    selected={editing}
                    close={() => setEditing(undefined)}
                />
            )}
            {deleting && (
                <ActionDialog
                    action={`/catalog/${resource}/${deleting.id}`}
                    close={() => setDeleting(null)}
                    title={`Delete ${info.single}?`}
                    description={`${deleting.name} will be removed from the catalog.`}
                    button="Delete"
                    method="delete"
                    danger
                />
            )}
        </>
    );
}
