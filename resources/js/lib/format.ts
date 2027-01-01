const rupee = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 });

export const formatRupees = (value: number | string | null | undefined) => rupee.format(Number(value ?? 0));

const rupeePaise = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' });

/** For cash counts, where paise matter: 480.5 -> "₹480.50", 480 -> "₹480". */
export const formatRupeesExact = (value: number | string) => (Number(value) % 1 ? rupeePaise : rupee).format(Number(value));

export const formatTime = (iso: string, timeZone = 'Asia/Kolkata') =>
    new Date(iso).toLocaleString('en-IN', { timeZone, day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

/** "1:35 pm" */
export const formatClock = (iso: string, timeZone = 'Asia/Kolkata') =>
    new Date(iso).toLocaleTimeString('en-IN', { timeZone, hour: 'numeric', minute: '2-digit' });

/** "2027-01-01" -> "Fri, 1 Jan". The date is already a local day, so no time zone shift. */
export const formatDay = (day: string) =>
    new Date(`${day}T00:00:00Z`).toLocaleDateString('en-IN', { timeZone: 'UTC', weekday: 'short', day: 'numeric', month: 'short' });

/** "2027-01-01" -> "1 Jan". */
export const formatShortDay = (day: string) =>
    new Date(`${day}T00:00:00Z`).toLocaleDateString('en-IN', { timeZone: 'UTC', day: 'numeric', month: 'short' });

/** "2027-01" -> "Jan 2027". */
export const formatMonth = (month: string) =>
    new Date(`${month}-01T00:00:00Z`).toLocaleDateString('en-IN', { timeZone: 'UTC', month: 'short', year: 'numeric' });

/** 0 -> "12 am", 15 -> "3 pm". */
export const formatHour = (hour: number) => `${hour % 12 || 12} ${hour < 12 ? 'am' : 'pm'}`;

/** 330 -> "5 h 30 min", 0 -> "0 min". */
export const formatMinutes = (minutes: number) => {
    const h = Math.floor(minutes / 60);
    const m = Math.round(minutes % 60);
    if (!h) return `${m} min`;
    return m ? `${h} h ${m} min` : `${h} h`;
};
