/** Centavos to "₱3,773.30". */
export function peso(centavos: number): string {
    const sign = centavos < 0 ? '-' : '';
    const abs = Math.abs(centavos);

    return `${sign}₱${Math.floor(abs / 100).toLocaleString('en-US')}.${String(abs % 100).padStart(2, '0')}`;
}

/** Thousandths to "2.5" / "1,240". */
export function qty(milli: number): string {
    const sign = milli < 0 ? '-' : '';
    const abs = Math.abs(milli);
    const frac = String(abs % 1000).padStart(3, '0').replace(/0+$/, '');

    return `${sign}${Math.floor(abs / 1000).toLocaleString('en-US')}${frac ? '.' + frac : ''}`;
}
