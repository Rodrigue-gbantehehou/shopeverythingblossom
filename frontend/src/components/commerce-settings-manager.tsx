"use client";

import { useEffect, useState, type FormEvent } from "react";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { useSession } from "@/lib/session";

type ShippingMethod = {
  code: string; nameEn: string; nameFr: string; active: boolean;
  pricing: "flat_rate" | "free"; amountMinor: number | null; currency: string | null;
  deliveryEstimateEn: string | null; deliveryEstimateFr: string | null;
};
type ProviderField = { id: string; type?: string; label?: string | { en?: string; fr?: string }; secret: boolean; required?: boolean; configuredKey?: string; default?: string | boolean };
type ProviderDefinition = { id: string; label: string; fields: ProviderField[] };
type Provider = { enabled: boolean; [key: string]: string | boolean | null | undefined };
type CommerceSettings = {
  checkoutEnabled: boolean;
  shipping: { methods: ShippingMethod[] };
  policies: { cancellation: { en: string; fr: string }; refund: { en: string; fr: string } };
  providers: Record<string, Provider>;
  supportedProviders?: ProviderDefinition[];
};

const fallbackProviders: ProviderDefinition[] = [
  { id: "feexpay", label: "FeexPay", fields: [{ id: "apiKey", type: "password", label: { en: "Private API key", fr: "Clé API privée" }, secret: true, required: true, configuredKey: "apiKeyConfigured" }, { id: "shopId", label: { en: "Shop identifier", fr: "Identifiant de la boutique" }, secret: false, required: true }, { id: "webhookSecret", type: "password", secret: true, required: true, configuredKey: "webhookSecretConfigured" }] },
  { id: "flutterwave", label: "Flutterwave", fields: [{ id: "publicKey", secret: false }, { id: "secretKey", secret: true, required: true, configuredKey: "secretConfigured" }, { id: "webhookSecret", secret: true, required: true, configuredKey: "webhookSecretConfigured" }] },
  { id: "kkiapay", label: "Kkiapay", fields: [{ id: "publicKey", secret: false }, { id: "privateKey", secret: true, required: true, configuredKey: "privateKeyConfigured" }, { id: "secretKey", secret: true, required: true, configuredKey: "secretConfigured" }, { id: "webhookSecret", secret: true, required: true, configuredKey: "webhookSecretConfigured" }, { id: "sandbox", type: "checkbox", secret: false }] },
  { id: "fedapay", label: "FedaPay", fields: [{ id: "secretKey", type: "password", label: { en: "Live API secret key", fr: "Clé secrète API Live" }, secret: true, required: true, configuredKey: "secretConfigured" }, { id: "webhookSecret", type: "password", label: { en: "Live webhook signing secret", fr: "Secret de signature webhook Live" }, secret: true, required: true, configuredKey: "webhookSecretConfigured" }] },
];
const emptyProvider = (): Provider => ({ enabled: false, publicKey: "", sandbox: false, privateKeyConfigured: false, secretConfigured: false, webhookSecretConfigured: false });
const emptySettings = (): CommerceSettings => ({
  checkoutEnabled: false,
  shipping: { methods: [] },
  policies: { cancellation: { en: "", fr: "" }, refund: { en: "", fr: "" } },
  providers: { feexpay: emptyProvider(), flutterwave: emptyProvider(), kkiapay: emptyProvider(), fedapay: emptyProvider() },
});

export function CommerceSettingsManager({ locale, canManage }: { locale: Locale; canManage: boolean }) {
  const m = getMessages(locale);
  const { request } = useSession();
  const [settings, setSettings] = useState<CommerceSettings>(emptySettings);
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
        shipping: { methods: [] },
        policies: {
          cancellation: { ...fallback.policies.cancellation, ...value.policies?.cancellation },
          refund: { ...fallback.policies.refund, ...value.policies?.refund },
        },
        providers: { ...fallback.providers, ...value.providers },
        supportedProviders: value.supportedProviders ?? fallbackProviders,
      });
    }).catch((reason) => { if (active) setError(reason instanceof Error ? reason.message : m.requestFailed); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [locale, m.requestFailed, request]);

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
      shipping: { methods: [] },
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
      setSettings((current) => ({ ...current, ...result, shipping: { methods: [] }, policies: result.policies ?? current.policies, providers: result.providers ?? current.providers }));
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

      <section className="admin-card"><h3>{m.commerceShippingMethods}</h3><p>{m.shippingNegotiatedAfterOrder}</p></section>

      <fieldset className="admin-form-group"><legend>{m.commercePaymentProviders}</legend>
        {providerDefinitions.map((definition) => <fieldset className="admin-form-group" key={definition.id}><legend>{definition.label}</legend>
          <label className="checkbox-field"><input type="checkbox" checked={Boolean(settings.providers[definition.id]?.enabled)} disabled={!canManage} onChange={(event) => updateProvider(definition.id, { enabled: event.target.checked })} /><span>{m.active}</span></label>
          {settings.providers[definition.id]?.offeredAtCheckout === false && <p className="form-hint">{m.commerceProviderNotOffered}</p>}
          {definition.fields.map((field) => {
            const configuredKey = field.configuredKey ?? (field.id === "secretKey" ? "secretConfigured" : field.id === "webhookSecret" ? "webhookSecretConfigured" : `${field.id}Configured`);
            const configured = Boolean(settings.providers[definition.id]?.[configuredKey]);
            const knownLabels: Record<string, string> = { publicKey: m.commercePublicKey, privateKey: m.commercePrivateKey, secretKey: m.commerceSecretKey, webhookSecret: m.commerceWebhookSecret };
            const fieldLabel = typeof field.label === "string" ? field.label : field.label?.[locale] ?? knownLabels[field.id] ?? field.id;
            if (field.type === "checkbox") return <label className="checkbox-field" key={field.id}><input type="checkbox" checked={Boolean(settings.providers[definition.id]?.[field.id] ?? field.default)} disabled={!canManage} onChange={(event) => updateProvider(definition.id, { [field.id]: event.target.checked })} /><span>{fieldLabel}</span></label>;
            return <label className="field-label" key={field.id}><span>{fieldLabel}</span><input type={field.secret ? "password" : "text"} autoComplete={field.secret ? "new-password" : "off"} required={Boolean(settings.providers[definition.id]?.enabled && field.required && !configured)} maxLength={1000} value={field.secret ? secrets[definition.id]?.[field.id] ?? "" : String(settings.providers[definition.id]?.[field.id] ?? field.default ?? "")} disabled={!canManage} placeholder={field.secret ? configured ? m.commerceSecretConfigured : m.commerceSecretMissing : ""} onChange={(event) => field.secret ? setSecrets((current) => ({ ...current, [definition.id]: { ...current[definition.id], [field.id]: event.target.value } })) : updateProvider(definition.id, { [field.id]: event.target.value })} /></label>;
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
