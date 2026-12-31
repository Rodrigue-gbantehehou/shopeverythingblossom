"use client";

import Link from "next/link";
import Image from "next/image";
import { usePathname, useRouter } from "next/navigation";
import { useCallback, useContext, useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { resolveProductImage } from "@/lib/catalog";
import { ApiRequestError, useSession } from "@/lib/session";
import { AdminCanManage, Media, Banner, Copy, adminRootPath, recordList, AdminTable, AdminSectionHeader, ContentManagerProps, Toggle, AdminFormTitle, FormActions } from "./shared";

export function AdminMediaPicker({ label, media, value, onChange, onUploaded, m, allowNone = false, canUpload = false, noneLabel }: { label: string; media: Media[]; value: string; onChange: (path: string) => void; onUploaded: (item: Media) => void; m: Copy; allowNone?: boolean; canUpload?: boolean; noneLabel?: string }) {
  const { request } = useSession();
  const [open, setOpen] = useState(false);
  const triggerRef = useRef<HTMLButtonElement>(null);
  const directUploadRef = useRef<HTMLInputElement>(null);
  const dialogRef = useRef<HTMLElement>(null);
  const [view, setView] = useState<"library" | "upload">("library");
  const [search, setSearch] = useState("");
  const [file, setFile] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const filtered = media.filter((item) => item.path.toLocaleLowerCase().includes(search.trim().toLocaleLowerCase()));
  const selected = media.find((item) => item.path === value) ?? (value ? { path: value, size: 0 } : undefined);
  const fileName = (path: string) => path.split("/").pop() ?? path;

  useEffect(() => {
    if (!open) return;
    dialogRef.current?.focus();
    const manageDialogKeys = (event: KeyboardEvent) => {
      if (event.key === "Escape") { setOpen(false); return; }
      if (event.key !== "Tab" || !dialogRef.current) return;
      const focusable = [...dialogRef.current.querySelectorAll<HTMLElement>('button:not([disabled]), input:not([disabled])')];
      if (!focusable.length) return;
      if (event.shiftKey && document.activeElement === focusable[0]) { event.preventDefault(); focusable.at(-1)?.focus(); }
      else if (!event.shiftKey && document.activeElement === focusable.at(-1)) { event.preventDefault(); focusable[0].focus(); }
    };
    window.addEventListener("keydown", manageDialogKeys);
    return () => { window.removeEventListener("keydown", manageDialogKeys); triggerRef.current?.focus(); };
  }, [open]);

  async function uploadFile(selectedFile: File, closeDialog: boolean) {
    if (selectedFile.size > 5 * 1024 * 1024) { setError(m.mediaTooLarge); return; }
    setBusy(true); setError("");
    const body = new FormData(); body.append("file", selectedFile);
    try {
      const uploaded = await request<Media>("/api/v1/admin/media", { method: "POST", body }, { requiresAuth: true });
      onUploaded(uploaded); onChange(uploaded.path); setFile(null); setView("library"); if (closeDialog) setOpen(false);
    } catch (reason) { setError(reason instanceof Error ? reason.message : m.requestFailed); }
    finally { setBusy(false); }
  }
  async function upload() { if (file) await uploadFile(file, true); }

  function choose(path: string) { onChange(path); setOpen(false); setError(""); }
  return <div className="admin-media-picker">
    <span className="admin-media-picker-label">{label}</span>
    <div className="admin-media-picker-selection">
      {selected ? <><img src={resolveProductImage(selected.path) ?? ""} alt="" /><span title={fileName(selected.path)}>{fileName(selected.path)}</span></> : <span className="admin-media-picker-placeholder">{noneLabel ?? m.noProductImage}</span>}
      <button ref={triggerRef} className="button button-secondary" type="button" onClick={() => { setOpen(true); setView("library"); }}>{m.selectMedia}</button>
      {canUpload && <><input ref={directUploadRef} className="visually-hidden" type="file" accept="image/jpeg,image/png,image/webp" disabled={busy} onChange={(event) => { const selectedFile = event.currentTarget.files?.[0]; event.currentTarget.value = ""; if (selectedFile) void uploadFile(selectedFile, false); }} /><button className="button button-primary" type="button" disabled={busy} onClick={() => directUploadRef.current?.click()}>{busy ? m.loading : m.uploadAndUseImage}</button></>}
      {value && allowNone && <button className="text-button" type="button" onClick={() => choose("")}>{noneLabel ?? m.noProductImage}</button>}
    </div>
    {error && !open && <p role="alert" className="form-status">{error}</p>}
    {open && <div className="admin-media-modal-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget) setOpen(false); }}>
      <section ref={dialogRef} className="admin-media-modal" role="dialog" aria-modal="true" aria-label={label} tabIndex={-1}>
        <header className="admin-media-modal-header"><div><h3>{label}</h3><p>{m.mediaAdminNote}</p></div><button className="text-button" type="button" onClick={() => setOpen(false)}>{m.cancel}</button></header>
        <nav className="admin-tabs" aria-label={label}>
          <button type="button" aria-current={view === "library" ? "page" : undefined} onClick={() => { setView("library"); setError(""); }}>{m.mediaLibraryTab} <span>{media.length}</span></button>
          {canUpload && <button type="button" aria-current={view === "upload" ? "page" : undefined} onClick={() => { setView("upload"); setError(""); }}>{m.mediaUploadTab}</button>}
        </nav>
        <div className="admin-media-modal-body">{view === "library" ? <>
          <label className="admin-media-picker-search"><span className="visually-hidden">{m.mediaSearch}</span><input type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder={m.mediaSearch} /></label>
          <div className="admin-media-picker-grid">
            {allowNone && <button className={`admin-media-choice admin-media-choice-none${value ? "" : " is-selected"}`} type="button" onClick={() => choose("")}>{noneLabel ?? m.noProductImage}</button>}
            {filtered.map((item) => <button className={`admin-media-choice${value === item.path ? " is-selected" : ""}`} type="button" key={item.path} title={fileName(item.path)} aria-pressed={value === item.path} onClick={() => choose(item.path)}><img src={resolveProductImage(item.path) ?? ""} alt="" loading="lazy" /><span>{fileName(item.path)}</span></button>)}
          </div>
          {filtered.length === 0 && <p className="admin-media-picker-empty">{search ? m.noMediaSearch : m.noMedia}</p>}
        </> : <div className="admin-media-upload-picker"><label className="admin-media-dropzone"><span className="admin-media-upload-icon" aria-hidden="true">＋</span><strong>{m.uploadImage}</strong><span>{file?.name ?? m.mediaChooseFile}</span><input type="file" accept="image/jpeg,image/png,image/webp" disabled={busy} onChange={(event) => { setFile(event.currentTarget.files?.[0] ?? null); event.currentTarget.value = ""; }} /></label><p className="form-hint">{m.mediaFileLimit}</p>{error && <p role="alert" className="form-status">{error}</p>}<button className="button button-primary" type="button" disabled={busy || !file} onClick={() => void upload()}>{busy ? m.loading : m.uploadImage}</button></div>}</div>
      </section>
    </div>}
  </div>;
}

export function MediaManager({ media, m, refresh, onUploaded, reportError, uploadOnly }: { media: Media[]; m: Copy; refresh: () => Promise<void>; onUploaded: (item: Media) => void; reportError: (message: string) => void; uploadOnly: boolean }) {
  const { request } = useSession();
  const pathname = usePathname();
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [view, setView] = useState<"library" | "upload">(uploadOnly ? "upload" : "library");
  const [search, setSearch] = useState("");
  const [selectedFile, setSelectedFile] = useState("");
  useEffect(() => setView(uploadOnly ? "upload" : "library"), [uploadOnly]);

  async function upload(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const file = new FormData(form).get("file");
    if (!(file instanceof File)) return;
    if (file.size > 5 * 1024 * 1024) { reportError(m.mediaTooLarge); return; }
    const data = new FormData();
    data.append("file", file);
    setBusy(true);
    reportError("");
    try {
      const uploaded = await request<Media>("/api/v1/admin/media", { method: "POST", body: data }, { requiresAuth: true });
      onUploaded(uploaded);
      form.reset();
      setSelectedFile("");
      setView("library");
      if (uploadOnly) router.push(adminRootPath(pathname));
    } catch (reason) {
      reportError(reason instanceof Error ? reason.message : m.requestFailed);
    } finally {
      setBusy(false);
    }
  }

  async function remove(item: Media) {
    const filename = item.path.split("/").pop();
    if (!filename || !window.confirm(m.mediaDeleteConfirm)) return;
    setBusy(true);
    reportError("");
    try {
      await request<void>(`/api/v1/admin/media/${encodeURIComponent(filename)}`, { method: "DELETE" }, { requiresAuth: true });
      await refresh();
    } catch (reason) {
      reportError(reason instanceof Error ? reason.message : m.requestFailed);
    } finally {
      setBusy(false);
    }
  }

  const filteredMedia = media.filter((item) => item.path.toLocaleLowerCase().includes(search.trim().toLocaleLowerCase()));
  const fileName = (path: string) => path.split("/").pop() ?? path;

  const canManage = useContext(AdminCanManage);

  return <section className={`admin-section admin-media-library${uploadOnly ? " admin-media-upload-page" : ""}`}>
    <AdminSectionHeader title={m.adminMedia} note={m.mediaAdminNote} m={m} canCreate={!uploadOnly} />
    <nav className="admin-tabs admin-media-tabs" aria-label={m.adminMedia}>
      <button type="button" aria-current={view === "library" ? "page" : undefined} onClick={() => setView("library")}>{m.mediaLibraryTab}<span>{media.length}</span></button>
    </nav>
    {view === "library" ? <>
      <div className="admin-media-toolbar">
        <label className="admin-media-search"><span className="visually-hidden">{m.mediaSearch}</span><input type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder={m.mediaSearch} /></label>
        <span className="admin-media-count">{filteredMedia.length} {m.adminRecordsCount}</span>
      </div>
      {filteredMedia.length ? <div className="admin-media-grid">{filteredMedia.map((item) => <article className="admin-media-card" key={item.path}>
        <div className="admin-media-preview"><img src={`${process.env.NEXT_PUBLIC_API_BASE_URL ?? "http://localhost:8000"}${item.path}`} alt="" loading="lazy" /></div>
        <div className="admin-media-details"><strong title={fileName(item.path)}>{fileName(item.path)}</strong><span>{(item.size / 1024).toFixed(1)} KB</span></div>
        {canManage && <button type="button" className="text-button admin-media-delete" disabled={busy} onClick={() => void remove(item)}>{m.delete}</button>}
      </article>)}</div> : <div className="admin-media-empty"><p>{search ? m.noMediaSearch : m.noMedia}</p>{!search && canManage && <button type="button" className="button button-secondary" onClick={() => setView("upload")}>{m.mediaUploadTab}</button>}</div>}
    </> : <form className="admin-media-upload" onSubmit={(event) => void upload(event)}>
      <label className="admin-media-dropzone"><span className="admin-media-upload-icon" aria-hidden="true">＋</span><strong>{m.uploadImage}</strong><span>{selectedFile || m.mediaChooseFile}</span><input required name="file" type="file" accept="image/jpeg,image/png,image/webp" disabled={busy} onChange={(event) => setSelectedFile(event.currentTarget.files?.[0]?.name ?? "")} /></label>
      <p className="form-hint">{m.mediaFileLimit}</p>
      <div className="inline-actions"><button className="button button-primary" disabled={busy || !selectedFile}>{busy ? m.loading : m.uploadImage}</button></div>
    </form>}
  </section>;
}

export function BannerManager({ banners, locale, canUploadMedia, busy, m, submit, refresh, reportError }: ContentManagerProps & { banners: Banner[]; canUploadMedia: boolean; refresh: () => Promise<void>; reportError: (message: string) => void }) {
  type CampaignCopy = { heading: string; body: string; callToActionLabel: string; callToActionReference: string };
  type CampaignCategory = { id: string; name: string | null; parentId: string | null };
  const { request } = useSession(); const [id, setId] = useState(""); const [kind, setKind] = useState<"product" | "message">("product"); const [imagePath, setImagePath] = useState(""); const [mobileImagePath, setMobileImagePath] = useState(""); const [position, setPosition] = useState("0"); const [active, setActive] = useState(true); const [startsAt, setStartsAt] = useState(""); const [endsAt, setEndsAt] = useState(""); const emptyCopy = (): CampaignCopy => ({ heading: "", body: "", callToActionLabel: "", callToActionReference: "shop" }); const [en, setEn] = useState<CampaignCopy>(emptyCopy); const [fr, setFr] = useState<CampaignCopy>(emptyCopy); const [includeFr, setIncludeFr] = useState(false); const [media, setMedia] = useState<Media[]>([]); const [categories, setCategories] = useState<CampaignCategory[]>([]);
  useEffect(() => { void request<Media[] | { items: Media[] }>("/api/v1/admin/media", {}, { requiresAuth: true }).then((result) => setMedia(recordList(result))).catch((reason) => reportError(reason instanceof Error ? reason.message : m.requestFailed)); }, [m.requestFailed, reportError, request]);
  useEffect(() => { void request<CampaignCategory[] | { items: CampaignCategory[] }>(`/api/v1/categories?page=1&size=100&lang=${locale}`).then((result) => setCategories(recordList(result))).catch((reason) => reportError(reason instanceof Error ? reason.message : m.requestFailed)); }, [locale, m.requestFailed, reportError, request]);
  function choose(value: string) { setId(value); const row = banners.find((item) => item.id === value); setKind(row?.kind ?? "product"); setImagePath(row?.imagePath ?? ""); setMobileImagePath(row?.mobileImagePath ?? ""); setPosition(String(row?.position ?? 0)); setActive(row?.active ?? true); setStartsAt(row?.startsAt ? row.startsAt.slice(0, 16) : ""); setEndsAt(row?.endsAt ? row.endsAt.slice(0, 16) : ""); setEn({ heading: row?.translations.en?.heading ?? "", body: row?.translations.en?.body ?? "", callToActionLabel: row?.translations.en?.callToActionLabel ?? "", callToActionReference: row?.translations.en?.callToActionReference ?? "shop" }); setFr({ heading: row?.translations.fr?.heading ?? "", body: row?.translations.fr?.body ?? "", callToActionLabel: row?.translations.fr?.callToActionLabel ?? "", callToActionReference: row?.translations.fr?.callToActionReference ?? "shop" }); setIncludeFr(Boolean(row?.translations.fr)); }
  async function remove() { if (!id) return; try { await request<void>(`/api/v1/admin/banners/${encodeURIComponent(id)}`, { method: "DELETE" }, { requiresAuth: true }); choose(""); await refresh(); } catch (reason) { reportError(reason instanceof Error ? reason.message : m.requestFailed); } }
  function save(event: FormEvent) { event.preventDefault(); if (kind === "product" && !imagePath) { reportError(m.selectMedia); return; } const translations: Record<string, CampaignCopy> = { en }; if (includeFr) translations.fr = fr; const asDate = (value: string) => value ? new Date(value).toISOString() : null; void submit(id ? `/api/v1/admin/banners/${encodeURIComponent(id)}` : "/api/v1/admin/banners", id ? "PUT" : "POST", { kind, imagePath: kind === "product" ? imagePath : null, mobileImagePath: kind === "product" ? mobileImagePath || null : null, position: Number(position), active, startsAt: asDate(startsAt), endsAt: asDate(endsAt), translations }, m.adminSaved, () => choose("")); }
  const translationFields = (lang: "en" | "fr", value: CampaignCopy, set: (v: CampaignCopy) => void) => <fieldset className="translation-fields"><legend>{lang === "en" ? m.languageEnglish : m.languageFrench}</legend><label className="field-label"><span>{m.bannerHeading}</span><input maxLength={180} required value={value.heading} onChange={(e) => set({ ...value, heading: e.target.value })} /></label><label className="field-label"><span>{m.bannerBody}</span><textarea rows={4} maxLength={20000} value={value.body} onChange={(e) => set({ ...value, body: e.target.value })} /></label>{kind === "message" && <div className="form-grid"><label className="field-label"><span>{m.bannerCtaLabel}</span><input maxLength={80} required value={value.callToActionLabel} onChange={(e) => set({ ...value, callToActionLabel: e.target.value })} /></label><label className="field-label"><span>{m.bannerDestination}</span><select required value={value.callToActionReference} onChange={(e) => set({ ...value, callToActionReference: e.target.value })}><option value="shop">{m.bannerShopDestination}</option>{categories.map((category) => <option key={category.id} value={`category:${category.id}`}>{category.name ?? category.id}</option>)}</select></label></div>}</fieldset>;
  return <section className="admin-section">
    <AdminSectionHeader title={m.adminBanners} note={m.bannerAdminNote} m={m} />
    <AdminTable headers={[m.bannerHeading, m.bannerImage, m.adminStatus, m.edit]} emptyLabel={m.noAdminRecords} rows={banners.map((row) => ({ id: row.id, label: row.translations[locale]?.heading ?? row.translations.en?.heading ?? row.id, cells: [row.imagePath ?? m.bannerTextOnly, row.active ? m.active : m.inactive, m.edit], selected: id === row.id, onSelect: () => choose(row.id) }))} />
    <form className="admin-form admin-form-complex" onSubmit={save}>
      <AdminFormTitle title={id ? m.editBanner : m.createBanner} m={m} />
      <label className="field-label"><span>{m.bannerKind}</span><select value={kind} onChange={(event) => { const next = event.target.value as "product" | "message"; setKind(next); if (next === "message") { setImagePath(""); setMobileImagePath(""); } }}><option value="product">{m.bannerProduct}</option><option value="message">{m.bannerMessage}</option></select></label>
      {kind === "product" && <><AdminMediaPicker label={m.bannerImage} media={media} value={imagePath} onChange={setImagePath} onUploaded={(item) => setMedia((items) => [item, ...items.filter((row) => row.path !== item.path)])} canUpload={canUploadMedia} m={m} /><AdminMediaPicker label={m.bannerMobileImage} media={media} value={mobileImagePath} onChange={setMobileImagePath} onUploaded={(item) => setMedia((items) => [item, ...items.filter((row) => row.path !== item.path)])} canUpload={canUploadMedia} m={m} allowNone noneLabel={m.noMobileImage} /></>}
      <div className="form-grid"><label className="field-label"><span>{m.position}</span><input type="number" min="0" step="1" value={position} onChange={(e) => setPosition(e.target.value)} /></label><Toggle label={m.active} checked={active} set={setActive} /></div>
      <div className="form-grid"><label className="field-label"><span>{m.startsAt}</span><input type="datetime-local" value={startsAt} onChange={(e) => setStartsAt(e.target.value)} /></label><label className="field-label"><span>{m.endsAt}</span><input type="datetime-local" value={endsAt} onChange={(e) => setEndsAt(e.target.value)} /></label></div>
      {translationFields("en", en, setEn)}<Toggle label={m.addFrenchTranslation} checked={includeFr} set={setIncludeFr} />{includeFr && translationFields("fr", fr, setFr)}
      <FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} />
      {id && <button className="text-button" type="button" disabled={busy} onClick={() => void remove()}>{m.deleteBanner}</button>}
    </form>
  </section>;
}
