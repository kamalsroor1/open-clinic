const egp = new Intl.NumberFormat('en-US', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});

/** Money is stored in piasters (100 = 1 EGP). */
export function money(piasters: number | null | undefined): string {
    if (piasters === null || piasters === undefined) {
        return '—';
    }

    return `${egp.format(piasters / 100)} ج.م`;
}

export function count(n: number): string {
    return new Intl.NumberFormat('en-US').format(n);
}

/** Phone numbers are LTR inside RTL text. */
export function ltr(text: string | null | undefined): string {
    return text ? `⁦${text}⁩` : '—';
}
