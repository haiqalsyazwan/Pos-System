import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { Choice } from '@/components/pos/types';
import { Empty, FormErrors, PageHeading } from '@/components/pos/ui';

type Ingredient = Choice & {
    sku: string;
    ingredient_unit: string;
    stock_quantity: number;
    is_active: boolean;
};

type Line = { key: number; ingredient_id: string; quantity: string };

export default function Recipe({
    product,
    recipe,
    ingredients,
}: {
    product: Choice & { sku: string; stock_quantity: number };
    recipe: { ingredient_id: number; quantity: number }[];
    ingredients: Ingredient[];
}) {
    const [nextKey, setNextKey] = useState(recipe.length);
    const form = useForm({
        ingredients: recipe.map((line, key): Line => ({
            key,
            ingredient_id: String(line.ingredient_id),
            quantity: String(line.quantity),
        })),
    });

    function changeLine(key: number, change: Partial<Line>) {
        form.setData(
            'ingredients',
            form.data.ingredients.map((line) =>
                line.key === key ? { ...line, ...change } : line,
            ),
        );
    }

    return (
        <>
            <Head title={`Recipe · ${product.name}`} />
            <div className="pos-content">
                <div>
                    <Link href="/catalog/products" className="pos-button">
                        <ArrowLeft size={16} /> Products
                    </Link>
                </div>
                <PageHeading
                    title={`Recipe for ${product.name}`}
                    description={product.sku}
                />
                <section className="pos-surface pos-detail-card">
                    {!ingredients.length ? (
                        <Empty title="No ingredients yet">
                            <Link
                                className="pos-text-link"
                                href="/catalog/products?new"
                            >
                                Add a product with an ingredient stock unit
                            </Link>
                        </Empty>
                    ) : (
                        <form
                            className="pos-form"
                            onSubmit={(event) => {
                                event.preventDefault();
                                form.transform(({ ingredients }) => ({
                                    ingredients: ingredients.map(
                                        ({ ingredient_id, quantity }) => ({
                                            ingredient_id,
                                            quantity,
                                        }),
                                    ),
                                }));
                                form.put(
                                    `/catalog/products/${product.id}/recipe`,
                                    {
                                        preserveScroll: true,
                                    },
                                );
                            }}
                        >
                            <div>
                                <h2>Ingredients per serving</h2>
                                <p className="pos-muted">
                                    Each sale deducts these quantities. An empty
                                    recipe uses finished-product stock.
                                </p>
                            </div>
                            {recipe.length === 0 &&
                                product.stock_quantity > 0 && (
                                    <p className="pos-muted">
                                        Clear the remaining{' '}
                                        {product.stock_quantity} units of
                                        finished-product stock before saving a
                                        recipe.
                                    </p>
                                )}
                            {form.data.ingredients.map((line) => {
                                const ingredient = ingredients.find(
                                    (entry) =>
                                        String(entry.id) === line.ingredient_id,
                                );

                                return (
                                    <div
                                        key={line.key}
                                        className="pos-field-grid"
                                    >
                                        <label>
                                            Ingredient
                                            <select
                                                required
                                                value={line.ingredient_id}
                                                onChange={(event) =>
                                                    changeLine(line.key, {
                                                        ingredient_id:
                                                            event.target.value,
                                                    })
                                                }
                                            >
                                                <option value="">
                                                    Select ingredient
                                                </option>
                                                {ingredients.map((entry) => (
                                                    <option
                                                        key={entry.id}
                                                        value={entry.id}
                                                        disabled={form.data.ingredients.some(
                                                            (other) =>
                                                                other.key !==
                                                                    line.key &&
                                                                other.ingredient_id ===
                                                                    String(
                                                                        entry.id,
                                                                    ),
                                                        )}
                                                    >
                                                        {entry.name} ·{' '}
                                                        {entry.sku}
                                                        {entry.is_active
                                                            ? ''
                                                            : ' · inactive'}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <label>
                                            Quantity per serving
                                            {ingredient
                                                ? ` (${ingredient.ingredient_unit})`
                                                : ''}
                                            <input
                                                type="number"
                                                required
                                                min="1"
                                                max="99999"
                                                step="1"
                                                value={line.quantity}
                                                onChange={(event) =>
                                                    changeLine(line.key, {
                                                        quantity:
                                                            event.target.value,
                                                    })
                                                }
                                            />
                                        </label>
                                        <div className="pos-actions">
                                            <button
                                                type="button"
                                                className="pos-button"
                                                onClick={() =>
                                                    form.setData(
                                                        'ingredients',
                                                        form.data.ingredients.filter(
                                                            (other) =>
                                                                other.key !==
                                                                line.key,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 size={15} /> Remove
                                                ingredient
                                            </button>
                                            {ingredient && (
                                                <span className="pos-muted">
                                                    {ingredient.stock_quantity}{' '}
                                                    {ingredient.ingredient_unit}{' '}
                                                    on hand
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                );
                            })}
                            <div>
                                <button
                                    type="button"
                                    className="pos-button"
                                    disabled={
                                        form.data.ingredients.length >=
                                        Math.min(50, ingredients.length)
                                    }
                                    onClick={() => {
                                        form.setData('ingredients', [
                                            ...form.data.ingredients,
                                            {
                                                key: nextKey,
                                                ingredient_id: '',
                                                quantity: '1',
                                            },
                                        ]);
                                        setNextKey(nextKey + 1);
                                    }}
                                >
                                    <Plus size={16} /> Add ingredient
                                </button>
                            </div>
                            <FormErrors errors={form.errors} />
                            <div className="pos-form-footer">
                                <button
                                    className="pos-button pos-primary"
                                    disabled={form.processing || !form.isDirty}
                                >
                                    Save recipe
                                </button>
                            </div>
                        </form>
                    )}
                </section>
            </div>
        </>
    );
}
