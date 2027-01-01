const rupee = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 });

export const formatRupees = (value: number | string | null | undefined) => rupee.format(Number(value ?? 0));

export const formatTime = (iso: string, timeZone = 'Asia/Kolkata') =>
    new Date(iso).toLocaleString('en-IN', { timeZone, day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

/** 330 -> "5 h 30 min", 0 -> "0 min". */
export const formatMinutes = (minutes: number) => {
    const h = Math.floor(minutes / 60);
    const m = Math.round(minutes % 60);
    if (!h) return `${m} min`;
    return m ? `${h} h ${m} min` : `${h} h`;
};
