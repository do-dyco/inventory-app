import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Search } from 'lucide-react';
import { useState } from 'react';

/** Clamp a page number into [1, pages]. */
export function clampPage(page: number, pages: number): number {
    return Math.min(Math.max(1, page), Math.max(1, pages));
}

/** Slice rows for a page, clamping the page into range. */
export function slicePage<T>(rows: T[], page: number, pageSize: number): T[] {
    const pages = Math.max(1, Math.ceil(rows.length / pageSize));
    const p = clampPage(page, pages);
    return rows.slice((p - 1) * pageSize, p * pageSize);
}

/**
 * Client-side search + optional facet filter + pagination over
 * already-loaded rows. Matching is the page's concern (pass a
 * null-safe matcher); `facet` derives the filter dropdown values.
 */
export function useDataTable<T>(
    rows: T[],
    match: (row: T, query: string) => boolean,
    facet?: (row: T) => string,
    initialPageSize = 25,
) {
    const [query, setQuery] = useState('');
    const [filter, setFilter] = useState('');
    const [page, setPage] = useState(1);
    const [pageSize, setPageSize] = useState(initialPageSize);
    const term = query.trim().toLowerCase();
    const filtered = rows.filter(
        (row) =>
            (!term || match(row, term)) && (!filter || facet?.(row) === filter),
    );
    const pages = Math.max(1, Math.ceil(filtered.length / pageSize));
    const current = clampPage(page, pages);

    return {
        query,
        filter,
        page: current,
        pages,
        pageSize,
        setPage,
        setQuery: (value: string) => {
            setQuery(value);
            setPage(1);
        },
        setFilter: (value: string) => {
            setFilter(value);
            setPage(1);
        },
        setPageSize: (value: number) => {
            setPageSize(value);
            setPage(1);
        },
        options: facet
            ? [...new Set(rows.map(facet).filter(Boolean))].sort()
            : [],
        total: filtered.length,
        rows: slicePage(filtered, current, pageSize),
        hasQuery: Boolean(term || filter),
    };
}

export type Page<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
    from: number | null;
    to: number | null;
};

export type TableFilters = { search: string; filter: string };

export function FilterSelect({
    label,
    options,
    value,
    onChange,
}: {
    label: string;
    options: string[];
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <select
            aria-label={label}
            value={value}
            onChange={(e) => onChange(e.target.value)}
            className="h-11 max-w-full rounded-lg border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <option value="">{label}: Semua</option>
            {options.map((option) => (
                <option key={option} value={option}>
                    {option}
                </option>
            ))}
        </select>
    );
}

export function DataTableToolbar({
    search,
    onSearch,
    placeholder = 'Cari…',
    children,
}: {
    search: string;
    onSearch: (value: string) => void;
    placeholder?: string;
    children?: React.ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-center gap-3 px-5 py-4">
            <div className="relative w-full sm:w-72">
                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-gray-400" />
                <Input
                    type="search"
                    aria-label="Cari di tabel"
                    placeholder={placeholder}
                    className="h-11 pl-9"
                    value={search}
                    onChange={(e) => onSearch(e.target.value)}
                />
            </div>
            {children}
        </div>
    );
}

export function ClientTableToolbar<T>({
    table,
    placeholder,
    label,
}: {
    table: ReturnType<typeof useDataTable<T>>;
    placeholder: string;
    label: string;
}) {
    return (
        <DataTableToolbar
            search={table.query}
            onSearch={table.setQuery}
            placeholder={placeholder}
        >
            {table.options.length > 0 && (
                <FilterSelect
                    label={label}
                    options={table.options}
                    value={table.filter}
                    onChange={table.setFilter}
                />
            )}
            {table.hasQuery && (
                <Button
                    variant="ghost"
                    type="button"
                    onClick={() => {
                        table.setQuery('');
                        table.setFilter('');
                    }}
                >
                    Reset
                </Button>
            )}
        </DataTableToolbar>
    );
}

export function ServerTableToolbar({
    filters,
    prefix = '',
    placeholder,
    label,
    options = [],
    date = false,
}: {
    filters: TableFilters;
    prefix?: string;
    placeholder: string;
    label: string;
    options?: string[];
    date?: boolean;
}) {
    const [search, setSearch] = useState(filters.search);
    const [filter, setFilter] = useState(filters.filter);
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                visitTable(prefix, { search, filter });
            }}
        >
            <DataTableToolbar
                search={search}
                onSearch={setSearch}
                placeholder={placeholder}
            >
                {date ? (
                    <label className="flex items-center gap-2 text-sm">
                        {label}
                        <Input
                            type="date"
                            value={filter}
                            onChange={(e) => setFilter(e.target.value)}
                        />
                    </label>
                ) : (
                    <FilterSelect
                        label={label}
                        options={options}
                        value={filter}
                        onChange={setFilter}
                    />
                )}
                <Button type="submit" variant="outline" className="h-11">
                    Terapkan
                </Button>
                {(search || filter || filters.search || filters.filter) && (
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={() => {
                            setSearch('');
                            setFilter('');
                            visitTable(prefix, { search: '', filter: '' });
                        }}
                    >
                        Reset
                    </Button>
                )}
            </DataTableToolbar>
        </form>
    );
}

export function visitTable(
    prefix: string,
    filters: TableFilters,
    page = 1,
): void {
    const url = new URL(window.location.href);
    for (const [key, value] of Object.entries({
        ...filters,
        page: page > 1 ? String(page) : '',
    })) {
        if (value.trim()) url.searchParams.set(prefix + key, value.trim());
        else url.searchParams.delete(prefix + key);
    }
    router.get(
        url.pathname + url.search,
        {},
        {
            preserveState: true,
            preserveScroll: true,
        },
    );
}

export function ServerTablePager<T>({
    data,
    filters,
    prefix = '',
}: {
    data: Page<T>;
    filters: TableFilters;
    prefix?: string;
}) {
    return (
        <DataTablePager
            page={data.current_page}
            pages={data.last_page}
            total={data.total}
            from={data.from ?? 0}
            to={data.to ?? 0}
            onPage={(page) => visitTable(prefix, filters, page)}
        />
    );
}

export function DataTablePager({
    page,
    pages,
    total,
    from,
    to,
    onPage,
    pageSize,
    onPageSize,
}: {
    page: number;
    pages: number;
    total: number;
    from?: number | null;
    to?: number | null;
    onPage: (page: number) => void;
    pageSize?: number;
    onPageSize?: (size: number) => void;
}) {
    const first = from ?? (total === 0 ? 0 : (page - 1) * (pageSize ?? 1) + 1);
    const last = to ?? Math.min(page * (pageSize ?? 1), total);
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-5 py-3 dark:border-gray-800">
            <p
                className="text-sm text-gray-500 dark:text-gray-400"
                aria-live="polite"
            >
                Menampilkan {first}–{last} dari {total} baris
            </p>
            <div className="flex flex-wrap items-center gap-2">
                {onPageSize != null && pageSize != null && (
                    <select
                        aria-label="Baris per halaman"
                        value={pageSize}
                        onChange={(e) => onPageSize(Number(e.target.value))}
                        className="h-11 rounded-lg border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        {[10, 25, 50].map((n) => (
                            <option key={n} value={n}>
                                {n} / halaman
                            </option>
                        ))}
                    </select>
                )}
                <Button
                    type="button"
                    variant="outline"
                    className="h-11"
                    disabled={page <= 1}
                    onClick={() => onPage(page - 1)}
                >
                    Sebelumnya
                </Button>
                <span className="text-sm text-gray-600 dark:text-gray-400">
                    Hal. {page} / {pages}
                </span>
                <Button
                    type="button"
                    variant="outline"
                    className="h-11"
                    disabled={page >= pages}
                    onClick={() => onPage(page + 1)}
                >
                    Berikutnya
                </Button>
            </div>
        </div>
    );
}

export function TableEmpty({
    colSpan,
    hasQuery,
}: {
    colSpan: number;
    hasQuery: boolean;
}) {
    return (
        <tr>
            <td
                colSpan={colSpan}
                className="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400"
            >
                {hasQuery
                    ? 'Tidak ada baris yang cocok dengan pencarian atau filter.'
                    : 'Belum ada data.'}
            </td>
        </tr>
    );
}
