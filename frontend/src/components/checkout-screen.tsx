"use client";

import Image from "next/image";
import Link from "next/link";
import { type FormEvent, useCallback, useEffect, useMemo, useRef, useState } from "react";
import { formatPrice, resolveProductImage } from "@/lib/catalog";
import { useCart, type Cart } from "@/lib/cart";
import { getMessages, type Locale } from "@/lib/i18n";
import { cardMethod, countryMethods, countryOption, isPaymentPage, phoneInputPattern, type PayCountry, type PaymentFlow } from "@/lib/payment-methods";
import { ApiRequestError, useSession } from "@/lib/session";
import { BankTransferPanel, type BankTransfer } from "./bank-transfer-panel";
import { CountrySelect } from "./country-select";
import { PaymentMethodSelect } from "./payment-method-select";
import styles from "./checkout-screen.module.css";

type CheckoutQuote = {
  order?: { id: string; orderNumber: string; totalMinor: number; currency: string; retryUntil: string };
  cart: Cart | null;
  checkout: {
    available: boolean;
    itemsValid: boolean;
    shipping: { configured: boolean; pricing: string; amountMinor: number | null; currency: string | null; selectedCode: string | null; methods: { code: string; nameEn: string; nameFr: string; pricing: "flat_rate" | "free"; amountMinor: number | null; currency: string | null; deliveryEstimateEn?: string | null; deliveryEstimateFr?: string | null }[] };
    paymentMethods?: { code: string; publicKey: string; sandbox: boolean; currencies: string[]; channels: string[] }[];
    payCountries?: PayCountry[];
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
type PaymentIntent = { orderId: string; paymentId: string; statusToken: string; provider: string; mode: string; redirectUrl?: string | null };
type ActivePayment = { orderId: string; paymentId: string; statusToken: string; startedAt?: number; retryOrderId?: string | null };
type PaymentState = { orderNumber: string; orderStatus: string; paymentStatus: string; failureCode?: string | null; flow?: PaymentFlow | null; redirectUrl?: string | null; bankTransfer?: BankTransfer | null };

const ACTIVE_PAYMENT_KEY = "blossom-payment-active";
/** Operators can take several minutes to report a cancelled request: after this delay the customer gets a choice. */
const VERIFICATION_DELAY_MS = 120_000;
/** The customer can say much earlier that the request was cancelled on the phone. */
const CANCEL_OFFER_DELAY_MS = 15_000;

function failureMessage(code: string | null | undefined, m: ReturnType<typeof getMessages>) {
  return ({
    insufficient_balance: m.checkoutFailureBalance,
    invalid_number: m.checkoutFailureNumber,
    declined: m.checkoutFailureDeclined,
    timeout: m.checkoutFailureTimeout,
    network_unavailable: m.checkoutFailureNetwork,
    provider_unavailable: m.checkoutFailureProvider,
    card_expired: m.checkoutFailureCardExpired,
    authentication_failed: m.checkoutFailureAuthentication,
    code_invalid: m.checkoutFailureCode,
    not_started: m.checkoutFailureNotStarted,
  } as Record<string, string>)[code ?? ""] ?? m.checkoutPaymentFailed;
}

function intentErrorMessage(reason: unknown, m: ReturnType<typeof getMessages>, phoneInvalid: string) {
  const code = reason instanceof ApiRequestError ? reason.code : undefined;
  return ({
    bank_invalid: m.checkoutBankInvalid,
    mobile_money_phone_invalid: phoneInvalid,
    payment_code_invalid: m.checkoutUssdInvalid,
    card_phone_invalid: m.checkoutCardPhoneInvalid,
    payment_method_unavailable: m.checkoutMethodUnavailable,
    payment_provider_unavailable: m.checkoutMethodUnavailable,
    payment_amount_out_of_range: m.checkoutAmountOutOfRange,
    checkout_payment_pending: m.checkoutAlreadyPending,
    previous_payment_confirmed: m.checkoutPreviousConfirmed,
    payment_attempt_expired: m.checkoutPaymentExpired,
    rate_limit_exceeded: m.checkoutTooManyAttempts,
    insufficient_stock: m.checkoutBlockerStock,
    cart_item_unavailable: m.checkoutBlockerStock,
    order_total_changed: m.retryTotalChangedAgain,
    coupon_exhausted: m.checkoutCouponExhausted,
    order_not_found: m.retryNotPayable,
    order_not_payable: m.retryNotPayable,
    previous_payment_unreadable: m.checkoutRetryUnreadable,
  } as Record<string, string>)[code ?? ""] ?? m.checkoutPaymentLaunchFailed;
}

const emptyAddress: AddressDraft = {
  label: "", recipientName: "", phone: "", countryCode: "", city: "", region: "",
  addressLine1: "", addressLine2: "", postalCode: "",
};

/** Pays the cart, or an unpaid order again when it is opened from the order history. */
export function CheckoutScreen({ locale, retryOrderId = null }: { locale: Locale; retryOrderId?: string | null }) {
  const m = getMessages(locale);
  const [retryId, setRetryId] = useState(retryOrderId);
  const [retryProblem, setRetryProblem] = useState("");
  const [retryPaid, setRetryPaid] = useState(false);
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
  const [channel, setChannel] = useState("");
  const [payerPhone, setPayerPhone] = useState("");
  const [chosenPayCountry, setChosenPayCountry] = useState<string | null>(null);
  const [paymentCode, setPaymentCode] = useState("");
  const [banks, setBanks] = useState<{ code: string; name: string }[] | null>(null);
  const [banksFailed, setBanksFailed] = useState(false);
  const [bankCode, setBankCode] = useState("");
  const [bankTransfer, setBankTransfer] = useState<BankTransfer | null>(null);
  const [pendingFlow, setPendingFlow] = useState<PaymentFlow | null>(null);
  const [cardPageUrl, setCardPageUrl] = useState<string | null>(null);
  const [paymentBusy, setPaymentBusy] = useState(false);
  const [paymentError, setPaymentError] = useState("");
  const [paymentNotice, setPaymentNotice] = useState("");
  const [paymentVerificationPending, setPaymentVerificationPending] = useState(false);
  const [paymentVerificationDelayed, setPaymentVerificationDelayed] = useState(false);
  const [cancelOffered, setCancelOffered] = useState(false);
  const [verificationError, setVerificationError] = useState("");
  const [verificationBusy, setVerificationBusy] = useState(false);
  const [activePayment, setActivePayment] = useState<ActivePayment | null>(null);
  const idempotencyKey = useRef<string | null>(null);
  const checkNow = useRef<(() => Promise<void>) | null>(null);
  const checkoutFormRef = useRef<HTMLFormElement>(null);

  const loadQuote = useCallback(async () => {
    setQuoteLoading(true);
    setQuoteError(false);
    setRetryProblem("");
    if (retryId) {
      try {
        setQuote(await request<CheckoutQuote>(`/api/v1/account/orders/${encodeURIComponent(retryId)}/payment?lang=${encodeURIComponent(locale)}`, {}, { requiresAuth: true }));
      } catch (reason) {
        setQuote(null);
        const code = reason instanceof ApiRequestError ? reason.code : undefined;
        if (code === "previous_payment_confirmed") { setRetryPaid(true); setPaymentNotice(m.checkoutPreviousConfirmed); }
        else setRetryProblem(reason instanceof ApiRequestError && reason.status === 401 ? m.accountLoginRequired : ({ order_not_found: m.retryNotPayable, order_not_payable: m.retryNotPayable, checkout_payment_pending: m.checkoutAlreadyPending, previous_payment_unreadable: m.checkoutRetryUnreadable } as Record<string, string>)[code ?? ""] ?? m.checkoutQuoteError);
      } finally { setQuoteLoading(false); }
      return;
    }
    try {
      setQuote(await request<CheckoutQuote>(`/api/v1/cart/checkout-quote?lang=${encodeURIComponent(locale)}`));
    } catch {
      setQuote(null);
      setQuoteError(true);
    } finally { setQuoteLoading(false); }
  }, [locale, m, request, retryId]);

  const refreshAndLoadQuote = useCallback(async () => {
    try { await refresh(); } catch { /* loadQuote will show the current request error */ }
    await loadQuote();
  }, [loadQuote, refresh]);

  const currentAddress = addresses.find((item) => item.id === selectedAddress);
  const manualAddress = !retryId && (!isAuthenticated || useNewAddress || addresses.length === 0);
  const payCountries = useMemo(() => quote?.checkout.payCountries ?? [], [quote]);
  // The delivery country is only a first guess: someone in Nigeria can pay for a delivery in Benin.
  const deliveryCountry = retryId ? undefined : manualAddress ? address.countryCode : currentAddress?.countryCode;
  const payCountry = payCountries.find((item) => item.code === chosenPayCountry) ?? payCountries.find((item) => item.code === deliveryCountry) ?? payCountries[0] ?? null;
  const feexPay = quote?.checkout.paymentMethods?.find((method) => method.code === "feexpay");
  const methods = useMemo(() => [
    ...(payCountry ? countryMethods(payCountry) : []),
    ...(feexPay?.channels.includes("card") ? [cardMethod] : []),
  ], [feexPay, payCountry]);
  const network = payCountry?.networks.find((item) => item.code === channel);
  const flow = channel === "card" ? "card" : network?.flow;
  const phoneInvalid = m.checkoutPayerPhoneInvalid.replace("{country}", payCountry?.name ?? "").replace("{example}", payCountry?.phoneExample ?? "");

  // The cart GET establishes the guest cookie used by the quote endpoint.
  useEffect(() => { if (!isLoading && !isRestoring) void loadQuote(); }, [isLoading, isRestoring, loadQuote]);

  useEffect(() => {
    if (methods.length > 0 && !methods.some((method) => method.code === channel)) setChannel(methods[0].code);
  }, [channel, methods]);

  const loadBanks = useCallback(async () => {
    setBanksFailed(false);
    try { setBanks(await request<{ code: string; name: string }[]>("/api/v1/checkout/nigeria-banks")); } catch { setBanksFailed(true); }
  }, [request]);

  useEffect(() => { if (flow === "bank_page" && banks === null) void loadBanks(); }, [banks, flow, loadBanks]);

  useEffect(() => {
    if (typeof window === "undefined") return;
    // Resumes the follow-up after a reload or the return from the card page. FeexPay adds ?ref=&status= to
    // the address: these values are ignored, only the API can tell whether the payment succeeded.
    const query = new URLSearchParams(window.location.search);
    if (query.has("ref") || query.has("payment")) window.history.replaceState({}, document.title, window.location.pathname);
    try {
      const access = JSON.parse(sessionStorage.getItem(ACTIVE_PAYMENT_KEY) ?? "null") as ActivePayment | null;
      if (access?.orderId && access.paymentId && access.statusToken) {
        // Back from the bank: the address no longer tells which order was being paid.
        if (access.retryOrderId) setRetryId(access.retryOrderId);
        setPaymentVerificationPending(true);
        setActivePayment(access);
      }
    } catch { sessionStorage.removeItem(ACTIVE_PAYMENT_KEY); }
  }, []);

  useEffect(() => {
    if (!activePayment) return;
    let active = true;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let transfer: BankTransfer | null = null;
    const startedAt = activePayment.startedAt ?? Date.now();
    setCancelOffered(false);
    setVerificationError("");
    const checkStatus = async () => {
      if (timer) clearTimeout(timer);
      try {
        const status = await request<PaymentState>(
          `/api/v1/checkout/payment-status/${encodeURIComponent(activePayment.orderId)}/${encodeURIComponent(activePayment.paymentId)}`,
          { headers: { "X-Order-Access-Token": activePayment.statusToken } },
        );
        if (!active) return;
        setPendingFlow(status.flow ?? null);
        transfer = status.bankTransfer ?? null;
        setBankTransfer(transfer);
        setCardPageUrl(status.redirectUrl && isPaymentPage(status.redirectUrl) ? status.redirectUrl : null);
        const cancelledByStore = ["cancelled", "cancelled_refund_due", "refunded"].includes(status.orderStatus);
        if (status.paymentStatus === "paid") {
          setPaymentVerificationPending(false);
          setPaymentVerificationDelayed(false);
          setPaymentNotice(`${cancelledByStore ? m.checkoutPaidAfterCancellation : status.orderStatus === "paid_refund_due" ? m.checkoutPaymentDuplicate : status.orderStatus === "paid_stock_review" ? m.checkoutPaymentStockReview : m.checkoutPaymentConfirmed} ${m.checkoutPaidOrderNumber.replace("{number}", status.orderNumber)}`);
          idempotencyKey.current = null;
          sessionStorage.removeItem(ACTIVE_PAYMENT_KEY);
          window.history.replaceState({}, document.title, window.location.pathname);
          setActivePayment(null);
          if (activePayment.retryOrderId) { setRetryPaid(true); setQuote(null); void refresh().catch(() => undefined); } else void refreshAndLoadQuote();
          return;
        }
        if (cancelledByStore || status.paymentStatus === "failed" || status.paymentStatus === "expired") {
          setPaymentVerificationPending(false);
          setPaymentVerificationDelayed(false);
          setPaymentError(cancelledByStore ? m.checkoutOrderCancelled : status.paymentStatus === "failed" ? failureMessage(status.failureCode, m) : m.checkoutPaymentExpired);
          sessionStorage.removeItem(ACTIVE_PAYMENT_KEY);
          // The same order must still be on the page after a reload.
          window.history.replaceState({}, document.title, `${window.location.pathname}${activePayment.retryOrderId ? `?order=${activePayment.retryOrderId}` : ""}`);
          idempotencyKey.current = null;
          setActivePayment(null);
          void refreshAndLoadQuote();
          return;
        }
      } catch (reason) {
        // Only an unknown attempt stops the follow-up; a transient error must not decide the payment state.
        if (active && reason instanceof ApiRequestError && reason.status === 404) {
          sessionStorage.removeItem(ACTIVE_PAYMENT_KEY);
          setPaymentVerificationPending(false);
          setActivePayment(null);
          setPaymentError(m.checkoutPaymentUnknown);
          return;
        }
      }
      if (!active) return;
      // A bank transfer has its own time limit, shown with the account.
      const delayed = transfer === null && Date.now() - startedAt >= VERIFICATION_DELAY_MS;
      setPaymentVerificationDelayed(delayed);
      setCancelOffered(Date.now() - startedAt >= CANCEL_OFFER_DELAY_MS);
      if (timer) clearTimeout(timer);
      timer = setTimeout(checkStatus, delayed ? 10000 : transfer ? 5000 : 3000);
    };
    checkNow.current = checkStatus;
    void checkStatus();
    return () => { active = false; checkNow.current = null; if (timer) clearTimeout(timer); };
  }, [activePayment, m, refresh, refreshAndLoadQuote, request]);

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
  // An empty or missing cart has its own message in the summary: it does not mean that payment is unavailable.
  const cartIsEmpty = quote !== null && !quoteCart?.items.length;
  const visibleBlockers = blockers.filter((code) => code !== "cart_not_found" && code !== "cart_empty");
  const singleCurrency = quoteCart?.totalsByCurrency.length === 1;
  const hasUnavailableItem = quoteCart?.items.some((item) => !item.available) ?? false;
  const totalChanged = Boolean(quote?.order && quoteCart && quoteCart.totalsByCurrency[0]?.totalMinor !== quote.order.totalMinor);
  const checkoutReady = quote?.checkout.available === true && Boolean(quoteCart?.items.length) && singleCurrency && !hasUnavailableItem;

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
    payment_provider_webhook_secret_missing: m.checkoutBlockerProvider,
    server_side_payment_verification_missing: m.checkoutBlockerProvider,
    payment_currency_unsupported: m.checkoutBlockerPaymentCurrency,
    checkout_disabled_by_owner: m.checkoutBlockerOwnerDisabled,
    shipping_methods_missing: m.checkoutBlockerShipping,
    shipping_configuration_incomplete: m.checkoutBlockerShipping,
    shipping_method_selection_required: m.checkoutBlockerShippingChoice,
  }[code] ?? code);

  async function startPayment() {
    if (!checkoutReady || paymentBusy || !channel) return;
    if (manualAddress && (!address.recipientName.trim() || !address.phone.trim() || !address.addressLine1.trim() || !address.city.trim() || !address.countryCode.trim() || !email.trim())) {
      setPaymentError(m.checkoutAddressRequired);
      return;
    }
    setPaymentBusy(true);
    setPaymentError("");
    setPaymentNotice("");
    setPaymentVerificationPending(false);
    setPaymentVerificationDelayed(false);
    if (!idempotencyKey.current) idempotencyKey.current = crypto.randomUUID();
    const feexPayInput = flow === "bank_page" ? { channel, bankCode } : flow === "card" || flow === "bank_transfer" ? { channel } : { channel, phone: payerPhone, ...(flow === "code" ? { code: paymentCode } : {}) };
    const expectedTotalMinor = quoteCart?.totalsByCurrency[0]?.totalMinor;
    const payload = retryId ? { feexPay: feexPayInput, expectedTotalMinor } : {
      expectedTotalMinor,
      provider: "feexpay",
      feexPay: feexPayInput,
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
      const intent = await request<PaymentIntent>(`${retryId ? `/api/v1/account/orders/${encodeURIComponent(retryId)}/payment` : "/api/v1/checkout/payment-intent"}?lang=${encodeURIComponent(locale)}`, {
        method: "POST",
        headers: { "Idempotency-Key": idempotencyKey.current },
        body: JSON.stringify(payload),
      }, { requiresAuth: Boolean(retryId) });
      const access = { orderId: intent.orderId, paymentId: intent.paymentId, statusToken: intent.statusToken, startedAt: Date.now(), retryOrderId: retryId };
      sessionStorage.setItem(ACTIVE_PAYMENT_KEY, JSON.stringify(access));
      if (intent.redirectUrl && isPaymentPage(intent.redirectUrl)) {
        window.location.assign(intent.redirectUrl);
        return;
      }
      setPaymentCode("");
      setPaymentVerificationPending(true);
      setActivePayment(access);
    } catch (reason) {
      // Without an API answer the attempt may exist: the same key is kept so that a retry cannot charge twice.
      if (reason instanceof ApiRequestError && ["payment_attempt_expired", "idempotency_key_conflict"].includes(reason.code ?? "")) idempotencyKey.current = null;
      if (reason instanceof ApiRequestError && reason.code === "previous_payment_confirmed") {
        idempotencyKey.current = null;
        setPaymentNotice(m.checkoutPreviousConfirmed);
        if (retryId) { setRetryPaid(true); setQuote(null); } else void refreshAndLoadQuote();
      } else {
        const code = reason instanceof ApiRequestError ? reason.code : undefined;
        setPaymentError(!retryId && code === "order_total_changed" ? m.checkoutTotalChanged : intentErrorMessage(reason, m, phoneInvalid));
        if (!retryId && (code === "coupon_exhausted" || code === "order_total_changed")) await refreshAndLoadQuote();
        // The price, the stock or the state of the order is no longer the one on screen.
        if (retryId && reason instanceof ApiRequestError && reason.status === 409) { idempotencyKey.current = null; await loadQuote(); }
      }
    } finally { setPaymentBusy(false); }
  }

  async function verifyAgain() {
    setVerificationBusy(true);
    try { await checkNow.current?.(); } finally { setVerificationBusy(false); }
  }

  /** The API reads FeexPay again first. The order is not changed here: only a new attempt replaces the old one. */
  async function retryAnotherWay() {
    if (!activePayment) return;
    setVerificationBusy(true);
    setVerificationError("");
    try {
      const status = await request<PaymentState>(`/api/v1/checkout/payment-status/${encodeURIComponent(activePayment.orderId)}/${encodeURIComponent(activePayment.paymentId)}/abandon`, { method: "POST", headers: { "X-Order-Access-Token": activePayment.statusToken } });
      if (status.paymentStatus !== "pending") { await checkNow.current?.(); return; }
      if (status.failureCode !== "abandoned") { setVerificationError(m.checkoutRetryUnreadable); return; }
      sessionStorage.removeItem(ACTIVE_PAYMENT_KEY);
      idempotencyKey.current = null;
      setPaymentVerificationPending(false);
      setPaymentVerificationDelayed(false);
      setCardPageUrl(null);
      setBankTransfer(null);
      setActivePayment(null);
      setPaymentError(m.checkoutRetryReady);
      await refreshAndLoadQuote();
    } catch { setVerificationError(m.checkoutRetryUnreadable); } finally { setVerificationBusy(false); }
  }

  function handleCheckoutSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = checkoutFormRef.current;
    const firstInvalidField = form?.querySelector<HTMLInputElement | HTMLSelectElement>("input:invalid, select:invalid");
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
      <section className={styles.banner} aria-labelledby="checkout-title">
        <div className={styles.bannerInner}>
          <p className={styles.eyebrow}>{m.checkout}</p>
          <h1 id="checkout-title">{retryPaid ? m.retryPaymentDone : retryId ? m.retryPaymentAction : m.checkoutTitle}</h1>
          {retryId ? quote?.order && <p>{m.retryOrderLine.replace("{number}", quote.order.orderNumber)}</p> : <ol className={styles.steps} aria-label={m.checkoutProgress}>
            <li aria-current="step"><span>1</span>{m.checkoutStepDetails}</li>
            <li><span>2</span>{m.checkoutStepDelivery}</li>
            <li><span>3</span>{m.checkoutStepPayment}</li>
          </ol>}
        </div>
      </section>

      <div className={styles.content}>
        <form ref={checkoutFormRef} className={styles.layout} noValidate onSubmit={handleCheckoutSubmit}>
          <div className={styles.mainColumn}>
            {!retryId && <><section className={styles.section} aria-labelledby="checkout-contact-title">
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
                <label className={styles.field}><span>{m.countryCode}</span><CountrySelect locale={locale} placeholder={m.chooseCountry} value={address.countryCode} onChange={(value) => updateAddress("countryCode", value)} /></label>
                <label className={styles.field}><span>{m.addressLine1}</span><input autoComplete="address-line1" required maxLength={180} value={address.addressLine1} onChange={(event) => updateAddress("addressLine1", event.target.value)} /></label>
                <label className={styles.field}><span>{m.addressLine2}</span><input autoComplete="address-line2" maxLength={180} value={address.addressLine2 ?? ""} onChange={(event) => updateAddress("addressLine2", event.target.value)} /></label>
                <label className={styles.field}><span>{m.city}</span><input autoComplete="address-level2" required maxLength={120} value={address.city} onChange={(event) => updateAddress("city", event.target.value)} /></label>
                <label className={styles.field}><span>{m.region}</span><input autoComplete="address-level1" maxLength={120} value={address.region ?? ""} onChange={(event) => updateAddress("region", event.target.value)} /></label>
                <label className={styles.field}><span>{m.postalCode}</span><input autoComplete="postal-code" maxLength={20} value={address.postalCode ?? ""} onChange={(event) => updateAddress("postalCode", event.target.value)} /></label>
              </div>}
              {currentAddress && !useNewAddress && <p className={styles.selectedAddressNotice}>{m.checkoutSelectedAddressNote}</p>}
              {isAuthenticated && !addressesLoading && addresses.length === 0 && <p className={styles.fieldHint}>{m.checkoutNoSavedAddress}</p>}
            </section></>}

            {!retryPaid && !retryProblem && <section className={styles.section} aria-labelledby="checkout-payment-title">
              <header className={styles.sectionHeading}><span>{retryId ? "01" : "03"}</span><div><h2 id="checkout-payment-title">{m.checkoutPaymentMethod}</h2><p>{m.checkoutPaymentNote}</p></div></header>
              {payCountries.length > 1 && payCountry && <div className={styles.payCountry}>
                <PaymentMethodSelect label={m.checkoutPayCountry} methods={payCountries.map(countryOption)} value={payCountry.code} disabled={Boolean(activePayment)} onChange={(code) => { setChosenPayCountry(code); setPayerPhone(""); setPaymentCode(""); }} />
                {chosenPayCountry === null && payCountry.code === deliveryCountry && <p className={styles.fieldHint}>{m.checkoutPayCountryHint.replace("{country}", payCountry.name)}</p>}
                {payCountry.unavailable && <p className={styles.error} role="alert">{m.checkoutPayCountryUnavailable.replace("{country}", payCountry.name)} <button type="button" className={styles.textButton} onClick={() => void loadQuote()}>{m.retry}</button></p>}
              </div>}
              {methods.length > 0 ? <>
                <div className={styles.paymentFields}>
                  <PaymentMethodSelect label={m.checkoutPaymentMethodField} groupLabels={{ mobile_money: m.checkoutGroupMobileMoney, card: m.checkoutGroupCard, bank: m.checkoutGroupBank }} methods={methods} value={channel} disabled={Boolean(activePayment)} onChange={setChannel} />
                  {payCountry && (flow === "phone" || flow === "redirect" || flow === "code") && <label className={styles.field}><span>{flow === "redirect" ? m.phone : m.checkoutPayerPhone}</span><input type="tel" inputMode="tel" autoComplete="off" required maxLength={24} pattern={phoneInputPattern(payCountry)} placeholder={payCountry.phoneExample ?? undefined} title={phoneInvalid} value={payerPhone} onChange={(event) => setPayerPhone(event.target.value)} /></label>}
                  {flow === "redirect" && network && <p className={styles.cardNote}>{m.checkoutRedirectNote.replace("{name}", network.name)}</p>}
                  {flow === "code" && network?.ussd && <>
                    <p className={styles.ussd}>{m.checkoutUssdStep.split("{ussd}")[0]}<strong>{network.ussd}</strong>{m.checkoutUssdStep.split("{ussd}")[1]}</p>
                    <label className={styles.field}><span>{m.checkoutUssdCode}</span><input type="text" inputMode="numeric" autoComplete="one-time-code" required maxLength={8} pattern="[0-9]{4,8}" title={m.checkoutUssdInvalid} value={paymentCode} onChange={(event) => setPaymentCode(event.target.value)} /><small className={styles.fieldHint}>{m.checkoutUssdHint}</small></label>
                  </>}
                  {flow === "bank_transfer" && <p className={styles.cardNote}>{m.checkoutBankTransferNote}</p>}
                  {flow === "bank_page" && (banksFailed
                    ? <p className={styles.cardNote} role="alert">{m.checkoutBankListFailed} <button type="button" className={styles.textButton} onClick={() => void loadBanks()}>{m.retry}</button></p>
                    : <label className={styles.field}><span>{m.checkoutBank}</span><select required disabled={banks === null} value={bankCode} onChange={(event) => setBankCode(event.target.value)}><option value="">{banks === null ? m.loading : m.checkoutBankChoose}</option>{banks?.map((bank) => <option key={bank.code} value={bank.code}>{bank.name}</option>)}</select></label>)}
                  {channel === "card" && <p className={styles.cardNote}>{m.checkoutCardNote}</p>}
                </div>
                {payCountry?.rate && <p className={styles.fieldHint}>{m.checkoutNairaRate.replace("{rate}", formatPrice(Math.round(Number(payCountry.rate.ngnPerThousandXof) * 100), payCountry.currency, locale)).replace("{date}", new Intl.DateTimeFormat(locale, { dateStyle: "long" }).format(new Date(payCountry.rate.date)))} <a href="https://www.exchangerate-api.com" target="_blank" rel="noopener noreferrer">Rates By Exchange Rate API</a></p>}
                <p className={styles.fieldHint}>{quote?.checkout.paymentMethods?.[0]?.sandbox ? m.checkoutSandboxMode : m.checkoutPaymentSecureNote}</p>
              </> : payCountry?.unavailable ? null : <p className={styles.fieldHint}>
                {blockers.some((code) => code === "payment_provider_credentials_missing" || code === "payment_currency_unsupported")
                  ? blockerLabel(blockers.find((code) => code === "payment_provider_credentials_missing" || code === "payment_currency_unsupported")!)
                  : feexPay ? (cartIsEmpty ? m.checkoutPaymentSecureNote : m.checkoutAmountOutOfRange) : m.checkoutProviderPending}
              </p>}
            </section>}
          </div>

          <aside className={styles.summary} aria-labelledby="checkout-summary-title">
            <h2 id="checkout-summary-title">{m.checkoutSummary}</h2>
            {quoteLoading || isLoading || isRestoring ? <p className={styles.status} role="status">{m.loading}</p> : retryPaid ? null : retryProblem ? <div className={styles.error} role="alert"><p>{retryProblem}</p><button type="button" onClick={() => void loadQuote()}>{m.retry}</button></div> : quoteError || (hasError && !retryId) || !quote ? <div className={styles.error} role="alert"><p>{m.checkoutQuoteError}</p><button type="button" onClick={() => void refreshAndLoadQuote()}>{m.retry}</button></div> : !quoteCart || quoteCart.items.length === 0 ? <div className={styles.error}><p>{m.emptyCart}</p><Link href={`/${locale}/shop`}>{m.continueShopping}</Link></div> : <>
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
                {payCountry && payCountry.currency !== "XOF" && payCountry.amountMinor !== null && channel !== "card" && <div className={styles.total}><dt>{payCountry.currency === "NGN" ? m.checkoutNairaTotal : m.checkoutXafTotal}</dt><dd>{formatPrice(payCountry.amountMinor, payCountry.currency, locale)}</dd></div>}
              </dl>
              {quoteCart.exhaustedCoupon && <div className={styles.availability} role="status"><p>{m.couponExhaustedNotice.replace("{code}", quoteCart.exhaustedCoupon)}</p></div>}
              {totalChanged && quote.order && <div className={styles.availability} role="alert">
                <strong>{m.retryTotalChanged}</strong>
                <p>{m.retryTotalChangedNote.replace("{old}", formatPrice(quote.order.totalMinor, quote.order.currency, locale)).replace("{new}", formatPrice(quoteCart.totalsByCurrency[0].totalMinor, quoteCart.totalsByCurrency[0].currency, locale))}</p>
                <label className={styles.confirmTotal}><input type="checkbox" required key={quoteCart.totalsByCurrency[0].totalMinor} /><span>{m.retryTotalAccept}</span></label>
              </div>}
              <p className={styles.totalNote}>{quote.checkout.payableTotals === null ? m.checkoutTotalPending : m.checkoutQuotePayableDisclaimer}</p>
            </>}
            {paymentError && <p className={styles.error} role="alert">{paymentError}</p>}
            {paymentNotice && <p className={styles.status} role="status">{paymentNotice}</p>}
            {paymentVerificationPending && !paymentVerificationDelayed && !bankTransfer && <p className={styles.status} role="status">{m.checkoutPaymentVerificationPending}</p>}
            {paymentVerificationDelayed && <p className={styles.status} role="status">{m.checkoutPaymentVerificationDelayed}</p>}
            {!checkoutReady && !retryPaid && !retryProblem && !(cartIsEmpty && visibleBlockers.length === 0) && !activePayment && !paymentVerificationPending && !paymentNotice && <div className={styles.availability} role={quoteError ? "alert" : "status"}>
              <strong>{m.checkoutUnavailable}</strong>
              <p>{quoteError ? m.checkoutQuoteError : m.checkoutAvailabilityNote}</p>
              {visibleBlockers.length > 0 && <ul>{[...new Set(visibleBlockers.map(blockerLabel))].map((label) => <li key={label}>{label}</li>)}</ul>}
              {quoteError && <button type="button" onClick={() => void loadQuote()}>{m.retry}</button>}
            </div>}

            {!retryPaid && !retryProblem && <button className={styles.continueButton} type="submit" disabled={!checkoutReady || paymentBusy || Boolean(activePayment) || !methods.some((method) => method.code === channel) || (flow === "bank_page" && banksFailed)}>{paymentBusy ? m.checkoutPaymentStarting : paymentError ? m.checkoutPaymentRetry : m.checkoutContinueToPayment}</button>}
            <Link className={styles.backLink} href={retryId ? `/${locale}/account/orders` : `/${locale}/cart`}>{retryId ? m.backToOrders : m.cartTitle}</Link>
          </aside>
        </form>
      </div>
      {paymentVerificationPending && bankTransfer && <div className={styles.verificationOverlay}>
        <BankTransferPanel transfer={bankTransfer} locale={locale} m={m} busy={verificationBusy} error={verificationError} onVerify={() => void verifyAgain()} onOther={() => void retryAnotherWay()} />
      </div>}
      {paymentVerificationPending && !bankTransfer && <div className={styles.verificationOverlay} role="status" aria-live="polite" aria-busy={!paymentVerificationDelayed || verificationBusy}>
        <div className={styles.verificationCard}>
          {(!paymentVerificationDelayed || verificationBusy) && <span className={styles.verificationSpinner} aria-hidden="true" />}
          <h2>{paymentVerificationDelayed ? m.checkoutPaymentDelayedTitle : m.checkoutPaymentVerificationTitle}</h2>
          <p>{paymentVerificationDelayed ? m.checkoutPaymentVerificationDelayed : cardPageUrl ? (pendingFlow ? m.checkoutBankPending : m.checkoutCardPending) : pendingFlow === "code" ? m.checkoutCodePending : m.checkoutPaymentVerificationPending}</p>
          {cardPageUrl && <a className={styles.verificationLink} href={cardPageUrl}>{pendingFlow ? m.checkoutBankResume : m.checkoutCardResume}</a>}
          {paymentVerificationDelayed && <div className={styles.verificationActions}>
            <button type="button" className={styles.verificationLink} disabled={verificationBusy} onClick={() => void verifyAgain()}>{m.checkoutVerifyAgain}</button>
            <button type="button" className={styles.verificationSecondary} disabled={verificationBusy} onClick={() => void retryAnotherWay()}>{m.checkoutRetryOther}</button>
          </div>}
          {cancelOffered && !paymentVerificationDelayed && pendingFlow === "phone" && !cardPageUrl && <div className={styles.verificationActions}>
            <p>{m.checkoutCancelQuestion}</p>
            <button type="button" className={styles.verificationSecondary} disabled={verificationBusy} onClick={() => void retryAnotherWay()}>{m.checkoutCancelRetry}</button>
          </div>}
          {verificationError && <p role="alert">{verificationError}</p>}
        </div>
      </div>}
    </main>
  );
}
