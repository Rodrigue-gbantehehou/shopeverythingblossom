"use client";

import { useCallback, useEffect, useState, type FormEvent } from "react";
import Link from "next/link";
import { getMessages, type Locale } from "@/lib/i18n";
import { useSession } from "@/lib/session";
import { CountrySelect } from "./country-select";

type Address = { id: string; label: string; recipientName: string; phone: string; countryCode: string; city: string; region: string | null; addressLine1: string; addressLine2: string | null; postalCode: string | null; defaultShipping: boolean; defaultBilling: boolean };
type AddressForm = Omit<Address, "id">;
const empty: AddressForm = { label: "", recipientName: "", phone: "", countryCode: "", city: "", region: "", addressLine1: "", addressLine2: "", postalCode: "", defaultShipping: false, defaultBilling: false };

export function AddressBook({ locale, embedded = false }: { locale: Locale; embedded?: boolean }) {
  const m = getMessages(locale); const { request, isAuthenticated, isRestoring } = useSession();
  const [items, setItems] = useState<Address[]>([]); const [form, setForm] = useState<AddressForm>(empty); const [editing, setEditing] = useState<string | null>(null); const [busy, setBusy] = useState(false); const [loading, setLoading] = useState(true); const [error, setError] = useState("");
  const load = useCallback(async () => {
    setLoading(true);
    try {
      const response = await request<Address[] | { items: Address[] }>("/api/v1/account/addresses?page=1&size=100", {}, { requiresAuth: true });
      setItems(Array.isArray(response) ? response : response.items);
      setError("");
    } catch {
      setError(m.requestFailed);
    } finally { setLoading(false); }
  }, [m.requestFailed, request]);
  useEffect(() => { if (!isRestoring && isAuthenticated) void load(); }, [isAuthenticated, isRestoring, load]);
  if (isRestoring) return embedded ? <p role="status">{m.loading}</p> : <main id="main-content" className="page-shell" aria-busy="true"><p role="status">{m.loading}</p></main>;
  if (!isAuthenticated) return embedded ? <div className="catalogue-message"><h2>{m.accountLoginRequired}</h2><Link className="button button-primary" href={`/${locale}/account/login`}>{m.signIn}</Link></div> : <main id="main-content" className="page-shell"><div className="catalogue-message"><h1>{m.accountLoginRequired}</h1><Link className="button button-primary" href={`/${locale}/account/login`}>{m.signIn}</Link></div></main>;
  function begin(address?: Address) { setEditing(address?.id ?? "new"); setForm(address ? { label: address.label, recipientName: address.recipientName, phone: address.phone, countryCode: address.countryCode, city: address.city, region: address.region ?? "", addressLine1: address.addressLine1, addressLine2: address.addressLine2 ?? "", postalCode: address.postalCode ?? "", defaultShipping: address.defaultShipping, defaultBilling: address.defaultBilling } : empty); setError(""); }
  async function save(event: FormEvent<HTMLFormElement>) { event.preventDefault(); setBusy(true); setError(""); try { await request(editing === "new" ? "/api/v1/account/addresses" : `/api/v1/account/addresses/${encodeURIComponent(editing!)}`, { method: editing === "new" ? "POST" : "PUT", body: JSON.stringify(form) }, { requiresAuth: true }); setEditing(null); await load(); } catch { setError(m.requestFailed); } finally { setBusy(false); } }
  async function remove(id: string) { if (!window.confirm(m.confirmDelete)) return; setBusy(true); setError(""); try { await request(`/api/v1/account/addresses/${encodeURIComponent(id)}`, { method: "DELETE" }, { requiresAuth: true }); await load(); } catch { setError(m.requestFailed); } finally { setBusy(false); } }
  const fields: [keyof AddressForm, string][] = [["label", m.addressLabel], ["recipientName", m.recipientName], ["phone", m.phone], ["countryCode", m.countryCode], ["city", m.city], ["region", m.region], ["addressLine1", m.addressLine1], ["addressLine2", m.addressLine2], ["postalCode", m.postalCode]];
  return <div>
    {embedded ? <h2 className="account-panel-title">{m.addressBook}</h2> : <div className="page-intro"><p className="eyebrow">{m.account}</p><h1>{m.addressBook}</h1></div>}
    {error && <div className="form-status" role="alert">{error}<button className="text-button" type="button" disabled={loading} onClick={() => void load()}>{loading ? m.loading : m.retry}</button></div>}
    {loading ? <p role="status">{m.loading}</p> : <div className="address-grid">{items.map((item) => <article className="admin-card" key={item.id}><h2>{item.label}</h2><p>{item.recipientName}<br />{item.addressLine1}<br />{item.city}, {item.countryCode}</p>{item.defaultShipping && <p className="address-default">{m.defaultShipping}</p>}{item.defaultBilling && <p className="address-default">{m.defaultBilling}</p>}<div className="inline-actions"><button className="text-button" type="button" disabled={busy} onClick={() => begin(item)}>{m.edit}</button><button className="text-button" type="button" disabled={busy} onClick={() => void remove(item.id)}>{m.deleteAddress}</button></div></article>)}</div>}
    {!loading && items.length === 0 && !editing && !error && <p>{m.noAddresses}</p>}
    {editing && <form className="form-stack address-form" onSubmit={save}><h2>{editing === "new" ? m.addAddress : m.editAddress}</h2><div className="form-grid">{fields.map(([key, label]) => <label className="field-label" key={key}><span>{label}</span>{key === "countryCode" ? <CountrySelect locale={locale} placeholder={m.chooseCountry} value={form.countryCode} onChange={(value) => setForm((prev) => ({ ...prev, countryCode: value }))} /> : <input required={["label", "recipientName", "phone", "city", "addressLine1"].includes(key)} value={form[key] as string} onChange={(e) => setForm((prev) => ({ ...prev, [key]: e.target.value }))} />}</label>)}</div>
      {([["defaultShipping", m.defaultShipping], ["defaultBilling", m.defaultBilling]] as const).map(([key, label]) => <label className="checkbox-field" key={key}><input type="checkbox" checked={form[key]} onChange={(e) => setForm((prev) => ({ ...prev, [key]: e.target.checked }))} /><span>{label}</span></label>)}
      <div className="inline-actions"><button className="button button-primary" disabled={busy}>{busy ? m.loading : m.saveAddress}</button><button className="text-button" type="button" disabled={busy} onClick={() => setEditing(null)}>{m.cancel}</button></div></form>}
    {!editing && <button className="button button-secondary" type="button" disabled={busy || loading} onClick={() => begin()}>{m.addAddress}</button>}
  </div>;
}
