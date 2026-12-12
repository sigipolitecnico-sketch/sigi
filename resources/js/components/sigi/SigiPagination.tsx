import { Link } from '@inertiajs/react';

export interface SigiPaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface SigiPaginationProps {
    currentPage: number;
    lastPage: number;
    from: number | null;
    to: number | null;
    total: number;
    links: SigiPaginationLink[];
    preserveState?: boolean;
}

function limpiarEtiquetaPaginacion(label: string): string {
    return label
        .replace(/&laquo;\s*/g, '')
        .replace(/\s*&raquo;/g, '')
        .replace(/Previous/i, 'Anterior')
        .replace(/Next/i, 'Siguiente')
        .trim();
}

export function SigiPagination({ lastPage, from, to, total, links, preserveState = false }: SigiPaginationProps) {
    if (total === 0) {
        return null;
    }

    return (
        <div className="text-mute flex flex-col gap-3 pt-2 text-[13px] sm:flex-row sm:items-center sm:justify-between">
            <p>
                Mostrando <span className="text-ink font-semibold">{from ?? 0}</span> a <span className="text-ink font-semibold">{to ?? 0}</span> de{' '}
                <span className="text-ink font-semibold">{total}</span> registros
            </p>

            {lastPage > 1 && (
                <nav aria-label="Paginación" className="flex flex-wrap items-center gap-1.5">
                    {links.map((link, idx) => {
                        const etiqueta = limpiarEtiquetaPaginacion(link.label);

                        if (!link.url) {
                            return (
                                <span
                                    key={`${etiqueta}-${idx}`}
                                    className="border-line bg-surface text-mute rounded-lg border px-3 py-1.5 text-[13px] opacity-50"
                                >
                                    {etiqueta}
                                </span>
                            );
                        }

                        return (
                            <Link
                                key={`${etiqueta}-${idx}`}
                                href={link.url}
                                preserveScroll
                                preserveState={preserveState}
                                className={`rounded-lg border px-3 py-1.5 text-[13px] font-medium transition-colors ${
                                    link.active ? 'border-wine bg-wine text-wine-ink' : 'border-line bg-surface text-ink hover:bg-tint'
                                }`}
                            >
                                {etiqueta}
                            </Link>
                        );
                    })}
                </nav>
            )}
        </div>
    );
}
