"use client";

import Image from "next/image";
import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { formatPrice, resolveProductImage } from "@/lib/catalog";
import { useCart, type Cart } from "@/lib/cart";
import { getMessages, type Locale } from "@/lib/i18n";
import { useMarket } from "@/lib/market";
import { useSession } from "@/lib/session";
import styles from "./checkout-screen.module.css";

type CheckoutQuote = {
  cart: Cart | null;
  checkout: {
    available: boolean;
    itemsValid: boolean;
    shipping: { configured: boolean; pricing: string; amountMinor: number | null; currency: string | null };
    payableTotals: { currency: string; amountMinor: number }[] | null;
    blockers: string[];
  };
};
type Address = {
  id: string;
  label: string;
  recipientName: string;
  phone: string;
  countryCode: string;
  city: string;
  region: string | null;
  addressLine1: string;
  addressLine2: string | null;
  postalCode: string | null;
  defaultShipping: boolean;
};
type AddressDraft = Omit<Address, "id" | "defaultShipping">;
type Profile = { email: string };

const emptyAddress: AddressDraft = {
  label: "", recipientName: "", phone: "", countryCode: "", city: "", region: "",
  addressLine1: "", addressLine2: "", postalCode: "",
};

export function CheckoutScreen({ locale }: { locale: Locale }) {
  const m = getMessages(locale);
  const { request, isAuthenticated, isRestoring } = useSession();
  const { cart, isLoading, hasError, refresh } = useCart();
  const { marketId, markets } = useMarket();
  const [quote, setQuote] = useState<CheckoutQuote | null>(null);
  const [quoteLoading, setQuoteLoading] = useState(true);
  const [quoteError, setQuoteError] = useState(false);
  const [addresses, setAddresses] = useState<Address[]>([]);
  const [addressesLoading, setAddressesLoading] = useState(false);
  const [selectedAddress, setSelectedAddress] = useState("");
  const [useNewAddress, setUseNewAddress] = useState(false);
  const [email, setEmail] = useState("");
  const [address, setAddress] = useState<AddressDraft>(emptyAddress);

  const loadQuote = useCallback(async () => {
    setQuoteLoading(true);
    setQuoteError(false);
    try {
      setQuote(await request<CheckoutQuote>(`/api/v1/cart/checkout-quote?lang=${encodeURIComponent(locale)}`));
    } catch {
      setQuote(null);
      setQuoteError(true);
    } finally { setQuoteLoading(false); }
  }, [locale, request]);

  useEffect(() => { void loadQuote(); }, [loadQuote]);

  useEffect(() => {
    if (isRestoring || !isAuthenticated) return;
    let active = true;
    setAddressesLoading(true);
    void Promise.all([
      request<Profile>("/api/v1/account/profile", {}, { requiresAuth: true }),
      request<Address[] | { items: Address[] }>("/api/v1/account/addresses?page=1&size=100", {}, { requiresAuth: true }),
    ]).then(([profile, result]) => {
      if (!active) return;
      setEmail(profile.email);
      const rows = Array.isArray(result) ? result : result.items;
      setAddresses(rows);
      const defaultAddress = rows.find((item) => item.defaultShipping) ?? rows[0];
      if (defaultAddress) setSelectedAddress(defaultAddress.id);
    }).catch(() => {
      if (active) setAddresses([]);
    }).finally(() => { if (active) setAddressesLoading(false); });
    return () => { active = false; };
  }, [isAuthenticated, isRestoring, request]);

  const selectedMarket = markets.find((market) => market.id === marketId) ?? null;
  const quoteCart = quote?.cart ?? null;
  const singleCurrency = quoteCart?.totalsByCurrency.length === 1;
  const hasUnavailableItem = quoteCart?.items.some((item) => !item.available) ?? false;
  const checkoutReady = quote?.checkout.available === true && Boolean(quoteCart?.items.length) && singleCurrency && !hasUnavailableItem;
  const currentAddress = addresses.find((item) => item.id === selectedAddress);
  const manualAddress = !isAuthenticated || useNewAddress || addresses.length === 0;

  function updateAddress(field: keyof AddressDraft, value: string) {
    setAddress((current) => ({ ...current, [field]: value }));
  }

  const blockers = quote?.checkout.blockers ?? [];
  const blockerLabel = (code: string) => ({
    cart_not_found: m.checkoutBlockerCart,
    cart_empty: m.checkoutBlockerEmpty,
    cart_item_unavailable: m.checkoutBlockerStock,
    cart_multiple_currencies: m.checkoutBlockerCurrency,
    shipping_rate_missing: m.checkoutBlockerShipping,
    checkout_market_allowlist_missing: m.checkoutBlockerMarkets,
    payment_provider_credentials_missing: m.checkoutBlockerProvider,
    server_side_payment_verification_missing: m.checkoutBlockerVerification,
    checkout_disabled_by_owner: m.checkoutBlockerOwnerDisabled,
    shipping_methods_missing: m.checkoutBlockerShipping,
    shipping_configuration_incomplete: m.checkoutBlockerShipping,
    shipping_method_unavailable_for_market: m.checkoutBlockerMarkets,
    shipping_method_selection_required: m.checkoutBlockerShippingChoice,
    checkout_market_required: m.checkoutBlockerMarkets,
  }[code] ?? code);

  return (
    <main id="main-content" className={styles.page}>
      <section className={styles.banner} aria-labelledby="checkout-title">
        <div className={styles.bannerInner}>
          <p className={styles.eyebrow}>{m.checkout}</p>
          <h1 id="checkout-title">{m.checkoutTitle}</h1>
          <ol className={styles.steps} aria-label={m.checkoutProgress}>
            <li aria-current="step"><span>1</span>{m.checkoutStepDetails}</li>
            <li><span>2</span>{m.checkoutStepDelivery}</li>
            <li><span>3</span>{m.checkoutStepPayment}</li>
          </ol>
        </div>
      </section>

      <div className={styles.content}>
        <div className={styles.layout}>
          <div className={styles.mainColumn}>
            <section className={styles.section} aria-labelledby="checkout-contact-title">
              <header className={styles.sectionHeading}><span>01</span><div><h2 id="checkout-contact-title">{m.checkoutContact}</h2><p>{m.checkoutContactNote}</p></div></header>
              <label className={styles.field}><span>{m.email}</span><input type="email" autoComplete="email" required value={email} onChange={(event) => setEmail(event.target.value)} readOnly={isAuthenticated && Boolean(email)} /></label>
              {!isAuthenticated && <p className={styles.fieldHint}>{m.checkoutGuestNote}</p>}
            </section>

            <section className={styles.section} aria-labelledby="checkout-address-title">
              <header className={styles.sectionHeading}><span>02</span><div><h2 id="checkout-address-title">{m.checkoutDeliveryAddress}</h2><p>{m.checkoutAddressNote}</p></div></header>
              {isAuthenticated && addressesLoading && <p className={styles.status} role="status">{m.loading}</p>}
              {isAuthenticated && !addressesLoading && addresses.length > 0 && !useNewAddress && <fieldset className={styles.addressOptions}>
                <legend>{m.checkoutSavedAddresses}</legend>
                {addresses.map((item) => <label className={styles.addressOption} key={item.id}>
                  <input type="radio" name="saved-address" value={item.id} checked={selectedAddress === item.id} onChange={() => setSelectedAddress(item.id)} />
                  <span><strong>{item.label}{item.defaultShipping ? ` · ${m.defaultShipping}` : ""}</strong><span>{item.recipientName}</span><span>{item.addressLine1}{item.addressLine2 ? `, ${item.addressLine2}` : ""}</span><span>{item.city}{item.region ? `, ${item.region}` : ""}, {item.countryCode}</span><span>{item.phone}</span></span>
                </label>)}
              </fieldset>}
              {isAuthenticated && addresses.length > 0 && <button className={styles.textButton} type="button" onClick={() => setUseNewAddress((value) => !value)}>{useNewAddress ? m.checkoutUseSavedAddress : m.checkoutUseDifferentAddress}</button>}
              {manualAddress && <div className={styles.addressFields}>
                <label className={styles.field}><span>{m.recipientName}</span><input autoComplete="name" required maxLength={160} value={address.recipientName} onChange={(event) => updateAddress("recipientName", event.target.value)} /></label>
                <label className={styles.field}><span>{m.phone}</span><input autoComplete="tel" type="tel" required maxLength={40} value={address.phone} onChange={(event) => updateAddress("phone", event.target.value)} /></label>
                <label className={styles.field}><span>{m.addressLine1}</span><input autoComplete="address-line1" required maxLength={180} value={address.addressLine1} onChange={(event) => updateAddress("addressLine1", event.target.value)} /></label>
                <label className={styles.field}><span>{m.addressLine2}</span><input autoComplete="address-line2" maxLength={180} value={address.addressLine2 ?? ""} onChange={(event) => updateAddress("addressLine2", event.target.value)} /></label>
                <label className={styles.field}><span>{m.city}</span><input autoComplete="address-level2" required maxLength={120} value={address.city} onChange={(event) => updateAddress("city", event.target.value)} /></label>
                <label className={styles.field}><span>{m.region}</span><input autoComplete="address-level1" maxLength={120} value={address.region ?? ""} onChange={(event) => updateAddress("region", event.target.value)} /></label>
                <label className={styles.field}><span>{m.countryCode}</span><input autoComplete="country" required maxLength={2} minLength={2} pattern="[A-Za-z]{2}" placeholder="BJ" value={address.countryCode} onChange={(event) => updateAddress("countryCode", event.target.value.toUpperCase())} /></label>
                <label className={styles.field}><span>{m.postalCode}</span><input autoComplete="postal-code" maxLength={20} value={address.postalCode ?? ""} onChange={(event) => updateAddress("postalCode", event.target.value)} /></label>
              </div>}
              {currentAddress && !useNewAddress && <p className={styles.selectedAddressNotice}>{m.checkoutSelectedAddressNote}</p>}
              {isAuthenticated && !addressesLoading && addresses.length === 0 && <p className={styles.fieldHint}>{m.checkoutNoSavedAddress}</p>}
            </section>

            <section className={styles.section} aria-labelledby="checkout-payment-title">
              <header className={styles.sectionHeading}><span>03</span><div><h2 id="checkout-payment-title">{m.checkoutPaymentMethod}</h2><p>{m.checkoutPaymentNote}</p></div></header>
              <fieldset className={styles.paymentOptions}>
                <legend className="visually-hidden">{m.checkoutChoosePayment}</legend>
                {["Flutterwave", "Kkiapay"].map((provider) => <label className={styles.paymentOption} key={provider} aria-disabled="true">
                  <input type="radio" name="payment-provider" value={provider} disabled />
                  <span><strong>{provider}</strong><small>{m.checkoutProviderPending}</small></span>
                  <span className={styles.pendingTag}>{m.checkoutUnavailableShort}</span>
                </label>)}
              </fieldset>
            </section>
          </div>

          <aside className={styles.summary} aria-labelledby="checkout-summary-title">
            <h2 id="checkout-summary-title">{m.checkoutSummary}</h2>
            {quoteLoading || isLoading || isRestoring ? <p className={styles.status} role="status">{m.loading}</p> : quoteError || hasError || !quote ? <div className={styles.error} role="alert"><p>{m.checkoutQuoteError}</p><button type="button" onClick={() => { void refresh().catch(() => undefined); void loadQuote(); }}>{m.retry}</button></div> : !quoteCart || quoteCart.items.length === 0 ? <div className={styles.error}><p>{m.emptyCart}</p><Link href={`/${locale}/shop`}>{m.continueShopping}</Link></div> : <>
              <ul className={styles.items}>{quoteCart.items.map((item) => {
                const cover = item.product.images.find((image) => image.cover) ?? item.product.images[0];
                const image = cover ? resolveProductImage(cover.path) : null;
                return <li className={styles.item} key={item.id}>
                  <span className={styles.itemImage}>{image ? <Image src={image} alt={cover?.altText ?? ""} width={72} height={80} unoptimized /> : <span aria-hidden="true">—</span>}<small>{item.quantity}</small></span>
                  <span className={styles.itemName}>{item.product.name ?? item.product.slug}<small>{item.variant.sku}</small>{item.promotion && <small>{m.storePromoDiscountLabel}</small>}{item.backorder && <small>{m.backorderNotice}</small>}</span>
                  <strong>{item.regularUnitPrice && item.regularUnitPrice.amountMinor > item.unitPrice.amountMinor && <del><span className="visually-hidden">{m.storePromoOriginalPrice}: </span>{formatPrice(item.regularUnitPrice.amountMinor * item.quantity, item.regularUnitPrice.currency, locale)}</del>}{formatPrice(item.lineTotal.amountMinor, item.lineTotal.currency, locale)}</strong>
                </li>;
              })}</ul>
              <dl className={styles.totals}>
                {quoteCart.totalsByCurrency.map((total) => <div key={total.currency}><dt>{m.subtotal} · {total.currency}</dt><dd>{formatPrice(total.subtotalMinor, total.currency, locale)}</dd></div>)}
                {quoteCart.totalsByCurrency.map((total) => (total.promotionDiscountMinor ?? 0) > 0 && <div key={`promo-savings-${total.currency}`}><dt>{m.storePromoSavings} · {total.currency}</dt><dd>−{formatPrice(total.promotionDiscountMinor ?? 0, total.currency, locale)}</dd></div>)}
                {quoteCart.coupon && quoteCart.totalsByCurrency.map((total) => (total.couponDiscountMinor ?? 0) > 0 && <div key={`discount-${total.currency}`}><dt>{m.couponDiscount} · {quoteCart.coupon?.code}</dt><dd>−{formatPrice(total.couponDiscountMinor ?? 0, total.currency, locale)}</dd></div>)}
                <div><dt>{m.shipping}</dt><dd>{m.checkoutShippingPending}</dd></div>
                {quoteCart.totalsByCurrency.map((total) => <div className={styles.total} key={`cart-subtotal-${total.currency}`}><dt>{m.checkoutDiscountedCartSubtotal} · {total.currency}</dt><dd>{formatPrice(total.totalMinor, total.currency, locale)}</dd></div>)}
              </dl>
              <p className={styles.totalNote}>{quote.checkout.payableTotals === null ? m.checkoutTotalPending : m.checkoutQuotePayableDisclaimer}</p>
            </>}
            <div className={styles.availability} role={quoteError ? "alert" : "status"}>
              <strong>{m.checkoutUnavailable}</strong>
              <p>{quoteError ? m.checkoutQuoteError : m.checkoutAvailabilityNote}</p>
              {blockers.length > 0 && <ul>{blockers.map((blocker) => <li key={blocker}>{blockerLabel(blocker)}</li>)}</ul>}
              {quoteError && <button type="button" onClick={() => void loadQuote()}>{m.retry}</button>}
            </div>
            {selectedMarket && <p className={styles.marketNote}>{m.checkoutMarket}: {selectedMarket.countryName} · {selectedMarket.currency}</p>}
            <button className={styles.continueButton} type="button" disabled={!checkoutReady}>{m.checkoutContinueToPayment}</button>
            <Link className={styles.backLink} href={`/${locale}/cart`}>{m.cartTitle}</Link>
          </aside>
        </div>
      </div>
    </main>
  );
}
