"use client";

import Link from "next/link";
import Image from "next/image";
import { usePathname, useRouter } from "next/navigation";
import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { resolveProductImage } from "@/lib/catalog";
import { ApiRequestError, useSession } from "@/lib/session";
import { CmsPage, FaqItem, NewsletterRecord, NewsletterCampaign, NewsletterAudiencePreview, Copy, recordList, ManagerProps, LoadMoreButton, AdminTable, AdminSectionHeader, ContentManagerProps, Toggle, AdminFormTitle, FormActions, AdminListAndForm, useFormRecord } from "./shared";

export function NewsletterSubscriberExport({ locale, m }: { locale: Locale; m: Copy }) {
  const { request } = useSession();
  const [busy, setBusy] = useState(false);
  const [status, setStatus] = useState("");

  async function exportSubscribers() {
    if (busy) return;
    setBusy(true);
    setStatus("");
    try {
      const records: NewsletterRecord[] = [];
      for (let page = 1; ; page += 1) {
        const result = await request<NewsletterRecord[] | { items?: NewsletterRecord[] }>(`/api/v1/admin/newsletter/subscribers?page=${page}&size=100`, {}, { requiresAuth: true });
        const items = recordList(result);
        records.push(...items);
        if (items.length < 100) break;
      }

      const active = records.filter((record) => Boolean(record.consentAt) && record.unsubscribedAt === null);
      if (active.length === 0) {
        setStatus(m.newsletterExportEmpty);
        return;
      }

      const csvCell = (value: string) => {
        const safeValue = /^[=+\-@]/.test(value) ? `'${value}` : value;
        return `"${safeValue.replace(/"/g, '""')}"`;
      };
      const lines = [
        ["email", "language", "consent_recorded_at", "email_confirmed_at"].map(csvCell).join(","),
        ...active.map((record) => [record.email, record.locale, record.consentAt, record.confirmedAt ?? ""].map(csvCell).join(",")),
      ];
      const blob = new Blob([`\uFEFF${lines.join("\r\n")}`], { type: "text/csv;charset=utf-8" });
      const url = URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = url;
      link.download = `newsletter-subscribers-${new Date().toISOString().slice(0, 10)}.csv`;
      document.body.append(link);
      link.click();
      link.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      setStatus(m.newsletterExportComplete.replace("{count}", String(active.length)));
    } catch (reason) {
      setStatus(reason instanceof Error ? reason.message : m.requestFailed);
    } finally {
      setBusy(false);
    }
  }

  return <div className="newsletter-export-control"><button className="text-button" type="button" onClick={() => void exportSubscribers()} disabled={busy}>{busy ? m.loading : m.newsletterExportSubscribers}</button><p>{m.newsletterExportNote}</p>{status && <span role="status">{status}</span>}</div>;
}

export function CmsPageManager({ locale, pages, formRecord, busy, m, submit, listProps }: ContentManagerProps & { pages: CmsPage[]; listProps: Pick<ManagerProps, "hasMore" | "loadingMore" | "loadMore" | "m"> }) {
  const [id, setId] = useState(""); const [key, setKey] = useState(""); const [published, setPublished] = useState(false);
  const empty = { title: "", slug: "", body: "", seoTitle: "", seoDescription: "" };
  const [en, setEn] = useState(empty); const [fr, setFr] = useState(empty); const [includeFr, setIncludeFr] = useState(false);
  function choose(value: string) { setId(value); const row = pages.find((item) => item.id === value); setKey(row?.key ?? ""); setPublished(row?.published ?? false); setEn({ ...empty, ...row?.translations.en, slug: row?.translations.en?.slug ?? "", seoTitle: row?.translations.en?.seoTitle ?? "", seoDescription: row?.translations.en?.seoDescription ?? "" }); setFr({ ...empty, ...row?.translations.fr, slug: row?.translations.fr?.slug ?? "", seoTitle: row?.translations.fr?.seoTitle ?? "", seoDescription: row?.translations.fr?.seoDescription ?? "" }); setIncludeFr(Boolean(row?.translations.fr)); }
  function save(event: FormEvent) { event.preventDefault(); const translations: Record<string, typeof en> = { en }; if (includeFr) translations.fr = fr; void submit(id ? `/api/v1/admin/pages/${encodeURIComponent(id)}` : "/api/v1/admin/pages", id ? "PUT" : "POST", { ...(id ? {} : { key }), published, translations }, m.adminSaved); }
  const fields = (lang: "en" | "fr", value: typeof en, set: (v: typeof en) => void) => <fieldset className="translation-fields"><legend>{lang === "en" ? m.languageEnglish : m.languageFrench}</legend><label className="field-label"><span>{m.contentTitle}</span><input required value={value.title} onChange={(e) => set({ ...value, title: e.target.value })} /></label><label className="field-label"><span>{m.slug}</span><input value={value.slug} onChange={(e) => set({ ...value, slug: e.target.value })} /></label><label className="field-label"><span>{m.contentBody}</span><textarea required rows={8} value={value.body} onChange={(e) => set({ ...value, body: e.target.value })} /></label><label className="field-label"><span>{m.seoTitle}</span><input value={value.seoTitle} onChange={(e) => set({ ...value, seoTitle: e.target.value })} /></label><label className="field-label"><span>{m.seoDescription}</span><textarea rows={3} value={value.seoDescription} onChange={(e) => set({ ...value, seoDescription: e.target.value })} /></label></fieldset>;
  const known = useFormRecord(formRecord, pages, choose);
  return <AdminListAndForm formRecord={formRecord} openId={id} known={known} m={m} list={<section className="admin-section"><AdminSectionHeader title={m.adminContentPages} note={m.contentAdminNote} m={m} formResource="pages" /><AdminTable formResource="pages" headers={[m.contentTitle, m.contentKey, m.published]} emptyLabel={m.noAdminRecords} rows={pages.map((row) => ({ id: row.id, label: row.translations[locale]?.title ?? row.translations.en?.title ?? row.key, cells: [row.key, row.published ? m.published : m.unpublished] }))} /><LoadMoreButton resource="pages" props={listProps} /></section>} form={<form className="admin-form admin-form-complex" onSubmit={save}><AdminFormTitle title={id ? m.editContentPage : m.createContentPage} m={m} />{!id && <label className="field-label"><span>{m.contentKey}</span><input required pattern="[a-z0-9][a-z0-9_-]{0,99}" value={key} onChange={(e) => setKey(e.target.value)} /></label>}<Toggle label={m.published} checked={published} set={setPublished} />{fields("en", en, setEn)}<Toggle label={m.addFrenchTranslation} checked={includeFr} set={setIncludeFr} />{includeFr && fields("fr", fr, setFr)}<FormActions busy={busy} m={m} editing={Boolean(id)} /></form>} />;
}

export function FaqManager({ locale, faqs, formRecord, busy, m, submit }: ContentManagerProps & { faqs: FaqItem[] }) {
  const [id, setId] = useState(""); const [position, setPosition] = useState("0"); const [published, setPublished] = useState(false); const empty = { question: "", answer: "" }; const [en, setEn] = useState(empty); const [fr, setFr] = useState(empty); const [includeFr, setIncludeFr] = useState(false);
  function choose(value: string) { setId(value); const row = faqs.find((item) => item.id === value); setPosition(String(row?.position ?? 0)); setPublished(row?.published ?? false); setEn({ ...empty, ...row?.translations.en }); setFr({ ...empty, ...row?.translations.fr }); setIncludeFr(Boolean(row?.translations.fr)); }
  function save(event: FormEvent) { event.preventDefault(); const translations: Record<string, typeof en> = { en }; if (includeFr) translations.fr = fr; void submit(id ? `/api/v1/admin/faqs/${encodeURIComponent(id)}` : "/api/v1/admin/faqs", id ? "PUT" : "POST", { position: Number(position), published, translations }, m.adminSaved); }
  const fields = (lang: "en" | "fr", value: typeof en, set: (v: typeof en) => void) => <fieldset className="translation-fields"><legend>{lang === "en" ? m.languageEnglish : m.languageFrench}</legend><label className="field-label"><span>{m.faqQuestion}</span><input required value={value.question} onChange={(e) => set({ ...value, question: e.target.value })} /></label><label className="field-label"><span>{m.faqAnswer}</span><textarea required rows={5} value={value.answer} onChange={(e) => set({ ...value, answer: e.target.value })} /></label></fieldset>;
  const known = useFormRecord(formRecord, faqs, choose);
  return <AdminListAndForm formRecord={formRecord} openId={id} known={known} m={m} list={<section className="admin-section"><AdminSectionHeader title={m.adminFaqs} note={m.faqAdminNote} m={m} formResource="faqs" /><AdminTable formResource="faqs" headers={[m.faqQuestion, m.position, m.published]} emptyLabel={m.noAdminRecords} rows={faqs.map((row) => ({ id: row.id, label: row.translations[locale]?.question ?? row.translations.en?.question ?? row.id, cells: [row.position, row.published ? m.published : m.unpublished] }))} /></section>} form={<form className="admin-form admin-form-complex" onSubmit={save}><AdminFormTitle title={id ? m.editFaq : m.createFaq} m={m} /><label className="field-label"><span>{m.position}</span><input required type="number" min="0" step="1" value={position} onChange={(e) => setPosition(e.target.value)} /></label><Toggle label={m.published} checked={published} set={setPublished} />{fields("en", en, setEn)}<Toggle label={m.addFrenchTranslation} checked={includeFr} set={setIncludeFr} />{includeFr && fields("fr", fr, setFr)}<FormActions busy={busy} m={m} editing={Boolean(id)} /></form>} />;
}

/** Not shown for now: drafts could not be sent. See docs/decisions/2026-12-31-finitions-affichage-google.md. */
export function NewsletterCampaignManager({ campaigns, formRecord, canManage, busy, m, submit, reportError }: ContentManagerProps & { campaigns: NewsletterCampaign[]; canManage: boolean; reportError: (message: string) => void }) {
  const { request } = useSession();
  const empty = { subject: "", body: "" };
  const [id, setId] = useState(""); const [name, setName] = useState(""); const [en, setEn] = useState(empty); const [fr, setFr] = useState(empty); const [includeFr, setIncludeFr] = useState(false);
  const [preview, setPreview] = useState<NewsletterAudiencePreview | null>(null); const [previewBusy, setPreviewBusy] = useState(false);
  function choose(value: string) { setId(value); const row = campaigns.find((item) => item.id === value); setName(row?.name ?? ""); setEn({ ...empty, ...row?.translations.en }); setFr({ ...empty, ...row?.translations.fr }); setIncludeFr(Boolean(row?.translations.fr)); setPreview(null); }
  function save(event: FormEvent) { event.preventDefault(); const translations: Record<string, typeof en> = { en }; if (includeFr) translations.fr = fr; void submit(id ? `/api/v1/admin/newsletter/campaigns/${encodeURIComponent(id)}` : "/api/v1/admin/newsletter/campaigns", id ? "PUT" : "POST", { name, translations }, m.adminSaved); }
  async function previewAudience() { if (!id) return; setPreviewBusy(true); reportError(""); setPreview(null); try { setPreview(await request<NewsletterAudiencePreview>(`/api/v1/admin/newsletter/campaigns/${encodeURIComponent(id)}/preview`, {}, { requiresAuth: true })); } catch (reason) { reportError(reason instanceof Error ? reason.message : m.requestFailed); } finally { setPreviewBusy(false); } }
  const translationFields = (language: "en" | "fr", value: typeof en, set: (next: typeof en) => void) => <fieldset className="translation-fields"><legend>{language === "en" ? m.languageEnglish : m.languageFrench}</legend><label className="field-label"><span>{m.campaignSubject}</span><input required maxLength={180} value={value.subject} onChange={(event) => set({ ...value, subject: event.target.value })} /></label><label className="field-label"><span>{m.campaignBody}</span><textarea required maxLength={20000} rows={7} value={value.body} onChange={(event) => set({ ...value, body: event.target.value })} /></label></fieldset>;
  const known = useFormRecord(formRecord, campaigns, choose);
  return <AdminListAndForm formRecord={formRecord} openId={id} known={known} m={m} list={<section className="admin-section newsletter-campaign-section"><AdminSectionHeader title={m.newsletterCampaigns} note={`${m.newsletterCampaignNote} · ${m.newsletterSendState}`} m={m} formResource="newsletter" /><AdminTable formResource="newsletter" headers={[m.campaignName, m.adminStatus, m.language]} emptyLabel={m.noNewsletterCampaigns} rows={campaigns.map((campaign) => ({ id: campaign.id, label: campaign.name, cells: [m.campaignDraft, Object.keys(campaign.translations).map((key) => key.toUpperCase()).join(", ")] }))} /></section>} form={<>
    {id && <div className="newsletter-preview"><button type="button" className="button button-secondary" disabled={previewBusy} onClick={() => void previewAudience()}>{previewBusy ? m.loading : m.previewNewsletterAudience}</button>{preview && <div role="status"><strong>{m.newsletterEligibleRecipients}: {preview.eligibleRecipients}</strong><p>EN: {preview.eligibleByLocale.en} · FR: {preview.eligibleByLocale.fr}</p><p>{m.newsletterSendState}</p><p>{m.newsletterNoSendNotice}</p></div>}</div>}
    {canManage && <form className="admin-form admin-form-complex" onSubmit={save}><AdminFormTitle title={id ? m.editNewsletterCampaign : m.createNewsletterCampaign} m={m} /><p className="form-hint">{m.newsletterNoSendNotice}</p><label className="field-label"><span>{m.campaignName}</span><input required maxLength={120} value={name} onChange={(event) => setName(event.target.value)} /></label>{translationFields("en", en, setEn)}<Toggle label={m.addFrenchTranslation} checked={includeFr} set={setIncludeFr} />{includeFr && translationFields("fr", fr, setFr)}<FormActions busy={busy} m={m} editing={Boolean(id)} /></form>}
  </>} />;
}
