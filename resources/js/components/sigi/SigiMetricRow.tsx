import { LucideIcon } from 'lucide-react';
import { useId } from 'react';

export interface SigiMetricItem {
    label: string;
    value: string | number;
    detail?: string;
    tone?: 'default' | 'ok' | 'info' | 'deuda' | 'pendiente';
    icon?: LucideIcon;
}

export interface SigiMetricRowProps {
    items: SigiMetricItem[];
}

interface MetricPalette {
    stroke: string;
    fillTop: string;
    fillBottom: string;
    dot: string;
}

const PALETTES: Record<'blue' | 'emerald' | 'amber' | 'crimson', MetricPalette> = {
    blue: {
        stroke: '#0070F3',
        fillTop: 'rgba(0, 112, 243, 0.16)',
        fillBottom: 'rgba(0, 112, 243, 0.01)',
        dot: '#2E8BFF',
    },
    emerald: {
        stroke: '#10B981',
        fillTop: 'rgba(16, 185, 129, 0.15)',
        fillBottom: 'rgba(16, 185, 129, 0.01)',
        dot: '#10B981',
    },
    amber: {
        stroke: '#F5A623',
        fillTop: 'rgba(245, 166, 35, 0.16)',
        fillBottom: 'rgba(245, 166, 35, 0.01)',
        dot: '#F5A623',
    },
    crimson: {
        stroke: '#E5484D',
        fillTop: 'rgba(229, 72, 77, 0.16)',
        fillBottom: 'rgba(229, 77, 77, 0.01)',
        dot: '#E5484D',
    },
};

const DEFAULT_ROTATION: Array<keyof typeof PALETTES> = ['blue', 'emerald', 'amber', 'crimson'];

/**
 * Cuatro siluetas escalonadas decorativas distintas inspiradas en Vercel Observability.
 * No representan datos: actúan como arte geométrico de fondo en cada tarjeta.
 */
const STEPPED_SILHOUETTES: Array<{ strokePath: string; areaPath: string }> = [
    {
        strokePath: 'M0,52 H22 V44 H44 V48 H66 V36 H88 V42 H112 V26 H136 V20 H162 V28 H186 V16 H212 V24 H238 V14 H264 V22 H292 V18 H320',
        areaPath: 'M0,52 H22 V44 H44 V48 H66 V36 H88 V42 H112 V26 H136 V20 H162 V28 H186 V16 H212 V24 H238 V14 H264 V22 H292 V18 H320 V72 H0 Z',
    },
    {
        strokePath: 'M0,48 H26 V40 H52 V45 H78 V32 H104 V24 H130 V30 H156 V18 H184 V25 H210 V15 H238 V20 H266 V12 H294 V19 H320',
        areaPath: 'M0,48 H26 V40 H52 V45 H78 V32 H104 V24 H130 V30 H156 V18 H184 V25 H210 V15 H238 V20 H266 V12 H294 V19 H320 V72 H0 Z',
    },
    {
        strokePath: 'M0,54 H24 V46 H48 V50 H74 V38 H100 V44 H126 V30 H152 V36 H178 V22 H204 V32 H232 V18 H260 V28 H288 V22 H320',
        areaPath: 'M0,54 H24 V46 H48 V50 H74 V38 H100 V44 H126 V30 H152 V36 H178 V22 H204 V32 H232 V18 H260 V28 H288 V22 H320 V72 H0 Z',
    },
    {
        strokePath: 'M0,56 H28 V50 H56 V42 H84 V48 H112 V36 H140 V44 H168 V28 H196 V38 H224 V20 H252 V32 H284 V24 H320',
        areaPath: 'M0,56 H28 V50 H56 V42 H84 V48 H112 V36 H140 V44 H168 V28 H196 V38 H224 V20 H252 V32 H284 V24 H320 V72 H0 Z',
    },
];

function resolverPaleta(tone: SigiMetricItem['tone'], idx: number): MetricPalette {
    if (tone === 'info') return PALETTES.blue;
    if (tone === 'ok') return PALETTES.emerald;
    if (tone === 'pendiente') return PALETTES.amber;
    if (tone === 'deuda') return PALETTES.crimson;
    return PALETTES[DEFAULT_ROTATION[idx % DEFAULT_ROTATION.length]];
}

export function SigiMetricRow({ items }: SigiMetricRowProps) {
    const baseId = useId();
    const visible = items.slice(0, 4);

    return (
        <section className={`grid grid-cols-1 gap-4 sm:grid-cols-2 ${visible.length === 3 ? 'sm:grid-cols-3' : 'lg:grid-cols-4'}`}>
            {visible.map((item, idx) => {
                const palette = resolverPaleta(item.tone, idx);
                const silhouette = STEPPED_SILHOUETTES[idx % STEPPED_SILHOUETTES.length];
                const gradId = `${baseId}-grad-${idx}`;

                return (
                    <div
                        key={`${item.label}-${idx}`}
                        className="border-line bg-surface relative flex min-h-[128px] flex-col justify-between overflow-hidden rounded-xl border p-5"
                    >
                        {/* Dibujo decorativo escalonado difuminado de fondo */}
                        <svg
                            aria-hidden="true"
                            viewBox="0 0 320 72"
                            preserveAspectRatio="none"
                            className="pointer-events-none absolute inset-x-0 bottom-0 h-[64px] w-full opacity-45 blur-[2.5px] dark:opacity-35"
                        >
                            <defs>
                                <linearGradient id={gradId} x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stopColor={palette.fillTop} />
                                    <stop offset="100%" stopColor={palette.fillBottom} />
                                </linearGradient>
                            </defs>
                            <path d={silhouette.areaPath} fill={`url(#${gradId})`} />
                            <path
                                d={silhouette.strokePath}
                                fill="none"
                                stroke={palette.stroke}
                                strokeOpacity="0.6"
                                strokeWidth="1.25"
                                vectorEffect="non-scaling-stroke"
                            />
                        </svg>

                        <div className="relative z-10 flex items-center justify-between gap-2">
                            <p className="text-ink text-[13px] font-medium dark:text-white">{item.label}</p>
                            <span aria-hidden="true" style={{ backgroundColor: palette.dot }} className="h-2 w-2 shrink-0 rounded-[2px]" />
                        </div>

                        <div className="relative z-10 mt-3">
                            <p className="text-ink text-[30px] leading-none font-semibold tracking-tight tabular-nums dark:text-white">
                                {item.value}
                            </p>
                            {item.detail && <p className="text-ink/90 mt-2 text-[12px] font-medium dark:text-white">{item.detail}</p>}
                        </div>
                    </div>
                );
            })}
        </section>
    );
}
