"use client";

import Image from "next/image";
import Link from "next/link";
import Script from "next/script";
import { type FormEvent, useCallback, useEffect, useRef, useState } from "react";
import { formatPrice, resolveProductImage } from "@/lib/catalog";
import { useCart, type Cart } from "@/lib/cart";
import { getMessages, type Locale } from "@/lib/i18n";
import { useSession } from "@/lib/session";
import styles from "./checkout-screen.module.css";

type CheckoutQuote = {
  cart: Cart | null;
  checkout: {
    available: boolean;
    itemsValid: boolean;
    shipping: { configured: boolean; pricing: string; amountMinor: number | null; currency: string | null; selectedCode: string | null; methods: { code: string; nameEn: string; nameFr: string; pricing: "flat_rate" | "free"; amountMinor: number | null; currency: string | null; deliveryEstimateEn?: string | null; deliveryEstimateFr?: string | null }[] };
    paymentMethods?: { code: string; publicKey: string; sandbox: boolean; currencies: string[] }[];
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
type KkiapayWidgetOptions = { amount: number; key: string; partnerId: string; data: string; email: string; callback: string; position: string; sandbox: boolean };
type PaymentIntent = { orderId: string; orderNumber: string; paymentId: string; statusToken: string; provider: string; mode: string; redirectUrl?: string | null; clientPayload: KkiapayWidgetOptions };
type ActivePayment = { orderId: string; paymentId: string; statusToken: string };

declare global {
  interface Window {
    openKkiapayWidget?: (options: KkiapayWidgetOptions) => void;
    addSuccessListener?: (listener: (response: unknown) => void) => void;
    addFailedListener?: (listener: (response: unknown) => void) => void;
  }
}

const emptyAddress: AddressDraft = {
  label: "", recipientName: "", phone: "", countryCode: "", city: "", region: "",
  addressLine1: "", addressLine2: "", postalCode: "",
};

export function CheckoutScreen({ locale }: { locale: Locale }) {
  const m = getMessages(locale);
  const { request, isAuthenticated, isRestoring } = useSession();
  const { cart, isLoading, hasError, refresh } = useCart();
  const [quote, setQuote] = useState<CheckoutQuote | null>(null);
  const [quoteLoading, setQuoteLoading] = useState(true);
  const [quoteError, setQuoteError] = useState(false);
  const [addresses, setAddresses] = useState<Address[]>([]);
  const [addressesLoading, setAddressesLoading] = useState(false);
  const [selectedAddress, setSelectedAddress] = useState("");
  const [useNewAddress, setUseNewAddress] = useState(false);
  const [email, setEmail] = useState("");
  const [address, setAddress] = useState<AddressDraft>(emptyAddress);
  const [paymentProvider, setPaymentProvider] = useState("kkiapay");
  const [paymentBusy, setPaymentBusy] = useState(false);
  const [paymentError, setPaymentError] = useState("");
  const [paymentNotice, setPaymentNotice] = useState("");
  const [paymentVerificationPending, setPaymentVerificationPending] = useState(false);
  const [paymentVerificationDelayed, setPaymentVerificationDelayed] = useState(false);
  const [kkiapayReady, setKkiapayReady] = useState(false);
  const [activePayment, setActivePayment] = useState<ActivePayment | null>(null);
  const idempotencyKey = useRef<string | null>(null);
  const checkoutFormRef = useRef<HTMLFormElement>(null);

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

  const refreshAndLoadQuote = useCallback(async () => {
    try { await refresh(); } catch { /* loadQuote will show the current request error */ }
    await loadQuote();
  }, [loadQuote, refresh]);

  // The cart GET establishes the guest cookie used by the quote endpoint.
  useEffect(() => { if (!isLoading) void loadQuote(); }, [isLoading, loadQuote]);

  useEffect(() => {
    const paymentMethods = quote?.checkout.paymentMethods ?? [];
    if (!paymentMethods.some((method) => method.code === paymentProvider)) {
      setPaymentProvider(paymentMethods[0]?.code ?? "");
    }
  }, [paymentProvider, quote]);

  useEffect(() => {
    if (typeof window === "undefined") return;
    const url = new URL(window.location.href);
    if (url.searchParams.get("payment") === "verification_pending") {
      setPaymentVerificationPending(true);
      setPaymentVerificationDelayed(true);
      const orderId = url.searchParams.get("orderId");
      const paymentId = url.searchParams.get("paymentId");
      if (orderId && paymentId) {
        try {
          const stored = sessionStorage.getItem(`blossom-payment:${paymentId}`);
          const access = stored ? JSON.parse(stored) as ActivePayment : null;
          if (access?.orderId === orderId && access.paymentId === paymentId && access.statusToken) {
            setActivePayment(access);
            setPaymentVerificationDelayed(false);
          }
        } catch { /* The order status remains pending if this browser session lost its checkout token. */ }
      }
    }
  }, [loadQuote]);

  useEffect(() => {
    if (!activePayment) return;
    let active = true;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let attempts = 0;
    const checkStatus = async () => {
      try {
        const status = await request<{ orderNumber: string; orderStatus: string; paymentStatus: string }>(
          `/api/v1/checkout/payment-status/${encodeURIComponent(activePayment.orderId)}/${encodeURIComponent(activePayment.paymentId)}`,
          { headers: { "X-Order-Access-Token": activePayment.statusToken } },
        );
        if (!active) return;
        if (status.paymentStatus === "paid") {
          setPaymentVerificationPending(false);
          setPaymentVerificationDelayed(false);
          setPaymentNotice(status.orderStatus === "paid_stock_review" ? m.checkoutPaymentStockReview : m.checkoutPaymentConfirmed);
          sessionStorage.removeItem(`blossom-payment:${activePayment.paymentId}`);
          window.history.replaceState({}, document.title, window.location.pathname);
          setActivePayment(null);
          void refreshAndLoadQuote();
          return;
        }
        if (status.paymentStatus === "failed" || status.paymentStatus === "expired") {
          setPaymentVerificationPending(false);
          setPaymentVerificationDelayed(false);
          setPaymentError(status.paymentStatus === "failed" ? m.checkoutPaymentFailed : m.checkoutPaymentExpired);
          sessionStorage.removeItem(`blossom-payment:${activePayment.paymentId}`);
          window.history.replaceState({}, document.title, window.location.pathname);
          idempotencyKey.current = null;
          setActivePayment(null);
          void refreshAndLoadQuote();
          return;
        }
      } catch { /* A transient polling error must not decide payment state. */ }
      attempts++;
      if (active && attempts === 60) setPaymentVerificationDelayed(true);
      if (active) timer = setTimeout(checkStatus, attempts < 60 ? 2500 : 10000);
    };
    void checkStatus();
    return () => { active = false; if (timer) clearTimeout(timer); };
  }, [activePayment, m.checkoutPaymentConfirmed, m.checkoutPaymentExpired, m.checkoutPaymentFailed, m.checkoutPaymentStockReview, refreshAndLoadQuote, request]);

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

  const quoteCart = quote?.cart ?? null;
  const blockers = quote?.checkout.blockers ?? [];
  const visibleBlockers = blockers;
  const singleCurrency = quoteCart?.totalsByCurrency.length === 1;
  const hasUnavailableItem = quoteCart?.items.some((item) => !item.available) ?? false;
  const checkoutReady = quote?.checkout.available === true && Boolean(quoteCart?.items.length) && singleCurrency && !hasUnavailableItem;
  const currentAddress = addresses.find((item) => item.id === selectedAddress);
  const manualAddress = !isAuthenticated || useNewAddress || addresses.length === 0;

  function updateAddress(field: keyof AddressDraft, value: string) {
    setAddress((current) => ({ ...current, [field]: value }));
  }

  const blockerLabel = (code: string) => ({
    cart_not_found: m.checkoutBlockerCart,
    cart_empty: m.checkoutBlockerEmpty,
    cart_item_unavailable: m.checkoutBlockerStock,
    cart_multiple_currencies: m.checkoutBlockerCurrency,
    shipping_rate_missing: m.checkoutBlockerShipping,
    payment_provider_credentials_missing: m.checkoutBlockerProvider,
    payment_provider_webhook_secret_missing: m.checkoutBlockerWebhookSecret,
    server_side_payment_verification_missing: m.checkoutBlockerVerification,
    payment_currency_unsupported: m.checkoutBlockerPaymentCurrency,
    checkout_disabled_by_owner: m.checkoutBlockerOwnerDisabled,
    shipping_methods_missing: m.checkoutBlockerShipping,
    shipping_configuration_incomplete: m.checkoutBlockerShipping,
    shipping_method_selection_required: m.checkoutBlockerShippingChoice,
  }[code] ?? code);

  async function startPayment() {
    if (!checkoutReady || paymentBusy || !paymentProvider) return;
    if (paymentProvider === "kkiapay" && (!kkiapayReady || !window.openKkiapayWidget)) {
      setPaymentError(m.checkoutPaymentLaunchFailed);
      return;
    }
    if (manualAddress && (!address.recipientName.trim() || !address.phone.trim() || !address.addressLine1.trim() || !address.city.trim() || !address.countryCode.trim() || !email.trim())) {
      setPaymentError(m.checkoutAddressRequired);
      return;
    }
    setPaymentBusy(true);
    setPaymentError("");
    setPaymentNotice("");
    setPaymentVerificationPending(false);
    setPaymentVerificationDelayed(false);
    let intentCreated = false;
    if (!idempotencyKey.current) idempotencyKey.current = crypto.randomUUID();
    const payload = {
      provider: paymentProvider,
      ...(currentAddress && !useNewAddress ? { addressId: currentAddress.id } : {
        email,
        address: {
          recipientName: address.recipientName,
          phone: address.phone,
          countryCode: address.countryCode,
          city: address.city,
          addressLine1: address.addressLine1,
          addressLine2: address.addressLine2 || null,
          region: address.region || null,
          postalCode: address.postalCode || null,
        },
      }),
    };
    try {
      const intent = await request<PaymentIntent>(`/api/v1/checkout/payment-intent?lang=${encodeURIComponent(locale)}`, {
        method: "POST",
        headers: { "Idempotency-Key": idempotencyKey.current },
        body: JSON.stringify(payload),
      });
      if (intent.provider !== paymentProvider) throw new Error(m.checkoutPaymentLaunchFailed);
      intentCreated = true;
      const access = { orderId: intent.orderId, paymentId: intent.paymentId, statusToken: intent.statusToken };
      sessionStorage.setItem(`blossom-payment:${intent.paymentId}`, JSON.stringify(access));
      if (intent.mode === "redirect" && typeof intent.redirectUrl === "string") {
        const destination = new URL(intent.redirectUrl);
        if (destination.protocol !== "https:" || !["process.fedapay.com", "sandbox-process.fedapay.com"].includes(destination.hostname)) throw new Error(m.checkoutPaymentLaunchFailed);
        window.location.assign(destination.toString());
        return;
      }
      if (intent.mode !== "client_widget" || intent.provider !== "kkiapay" || !window.openKkiapayWidget) throw new Error(m.checkoutPaymentLaunchFailed);
      setActivePayment(access);
      setPaymentVerificationPending(true);
      window.openKkiapayWidget(intent.clientPayload);
    } catch (reason) {
      if (intentCreated) setPaymentVerificationPending(true);
      else setPaymentError(reason instanceof Error ? reason.message : m.checkoutPaymentLaunchFailed);
    } finally { setPaymentBusy(false); }
  }

  function handleCheckoutSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = checkoutFormRef.current;
    const firstInvalidField = form?.querySelector<HTMLInputElement>("input:invalid");
    if (firstInvalidField) {
      firstInvalidField.scrollIntoView({ behavior: "smooth", block: "center" });
      firstInvalidField.focus({ preventScroll: true });
      firstInvalidField.reportValidity();
      return;
    }
    void startPayment();
  }

  return (
    <main id="main-content" className={styles.page}>
      <Script src="https://cdn.kkiapay.me/k.js" strategy="afterInteractive" onReady={() => {
        setKkiapayReady(typeof window.openKkiapayWidget === "function");
        window.addSuccessListener?.(() => setPaymentVerificationPending(true));
        window.addFailedListener?.(() => setPaymentVerificationPending(true));
      }} />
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
        <form ref={checkoutFormRef} className={styles.layout} noValidate onSubmit={handleCheckoutSubmit}>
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
                {(quote?.checkout.paymentMethods ?? []).map((method) => <label className={styles.paymentOption} key={method.code}>
                  <input type="radio" name="payment-provider" value={method.code} checked={paymentProvider === method.code} onChange={() => setPaymentProvider(method.code)} />
                  <span><strong>{method.code === "kkiapay" ? "Kkiapay" : method.code === "fedapay" ? "FedaPay" : method.code}</strong><small>{method.sandbox ? m.checkoutSandboxMode : m.checkoutPaymentSecureNote}</small></span>
                </label>)}
                {!(quote?.checkout.paymentMethods ?? []).length && <p className={styles.fieldHint}>
                  {blockers.some((code) => code === "payment_provider_credentials_missing" || code === "payment_currency_unsupported")
                    ? blockerLabel(blockers.find((code) => code === "payment_provider_credentials_missing" || code === "payment_currency_unsupported")!)
                    : m.checkoutProviderPending}
                </p>}
              </fieldset>
            </section>
          </div>

          <aside className={styles.summary} aria-labelledby="checkout-summary-title">
            <h2 id="checkout-summary-title">{m.checkoutSummary}</h2>
            {quoteLoading || isLoading || isRestoring ? <p className={styles.status} role="status">{m.loading}</p> : quoteError || hasError || !quote ? <div className={styles.error} role="alert"><p>{m.checkoutQuoteError}</p><button type="button" onClick={() => void refreshAndLoadQuote()}>{m.retry}</button></div> : !quoteCart || quoteCart.items.length === 0 ? <div className={styles.error}><p>{m.emptyCart}</p><Link href={`/${locale}/shop`}>{m.continueShopping}</Link></div> : <>
              <ul className={styles.items}>{quoteCart.items.map((item) => {
                const cover = item.product.images.find((image) => image.cover) ?? item.product.images[0];
                const image = cover ? resolveProductImage(cover.path) : null;
                return <li className={styles.item} key={item.product.id}>
                  <span className={styles.itemImage}>{image ? <Image src={image} alt={cover?.altText ?? ""} width={72} height={80} /> : <span aria-hidden="true">—</span>}<small>{item.quantity}</small></span>
                  <span className={styles.itemName}>{item.product.name ?? item.product.slug}{item.regularUnitPrice && item.regularUnitPrice.amountMinor > item.unitPrice.amountMinor && <small>{m.storePromoDiscountLabel}</small>}</span>
                  <strong>{item.regularUnitPrice && item.regularUnitPrice.amountMinor > item.unitPrice.amountMinor && <del><span className="visually-hidden">{m.storePromoOriginalPrice}: </span>{formatPrice(item.regularUnitPrice.amountMinor * item.quantity, item.regularUnitPrice.currency, locale)}</del>}{formatPrice(item.lineTotal.amountMinor, item.lineTotal.currency, locale)}</strong>
                </li>;
              })}</ul>
              <dl className={styles.totals}>
                {quoteCart.totalsByCurrency.map((total) => <div key={total.currency}><dt>{m.subtotal} · {total.currency}</dt><dd>{formatPrice(total.subtotalMinor, total.currency, locale)}</dd></div>)}
                {quoteCart.totalsByCurrency.map((total) => (total.promotionDiscountMinor ?? 0) > 0 && <div key={`promo-savings-${total.currency}`}><dt>{m.storePromoSavings} · {total.currency}</dt><dd>−{formatPrice(total.promotionDiscountMinor ?? 0, total.currency, locale)}</dd></div>)}
                {quoteCart.coupon && quoteCart.totalsByCurrency.map((total) => (total.couponDiscountMinor ?? 0) > 0 && <div key={`discount-${total.currency}`}><dt>{m.couponDiscount} · {quoteCart.coupon?.code}</dt><dd>−{formatPrice(total.couponDiscountMinor ?? 0, total.currency, locale)}</dd></div>)}
                <div><dt>{m.shipping}</dt><dd>{m.checkoutShippingManualNote}</dd></div>
                {quoteCart.totalsByCurrency.map((total) => <div className={styles.total} key={`cart-subtotal-${total.currency}`}><dt>{m.orderTotalLabel} · {total.currency}</dt><dd>{formatPrice(total.totalMinor, total.currency, locale)}</dd></div>)}
              </dl>
              <p className={styles.totalNote}>{quote.checkout.payableTotals === null ? m.checkoutTotalPending : m.checkoutQuotePayableDisclaimer}</p>
            </>}
            {paymentError && <p className={styles.error} role="alert">{paymentError}</p>}
            {paymentNotice && <p className={styles.status} role="status">{paymentNotice}</p>}
            {paymentVerificationPending && !paymentVerificationDelayed && <p className={styles.status} role="status">{m.checkoutPaymentVerificationPending}</p>}
            {paymentVerificationDelayed && <p className={styles.status} role="status">{m.checkoutPaymentVerificationDelayed}</p>}
            {!checkoutReady && !activePayment && !paymentVerificationPending && <div className={styles.availability} role={quoteError ? "alert" : "status"}>
              <strong>{m.checkoutUnavailable}</strong>
              <p>{quoteError ? m.checkoutQuoteError : m.checkoutAvailabilityNote}</p>
              {visibleBlockers.length > 0 && <ul>{visibleBlockers.map((blocker) => <li key={blocker}>{blockerLabel(blocker)}</li>)}</ul>}
              {quoteError && <button type="button" onClick={() => void loadQuote()}>{m.retry}</button>}
            </div>}

            <button className={styles.continueButton} type="submit" disabled={!checkoutReady || paymentBusy || Boolean(activePayment) || (paymentProvider === "kkiapay" && !kkiapayReady)}>{paymentBusy ? m.checkoutPaymentStarting : m.checkoutContinueToPayment}</button>
            <Link className={styles.backLink} href={`/${locale}/cart`}>{m.cartTitle}</Link>
          </aside>
        </form>
      </div>
      {paymentVerificationPending && <div className={styles.verificationOverlay} role="status" aria-live="polite" aria-busy="true">
        <div className={styles.verificationCard}>
          <span className={styles.verificationSpinner} aria-hidden="true" />
          <h2>{m.checkoutPaymentVerificationTitle}</h2>
          <p>{paymentVerificationDelayed ? m.checkoutPaymentVerificationDelayed : m.checkoutPaymentVerificationPending}</p>
        </div>
      </div>}
    </main>
  );
}
