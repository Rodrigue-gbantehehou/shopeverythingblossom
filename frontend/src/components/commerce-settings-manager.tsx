"use client";

import { useEffect, useState, type FormEvent } from "react";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { useSession } from "@/lib/session";

type Market = { id: string; countryCode: string; countryName?: string; currency: string; active: boolean };
type ShippingMethod = {
  code: string; nameEn: string; nameFr: string; active: boolean; marketIds: string[];
  pricing: "flat_rate" | "free"; amountMinor: number | null; currency: string | null;
  deliveryEstimateEn: string | null; deliveryEstimateFr: string | null;
};
type ProviderField = { id: string; label?: string | { en?: string; fr?: string }; secret: boolean; required?: boolean; configuredKey?: string };
type ProviderDefinition = { id: string; label: string; fields: ProviderField[] };
type Provider = { enabled: boolean; [key: string]: string | boolean | null | undefined };
type CommerceSettings = {
  checkoutEnabled: boolean;
  shipping: { methods: ShippingMethod[] };
  policies: { cancellation: { en: string; fr: string }; refund: { en: string; fr: string } };
  providers: Record<string, Provider>;
  supportedProviders?: ProviderDefinition[];
  markets?: Market[];
};

const fallbackProviders: ProviderDefinition[] = ["flutterwave", "kkiapay"].map((id) => ({
  id, label: id === "flutterwave" ? "Flutterwave" : "Kkiapay",
  fields: [{ id: "publicKey", secret: false }, { id: "secretKey", secret: true, required: true, configuredKey: "secretConfigured" }, { id: "webhookSecret", secret: true, required: true, configuredKey: "webhookSecretConfigured" }],
}));
const emptyProvider = (): Provider => ({ enabled: false, publicKey: "", secretConfigured: false, webhookSecretConfigured: false });
const emptySettings = (): CommerceSettings => ({
  checkoutEnabled: false,
  shipping: { methods: [] },
  policies: { cancellation: { en: "", fr: "" }, refund: { en: "", fr: "" } },
  providers: { flutterwave: emptyProvider(), kkiapay: emptyProvider() },
});
const emptyMethod = (): ShippingMethod => ({ code: "", nameEn: "", nameFr: "", active: false, marketIds: [], pricing: "flat_rate", amountMinor: null, currency: null, deliveryEstimateEn: null, deliveryEstimateFr: null });

export function CommerceSettingsManager({ locale, canManage }: { locale: Locale; canManage: boolean }) {
  const m = getMessages(locale);
  const { request } = useSession();
  const [settings, setSettings] = useState<CommerceSettings>(emptySettings);
  const [markets, setMarkets] = useState<Market[]>([]);
  const [secrets, setSecrets] = useState<Record<string, Record<string, string>>>({});
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  useEffect(() => {
    let active = true;
    void request<Partial<CommerceSettings>>(`/api/v1/admin/commerce-settings?lang=${locale}`, {}, { requiresAuth: true }).then((value) => {
      if (!active) return;
      const fallback = emptySettings();
      setSettings({
        checkoutEnabled: value.checkoutEnabled ?? false,
        shipping: { methods: value.shipping?.methods ?? [] },
        policies: {
          cancellation: { ...fallback.policies.cancellation, ...value.policies?.cancellation },
          refund: { ...fallback.policies.refund, ...value.policies?.refund },
        },
        providers: { ...fallback.providers, ...value.providers },
        supportedProviders: value.supportedProviders ?? fallbackProviders,
        markets: value.markets ?? [],
      });
      setMarkets(value.markets ?? []);
    }).catch((reason) => { if (active) setError(reason instanceof Error ? reason.message : m.requestFailed); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [locale, m.requestFailed, request]);

  function updateMethod(index: number, patch: Partial<ShippingMethod>) {
    setSettings((current) => ({ ...current, shipping: { methods: current.shipping.methods.map((method, at) => at === index ? { ...method, ...patch } : method) } }));
  }

  function setMethodMarket(index: number, marketId: string, checked: boolean) {
    setSettings((current) => ({ ...current, shipping: { methods: current.shipping.methods.map((method, at) => {
      if (at !== index) return method;
      const marketIds = checked ? [...method.marketIds, marketId] : method.marketIds.filter((id) => id !== marketId);
      const currency = method.pricing === "free" ? null : markets.find((item) => item.id === marketIds[0])?.currency ?? null;
      return { ...method, marketIds, currency: currency?.toUpperCase() ?? null };
    }) } }));
  }

  const providerDefinitions = settings.supportedProviders ?? fallbackProviders;

  function updateProvider(key: string, patch: Partial<Provider>) {
    setSettings((current) => ({ ...current, providers: { ...current.providers, [key]: { ...current.providers[key], ...patch } } }));
  }

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!canManage || busy) return;
    setBusy(true); setError(""); setNotice("");
    const payload: Record<string, unknown> = {
      checkoutEnabled: settings.checkoutEnabled,
      shipping: { methods: settings.shipping.methods.map((method) => ({
        ...method,
        amountMinor: method.pricing === "free" ? null : Number(method.amountMinor),
        currency: method.pricing === "free" ? null : method.currency?.toUpperCase() ?? null,
        deliveryEstimateEn: method.deliveryEstimateEn || null,
        deliveryEstimateFr: method.deliveryEstimateFr || null,
      })) },
      policies: settings.policies,
      providers: Object.fromEntries(Object.entries(settings.providers).map(([key, provider]) => [key, Object.fromEntries(Object.entries(provider).filter(([field]) => !field.endsWith("Configured")))])),
    };
    for (const provider of providerDefinitions) {
      const fields: Record<string, string> = {};
      for (const field of provider.fields.filter(({ secret }) => secret)) {
        const secret = secrets[provider.id]?.[field.id];
        if (secret) fields[field.id] = secret;
      }
      (payload.providers as Record<string, unknown>)[provider.id] = { ...((payload.providers as Record<string, Record<string, unknown>>)[provider.id]), ...fields };
    }
    try {
      const result = await request<CommerceSettings>("/api/v1/admin/commerce-settings", { method: "PUT", body: JSON.stringify(payload) }, { requiresAuth: true });
      setSettings((current) => ({ ...current, ...result, shipping: result.shipping ?? current.shipping, policies: result.policies ?? current.policies, providers: result.providers ?? current.providers }));
      setSecrets({});
      setNotice(m.commerceSettingsSaved);
    } catch (reason) { setError(reason instanceof Error ? reason.message : m.requestFailed); }
    finally { setBusy(false); }
  }

  if (loading) return <p className="admin-loading-inline" role="status">{m.loading}</p>;

  return <section className="admin-section">
    <header><div><h2>{m.commerceSettings}</h2><p>{m.commerceSettingsNote}</p></div></header>
    {error && <p className="form-status" role="alert">{error}</p>}
    {notice && <p className="form-success" role="status">{notice}</p>}
    <form className="admin-form admin-form-complex commerce-settings-form" onSubmit={save}>
      <label className="checkbox-field"><input type="checkbox" checked={settings.checkoutEnabled} disabled={!canManage} onChange={(event) => setSettings((current) => ({ ...current, checkoutEnabled: event.target.checked }))} /><span>{m.commerceCheckoutEnabled}</span></label>
      <p className="form-hint">{m.commerceCheckoutGateNote}</p>

      <fieldset className="admin-form-group"><legend>{m.commerceShippingMethods}</legend>
        {settings.shipping.methods.map((method, index) => <fieldset className="admin-form-group commerce-method" key={`${method.code}-${index}`}>
          <legend>{method.code || m.commerceNewMethod}</legend>
          <div className="form-grid">
            <label className="field-label"><span>{m.commerceMethodCode}</span><input required maxLength={80} pattern="[a-zA-Z0-9_-]+" value={method.code} disabled={!canManage} onChange={(event) => updateMethod(index, { code: event.target.value })} /></label>
            <label className="checkbox-field"><input type="checkbox" checked={method.active} disabled={!canManage} onChange={(event) => updateMethod(index, { active: event.target.checked })} /><span>{m.active}</span></label>
          </div>
          <div className="form-grid">
            <label className="field-label"><span>{m.nameEnglish}</span><input required maxLength={120} value={method.nameEn} disabled={!canManage} onChange={(event) => updateMethod(index, { nameEn: event.target.value })} /></label>
            <label className="field-label"><span>{m.nameFrench}</span><input maxLength={120} value={method.nameFr} disabled={!canManage} onChange={(event) => updateMethod(index, { nameFr: event.target.value })} /></label>
          </div>
          <fieldset className="admin-form-group"><legend>{m.commerceMarkets}</legend><div className="admin-checkboxes">
            {markets.map((market) => { const methodCurrency = markets.find((item) => item.id === method.marketIds[0])?.currency; const sameCurrency = !methodCurrency || methodCurrency === market.currency; return <label className="checkbox-field" key={market.id}><input type="checkbox" checked={method.marketIds.includes(market.id)} disabled={!canManage || (!market.active && !method.marketIds.includes(market.id)) || (method.pricing === "flat_rate" && !sameCurrency && !method.marketIds.includes(market.id))} onChange={(event) => setMethodMarket(index, market.id, event.target.checked)} /><span>{market.countryName ?? market.countryCode} · {market.currency}</span></label>; })}
            <p className="form-hint">{m.commerceCurrencyMethodHint}</p>
            {!markets.length && <p className="form-hint">{m.commerceNoMarkets}</p>}
          </div></fieldset>
          <div className="form-grid">
            <label className="field-label"><span>{m.commercePricing}</span><select value={method.pricing} disabled={!canManage} onChange={(event) => { const pricing = event.target.value as ShippingMethod["pricing"]; const currency = markets.find((item) => item.id === method.marketIds[0])?.currency ?? null; updateMethod(index, { pricing, currency: pricing === "free" ? null : currency, amountMinor: pricing === "free" ? null : method.amountMinor }); }}><option value="flat_rate">{m.commerceFlatRate}</option><option value="free">{m.commerceFree}</option></select></label>
            {method.pricing === "flat_rate" && <><label className="field-label"><span>{m.commerceAmountMinor}</span><input type="number" min={0} step={1} required value={method.amountMinor ?? ""} disabled={!canManage} onChange={(event) => updateMethod(index, { amountMinor: event.target.value === "" ? null : Number(event.target.value) })} /></label><label className="field-label"><span>{m.currency}</span><input readOnly required value={method.currency ?? ""} /></label></>}
          </div>
          <div className="form-grid"><label className="field-label"><span>{m.commerceEstimateEnglish}</span><input maxLength={160} value={method.deliveryEstimateEn ?? ""} disabled={!canManage} onChange={(event) => updateMethod(index, { deliveryEstimateEn: event.target.value })} /></label><label className="field-label"><span>{m.commerceEstimateFrench}</span><input maxLength={160} value={method.deliveryEstimateFr ?? ""} disabled={!canManage} onChange={(event) => updateMethod(index, { deliveryEstimateFr: event.target.value })} /></label></div>
          {canManage && <button className="text-button" type="button" onClick={() => setSettings((current) => ({ ...current, shipping: { methods: current.shipping.methods.filter((_, at) => at !== index) } }))}>{m.remove}</button>}
        </fieldset>)}
        {canManage && <button className="button button-secondary" type="button" onClick={() => setSettings((current) => ({ ...current, shipping: { methods: [...current.shipping.methods, emptyMethod()] } }))}>{m.commerceAddMethod}</button>}
      </fieldset>

      <fieldset className="admin-form-group"><legend>{m.commercePaymentProviders}</legend>
        {providerDefinitions.map((definition) => <fieldset className="admin-form-group" key={definition.id}><legend>{definition.label}</legend>
          <label className="checkbox-field"><input type="checkbox" checked={Boolean(settings.providers[definition.id]?.enabled)} disabled={!canManage} onChange={(event) => updateProvider(definition.id, { enabled: event.target.checked })} /><span>{m.active}</span></label>
          {definition.fields.map((field) => {
            const configuredKey = field.configuredKey ?? (field.id === "secretKey" ? "secretConfigured" : field.id === "webhookSecret" ? "webhookSecretConfigured" : `${field.id}Configured`);
            const configured = Boolean(settings.providers[definition.id]?.[configuredKey]);
            const knownLabels: Record<string, string> = { publicKey: m.commercePublicKey, privateKey: m.commercePrivateKey, secretKey: m.commerceSecretKey, webhookSecret: m.commerceWebhookSecret };
            const fieldLabel = typeof field.label === "string" ? field.label : field.label?.[locale] ?? knownLabels[field.id] ?? field.id;
            return <label className="field-label" key={field.id}><span>{fieldLabel}</span><input type={field.secret ? "password" : "text"} autoComplete={field.secret ? "new-password" : "off"} required={Boolean(settings.providers[definition.id]?.enabled && field.required && !configured)} maxLength={1000} value={field.secret ? secrets[definition.id]?.[field.id] ?? "" : String(settings.providers[definition.id]?.[field.id] ?? "")} disabled={!canManage} placeholder={field.secret ? configured ? m.commerceSecretConfigured : m.commerceSecretMissing : ""} onChange={(event) => field.secret ? setSecrets((current) => ({ ...current, [definition.id]: { ...current[definition.id], [field.id]: event.target.value } })) : updateProvider(definition.id, { [field.id]: event.target.value })} /></label>;
          })}
          <p className="form-hint">{m.commerceSecretsNeverReturned}</p>
        </fieldset>)}
      </fieldset>

      <fieldset className="admin-form-group"><legend>{m.commercePolicies}</legend>
        {(["cancellation", "refund"] as const).map((key) => <fieldset className="admin-form-group" key={key}><legend>{key === "cancellation" ? m.commerceCancellationPolicy : m.commerceRefundPolicy}</legend>
          <label className="field-label"><span>{m.descriptionEnglish}</span><textarea maxLength={5000} value={settings.policies[key].en} disabled={!canManage} onChange={(event) => setSettings((current) => ({ ...current, policies: { ...current.policies, [key]: { ...current.policies[key], en: event.target.value } } }))} /></label>
          <label className="field-label"><span>{m.descriptionFrench}</span><textarea maxLength={5000} value={settings.policies[key].fr} disabled={!canManage} onChange={(event) => setSettings((current) => ({ ...current, policies: { ...current.policies, [key]: { ...current.policies[key], fr: event.target.value } } }))} /></label>
        </fieldset>)}
      </fieldset>
      {canManage && <div className="admin-form-actions"><button className="button button-primary" type="submit" disabled={busy}>{busy ? m.loading : m.saveChanges}</button></div>}
    </form>
  </section>;
}
