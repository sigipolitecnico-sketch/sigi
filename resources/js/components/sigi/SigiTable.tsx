import { HTMLAttributes, ReactNode, TdHTMLAttributes, ThHTMLAttributes } from 'react';

export function SigiTable({ children, className = '', ...props }: HTMLAttributes<HTMLTableElement>) {
    return (
        <div className="border-line bg-surface w-full overflow-x-auto rounded-xl border shadow-2xs">
            <table className={`w-full border-collapse text-left text-[13.5px] ${className}`.trim()} {...props}>
                {children}
            </table>
        </div>
    );
}

export function SigiThead({ children, className = '', ...props }: HTMLAttributes<HTMLTableSectionElement>) {
    return (
        <thead className={`border-line bg-tint/70 border-b ${className}`.trim()} {...props}>
            {children}
        </thead>
    );
}

export function SigiTh({ children, className = '', ...props }: ThHTMLAttributes<HTMLTableCellElement>) {
    return (
        <th className={`text-mute px-4 py-3 text-[12px] font-semibold tracking-wide uppercase ${className}`.trim()} {...props}>
            {children}
        </th>
    );
}

export function SigiTd({ children, className = '', ...props }: TdHTMLAttributes<HTMLTableCellElement>) {
    return (
        <td className={`border-line text-ink border-b px-4 py-3.5 align-middle ${className}`.trim()} {...props}>
            {children}
        </td>
    );
}

export function SigiEmptyRow({ colSpan, children }: { colSpan: number; children: ReactNode }) {
    return (
        <tr>
            <td colSpan={colSpan} className="text-mute px-4 py-10 text-center text-[13.5px]">
                {children}
            </td>
        </tr>
    );
}
