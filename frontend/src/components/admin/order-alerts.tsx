"use client";

import { useCallback, useEffect, useState, type FormEvent } from "react";
import type { Locale } from "@/lib/i18n";
import { ApiRequestError, useSession } from "@/lib/session";
import type { Copy } from "./shared";

type OrderAlertSettings = { enabled: boolean; recipients: string[]; locale: Locale };

const path = "/api/v1/admin/order-alerts";
const maxRecipients = 5;
const fromText = (text: string) => [...new Set(text.split(/[\s,;]+/).map((item) => item.trim().toLowerCase()).filter(Boolean))];

/** Who receives an e-mail when an order is paid. The test always goes to the saved addresses. */
export function OrderAlertSettingsManager({ canManage, m }: { canManage: boolean; m: Copy }) {
  const { request } = useSession();
  const [saved, setSaved] = useState<OrderAlertSettings | null>(null);
  const [enabled, setEnabled] = useState(false);
  const [recipients, setRecipients] = useState("");
  const [language, setLanguage] = useState<Locale>("fr");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const apply = useCallback((settings: OrderAlertSettings) => { setSaved(settings); setEnabled(settings.enabled); setRecipients(settings.recipients.join("\n")); setLanguage(settings.locale); }, []);

  useEffect(() => {
    let current = true;
    request<OrderAlertSettings>(path, {}, { requiresAuth: true }).then((settings) => { if (current) apply(settings); }).catch(() => { if (current) setError(m.requestFailed); });
    return () => { current = false; };
  }, [apply, m.requestFailed, request]);

  const addresses = fromText(recipients);
  const changed = saved !== null && (enabled !== saved.enabled || language !== saved.locale || addresses.join() !== saved.recipients.join());

  async function save(event: FormEvent) {
    event.preventDefault(); setError(""); setNotice("");
    const invalid = addresses.find((address) => !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(address));
    if (invalid) { setError(m.orderAlertInvalid.replace("{email}", invalid)); return; }
    if (addresses.length > maxRecipients) { setError(m.orderAlertTooMany); return; }
    if (enabled && addresses.length === 0) { setError(m.orderAlertRequired); return; }
    setBusy(true);
    try {
      apply(await request<OrderAlertSettings>(path, { method: "PUT", body: JSON.stringify({ enabled, recipients: addresses, locale: language }) }, { requiresAuth: true }));
      setNotice(m.adminSaved);
    } catch (reason) { setError(reason instanceof ApiRequestError && reason.status === 422 ? m.orderAlertRefused : m.requestFailed); } finally { setBusy(false); }
  }

  async function sendTest() {
    setError(""); setNotice(""); setBusy(true);
    try { await request(`${path}/test`, { method: "POST" }, { requiresAuth: true }); setNotice(m.orderAlertTestSent); } catch (reason) { setError(reason instanceof ApiRequestError && reason.status === 502 ? m.orderAlertTestFailed : m.requestFailed); } finally { setBusy(false); }
  }

  return <section className="admin-section">
    <header><div><h2>{m.orderAlerts}</h2><p>{m.orderAlertsNote}</p></div></header>
    {saved === null ? !error && <p role="status">{m.loading}</p> : <form className="admin-card admin-alerts-form" onSubmit={(event) => void save(event)} noValidate>
      <label className="checkbox-field"><input type="checkbox" checked={enabled} disabled={!canManage || busy} onChange={(event) => setEnabled(event.target.checked)} /><span>{m.orderAlertEnabled}</span></label>
      <label className="field-label"><span>{m.orderAlertRecipients}</span><textarea rows={3} inputMode="email" autoComplete="off" spellCheck={false} value={recipients} disabled={!canManage || busy} onChange={(event) => setRecipients(event.target.value)} /><small>{m.orderAlertRecipientsHint}</small></label>
      <label className="field-label"><span>{m.orderAlertLanguage}</span><select value={language} disabled={!canManage || busy} onChange={(event) => setLanguage(event.target.value as Locale)}><option value="fr">Français</option><option value="en">English</option></select></label>
      {canManage && <div className="inline-actions"><button type="submit" className="button button-primary" disabled={busy || !changed}>{m.save}</button><button type="button" className="button button-secondary" disabled={busy || changed || saved.recipients.length === 0} onClick={() => void sendTest()}>{m.orderAlertTest}</button></div>}
      {canManage && changed && <p className="admin-alerts-hint">{m.orderAlertSaveFirst}</p>}
    </form>}
    {error && <p role="alert" className="form-status">{error}</p>}
    {notice && <p role="status" className="form-success">{notice}</p>}
  </section>;
}
