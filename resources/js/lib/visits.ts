export const visitStatusLabels = { inside: 'Inside', exited: 'Exited', closed_no_exit: 'Closed, no exit', cancelled: 'Cancelled' };
export type VisitStatus = keyof typeof visitStatusLabels;

export const paymentMethodLabels = { cash: 'Cash', upi: 'GPay / UPI', online: 'Online' };
export type PaymentMethod = keyof typeof paymentMethodLabels;
