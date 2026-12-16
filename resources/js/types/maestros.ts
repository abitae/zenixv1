export type EnlacePagina = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginado<T> = {
    data: T[];
    links: EnlacePagina[];
    current_page: number;
    last_page: number;
    per_page: number;
    from: number | null;
    to: number | null;
    total: number;
};

export type FiltrosBase = {
    q: string;
    estado: string;
    sort: string;
    dir: 'asc' | 'desc';
    per_page: number;
};

export type Columna = {
    key: string;
    label: string;
    /** true: ordena por key; string: ordena por esa columna. */
    sortable?: boolean | string;
    align?: 'left' | 'right' | 'center';
    class?: string;
};

export type Opcion = {
    value: string | number | null;
    label: string;
};

export type Ref = { id: number; nombre: string };
