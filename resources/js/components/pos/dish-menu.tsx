import { Search, UtensilsCrossed } from 'lucide-react';
import { useState } from 'react';
import { EmptyState, FilterPills } from '@/components/erp';
import { money } from '@/lib/format';
import { t } from '@/lib/i18n';
import type { ShownLine } from './order-lines';
import type { Dish } from './types';

const ALL = '';

/** The dishes as tiles: one tap adds one to the bill. */
export function DishMenu({
    dishes,
    lines,
    onTap,
}: {
    dishes: Dish[];
    lines: ShownLine[];
    onTap: (dish: Dish) => void;
}) {
    const [category, setCategory] = useState(ALL);
    const [search, setSearch] = useState('');
    const categories = [...new Set(dishes.map((dish) => dish.category))];
    const photos = dishes.some((dish) => dish.photo);
    const words = search.trim().toLowerCase();
    const shown = dishes.filter((dish) =>
        words
            ? dish.name.toLowerCase().includes(words)
            : category === ALL || dish.category === category,
    );
    const onBill = new Map<string, number>();
    for (const line of lines) {
        if (line.kitchen_status !== 'Void') {
            onBill.set(
                line.menu_item_id,
                (onBill.get(line.menu_item_id) ?? 0) + Number(line.qty),
            );
        }
    }
    return (
        <section className="pos-menu" aria-label={t('Menu')}>
            <div className="pos-find">
                <label className="pos-search">
                    <Search aria-hidden="true" />
                    <span className="sr-only">{t('Search dishes')}</span>
                    <input
                        type="search"
                        className="hr-input"
                        placeholder={t('Search dishes…')}
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                </label>
                {categories.length > 1 && !words && (
                    <FilterPills
                        label={t('Category')}
                        active={category}
                        onChange={setCategory}
                        items={[
                            { key: ALL, label: t('All') },
                            ...categories.map((name) => ({
                                key: name,
                                label: name,
                            })),
                        ]}
                    />
                )}
            </div>
            {shown.length === 0 ? (
                <EmptyState>
                    {dishes.length === 0
                        ? t(
                              'No dish can be ordered now. Add dishes in Menu and tables.',
                          )
                        : t('No dish has that name.')}
                </EmptyState>
            ) : (
                <div className="pos-dishes">
                    {shown.map((dish) => {
                        const count = onBill.get(dish.menu_item_id) ?? 0;
                        return (
                            <button
                                key={dish.menu_item_id}
                                type="button"
                                className="pos-dish"
                                aria-label={t('Add :dish, :price', {
                                    dish: dish.name,
                                    price: money(dish.price),
                                })}
                                onClick={() => onTap(dish)}
                            >
                                {dish.photo ? (
                                    <img
                                        src={dish.photo}
                                        alt=""
                                        loading="lazy"
                                        decoding="async"
                                    />
                                ) : (
                                    photos && (
                                        <i>
                                            <UtensilsCrossed aria-hidden="true" />
                                        </i>
                                    )
                                )}
                                <span>{dish.name}</span>
                                <small>{money(dish.price)}</small>
                                {count > 0 && <b aria-hidden="true">{count}</b>}
                            </button>
                        );
                    })}
                </div>
            )}
        </section>
    );
}
