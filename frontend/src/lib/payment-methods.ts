/**
 * What the page needs to show the payment methods. Countries, networks, names and rules come from the API
 * (FeexPayCatalog): to add a network there, nothing changes here, except its logo when an official file exists.
 */
export type PaymentMethodType = "mobile_money" | "card" | "bank" | "country";
export type PaymentMethodDisplay = { code: string; name: string; type: PaymentMethodType; logos: string[] };
export type PaymentFlow = "phone" | "redirect" | "code" | "bank_transfer" | "bank_page";
export type PayCountry = {
  code: string; name: string; currency: string; amountMinor: number | null;
  /** Open, but it cannot be paid from right now. */
  unavailable?: boolean;
  dialCode: string | null; phonePattern: string | null; phoneExample: string | null;
  rate: { ngnPerThousandXof: string; date: string } | null;
  networks: { code: string; name: string; flow: PaymentFlow; ussd: string | null }[];
};

/** Files made from the official logos published by FeexPay, by brand. Without a file, the name is shown alone. */
const logos: Record<string, string> = Object.fromEntries(["mtn", "moov", "celtiis", "togocom", "wave", "orange", "djamo", "free"].map((brand) => [brand, `/images/payments/${brand}.png`]));
const bankLogo = "/images/payments/bank_transfer.png";
const flags = ["BJ", "NG", "TG", "CI", "SN", "BF", "CG"];

export function countryOption({ code, name }: PayCountry): PaymentMethodDisplay {
  return { code, name, type: "country", logos: flags.includes(code) ? [`/images/flags/${code.toLowerCase()}.svg`] : [] };
}

export function countryMethods(country: PayCountry): PaymentMethodDisplay[] {
  return country.networks.map(({ code, name, flow }) => {
    const isBank = flow === "bank_transfer" || flow === "bank_page";
    const logo = isBank ? bankLogo : logos[code.split("_")[0]];
    return { code, name, type: isBank ? "bank" : "mobile_money", logos: logo ? [logo] : [] };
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
