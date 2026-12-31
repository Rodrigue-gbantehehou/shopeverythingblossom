/**
 * What the page needs to show the payment methods. Countries, networks, names and rules come from the API
 * (FeexPayCatalog): to add a network there, nothing changes here, except its logo when an official file exists.
 */
export type PaymentMethodType = "mobile_money" | "card" | "bank";
export type PaymentMethodDisplay = { code: string; name: string; type: PaymentMethodType; logos: string[] };
export type PaymentFlow = "phone" | "redirect" | "code" | "bank_transfer" | "bank_page";
export type PayCountry = {
  code: string; name: string; currency: string; amountMinor: number;
  dialCode: string | null; phonePattern: string | null; phoneExample: string | null;
  rate: { ngnPerThousandXof: string; date: string } | null;
  networks: { code: string; name: string; flow: PaymentFlow; ussd: string | null }[];
};

/** Official files stored in /public, by brand. Without a file, the name is shown alone. */
const logos: Record<string, string> = { mtn: "/images/payments/mtn.png", moov: "/images/payments/moov.png", celtiis: "/images/payments/celtiis.png" };

export function countryMethods(country: PayCountry): PaymentMethodDisplay[] {
  return country.networks.map(({ code, name, flow }) => {
    const logo = logos[code.split("_")[0]];
    return { code, name, type: flow === "bank_transfer" || flow === "bank_page" ? "bank" : "mobile_money", logos: logo ? [logo] : [] };
  });
}

export const cardMethod: PaymentMethodDisplay = { code: "card", name: "Visa / Mastercard", type: "card", logos: [] };

/** `pattern` of the phone field, from the national format sent by the API such as "0\d{9}". Spaces, dots and dashes are allowed. */
export function phoneInputPattern(country: PayCountry): string | undefined {
  if (!country.dialCode || !country.phonePattern) return undefined;
  const digits = (country.phonePattern.match(/\\d\{\d+\}|\d/g) ?? [])
    .map((part) => part.startsWith("\\d") ? `(?:[\\s.\\-]*[0-9])${part.slice(2)}` : `[\\s.\\-]*${part}`).join("");
  return `\\s*(?:(?:\\+|00)?${country.dialCode})?${digits}\\s*`;
}

/** Payment pages documented by FeexPay. The API already checks the exact host of each network; this is a second lock. */
const paymentHosts = ["feexpay.me", "checkout.korapay.com", "pay.wave.com", "pay.moov.com", "pay.djamo.com", "mpayment.orange-money.com", "sugu.orange-sonatel.com"];

export function isPaymentPage(value: string) {
  try {
    const url = new URL(value);
    return url.protocol === "https:" && !url.username && !url.port && (paymentHosts.includes(url.hostname) || url.hostname.endsWith(".feexpay.me"));
  } catch { return false; }
}
