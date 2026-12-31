/**
 * Display data of the payment methods. The API decides which codes are available; this list only gives their
 * name, logo and group. To add a network, add one line here: the layout does not change.
 * `logos` are official files stored in /public. Without a file, the name is shown alone.
 */
export type PaymentMethodType = "mobile_money" | "card";
export type PaymentMethodDisplay = { code: string; name: string; type: PaymentMethodType; logos: string[] };

const paymentMethods: PaymentMethodDisplay[] = [
  { code: "mtn", name: "MTN MoMo", type: "mobile_money", logos: ["/images/payments/mtn.png"] },
  { code: "moov", name: "Moov Money", type: "mobile_money", logos: ["/images/payments/moov.png"] },
  { code: "celtiis_bj", name: "Celtiis Cash", type: "mobile_money", logos: ["/images/payments/celtiis.png"] },
  { code: "card", name: "Visa / Mastercard", type: "card", logos: [] },
];

/** Keeps the methods that the API declares available, in the order of the list above. */
export function availablePaymentMethods(codes: string[]): PaymentMethodDisplay[] {
  return paymentMethods.filter((method) => codes.includes(method.code));
}
