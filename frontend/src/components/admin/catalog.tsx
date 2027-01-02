"use client";

import Link from "next/link";
import Image from "next/image";
import { usePathname, useRouter } from "next/navigation";
import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { resolveProductImage } from "@/lib/catalog";
import { ApiRequestError, useSession } from "@/lib/session";
import { AdminMediaPicker } from "./media";
import { CategoryIcon, categoryIcons } from "@/components/category-icon";
import { Translation, Product, Category, Media, ProductImageRecord, Copy, emptyTranslation, recordList, ManagerProps, LoadMoreButton, AdminTable, AdminSectionHeader, TranslationFields, Toggle, AdminFormTitle, FormActions, AdminListAndForm, useFormRecord } from "./shared";

export function ProductManager({ locale, products, categories, canManageImages, canUploadMedia, formRecord, busy, m, submit, ...listProps }: Omit<ManagerProps, "locale"> & { locale: Locale; products: Product[]; categories: Category[]; canManageImages: boolean; canUploadMedia: boolean }) {
  const { request } = useSession();
  const [id, setId] = useState("");
  const [loadedProduct, setLoadedProduct] = useState<Product | null>(null);
  const [productFilter, setProductFilter] = useState<"all" | "online" | "hidden">("all");
  const [recordLoading, setRecordLoading] = useState(false);
  const [recordError, setRecordError] = useState("");
  const [galleryOpen, setGalleryOpen] = useState(false);
  const [slug, setSlug] = useState(""); const [active, setActive] = useState(true); const [featured, setFeatured] = useState(false); const [categoryIds, setCategoryIds] = useState<string[]>([]);
  const [brand, setBrand] = useState(""); const [barcode, setBarcode] = useState(""); const [packageQuantity, setPackageQuantity] = useState(""); const [priceMinor, setPriceMinor] = useState(""); const [promotionPriceMinor, setPromotionPriceMinor] = useState(""); const [priceNgn, setPriceNgn] = useState(""); const [priceGhs, setPriceGhs] = useState(""); const [stockQuantity, setStockQuantity] = useState("0");
  const [media, setMedia] = useState<Media[]>([]); const [imagePath, setImagePath] = useState(""); const [initialImagePath, setInitialImagePath] = useState("");
  const [en, setEn] = useState<Translation>(emptyTranslation); const [fr, setFr] = useState<Translation>(emptyTranslation); const [includeFr, setIncludeFr] = useState(false);
  const managedProducts = loadedProduct && !products.some((product) => product.id === loadedProduct.id) ? [...products, loadedProduct] : products;
  function formatPrice(amountMinor: number, currency: string) { const formatter = new Intl.NumberFormat(locale, { style: "currency", currency }); const digits = formatter.resolvedOptions().maximumFractionDigits ?? 2; return formatter.format(amountMinor / (10 ** digits)); }
  useEffect(() => { if (!canManageImages) return; let current = true; void request<Media[] | { items: Media[] }>("/api/v1/admin/media", {}, { requiresAuth: true }).then((result) => { if (current) setMedia(recordList(result)); }).catch(() => { if (current) setMedia([]); }); return () => { current = false; }; }, [canManageImages, request]);
  function choose(value: string) { setId(value); const item = managedProducts.find((product) => product.id === value); setSlug(item?.slug ?? ""); setBrand(item?.brand ?? ""); setBarcode(item?.barcode ?? ""); setPackageQuantity(item?.packageQuantity ?? ""); setPriceMinor(typeof item?.priceMinor === "number" ? String(item.priceMinor) : ""); setPromotionPriceMinor(typeof item?.promotionPriceMinor === "number" ? String(item.promotionPriceMinor) : ""); setPriceNgn(typeof item?.priceNgnMinor === "number" ? String(item.priceNgnMinor / 100) : ""); setPriceGhs(typeof item?.priceGhsMinor === "number" ? String(item.priceGhsMinor / 100) : ""); setStockQuantity(String(item?.stockQuantity ?? 0)); setActive(item?.active ?? true); setFeatured(item?.featured ?? false); setCategoryIds(item?.categories.map((c) => c.id) ?? []); setImagePath(item?.managedImagePath ?? ""); setInitialImagePath(item?.managedImagePath ?? ""); setEn(item?.translations.en ?? emptyTranslation); setFr(item?.translations.fr ?? emptyTranslation); setIncludeFr(Boolean(item?.translations.fr)); }
  useEffect(() => {
    if (!formRecord) return;
    if (formRecord === "new") { choose(""); setRecordError(""); setRecordLoading(false); return; }
    const listedProduct = products.find((product) => product.id === formRecord) ?? (loadedProduct?.id === formRecord ? loadedProduct : undefined);
    if (listedProduct) {
      choose(formRecord);
      setRecordError("");
      return;
    }

    let current = true;
    setRecordLoading(true);
    setRecordError("");
    void request<Product>(`/api/v1/admin/products/${encodeURIComponent(formRecord)}`, {}, { requiresAuth: true })
      .then((product) => {
        if (!current) return;
      setLoadedProduct(product);
      })
      .catch((reason) => {
        if (current) setRecordError(reason instanceof Error ? reason.message : m.requestFailed);
      })
      .finally(() => { if (current) setRecordLoading(false); });
    return () => { current = false; };
  }, [formRecord, products, loadedProduct, request, m.requestFailed]);
  function save(event: FormEvent) { event.preventDefault(); const auto = (value: Translation): Translation => ({ ...value, name: value.name.trim(), description: value.description?.trim() || null, seoTitle: null, seoDescription: null }); const translations: Record<string, Translation> = { en: auto(en) }; if (includeFr && fr.name.trim()) translations.fr = auto(fr); const generatedSlug = slug || `${(en.name || fr.name || "product").normalize("NFKD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "")}-${crypto.randomUUID().slice(0, 8)}`; const data = { slug: generatedSlug, brand: brand.trim() || null, barcode: barcode.trim() || null, packageQuantity: packageQuantity.trim() || null, priceMinor: priceMinor === "" ? null : Number(priceMinor), promotionPriceMinor: promotionPriceMinor === "" ? null : Number(promotionPriceMinor), priceNgnMinor: priceNgn === "" ? null : Math.round(Number(priceNgn) * 100), priceGhsMinor: priceGhs === "" ? null : Math.round(Number(priceGhs) * 100), stockQuantity: Number(stockQuantity), active, featured, categoryIds, translations, imagePath: imagePath || null, removeImage: Boolean(id && initialImagePath && !imagePath) }; void submit(id ? `/api/v1/admin/products/${encodeURIComponent(id)}` : "/api/v1/admin/products", id ? "PUT" : "POST", data, m.adminSaved); }
  return <><AdminListAndForm formRecord={formRecord} openId={id} known={formRecord === "new" || id === formRecord || recordLoading || Boolean(recordError)} m={m} list={<section className="admin-section"><AdminSectionHeader title={m.adminProducts} note={m.productsOnlineCount.replace("{count}", String(products.filter((item) => item.active).length))} m={m} createLabel={`+ ${m.quickAddProduct}`} formResource="products" />
    <div className="adm-tabs adm-tabs-standalone" role="tablist">{([["all", m.productsAllTab], ["online", m.productsOnline], ["hidden", m.productsHidden]] as const).map(([key, label]) => <button key={key} type="button" role="tab" aria-selected={productFilter === key} className={productFilter === key ? "on" : ""} onClick={() => setProductFilter(key)}>{label}</button>)}</div><AdminTable formResource="products" headers={[m.product, m.adminCategories, m.adminInventory, m.adminPrice, m.adminStatus]} emptyLabel={m.noAdminRecords} rows={products.filter((item) => productFilter === "all" || (productFilter === "online" ? item.active : !item.active)).map((item) => { const names = item.translations[locale]?.name ?? item.translations.en?.name ?? item.slug; const stock = item.stockQuantity ?? 0; const cover = item.coverImagePath ? resolveProductImage(item.coverImagePath) : null; return { id: item.id, label: item.packageQuantity ? `${names} · ${item.packageQuantity}` : names, visualLabel: <span className="admin-product-thumb">{cover ? <img src={cover} alt="" loading="lazy" /> : <span aria-hidden="true">—</span>}</span>, cells: [item.categories.map((category) => { const record = categories.find((candidate) => candidate.id === category.id); return record?.translations[locale]?.name ?? record?.translations.en?.name ?? category.slug; }).join(", ") || "—", <span key="q" className={stock === 0 ? "adm-stock-bad" : stock <= 5 ? "adm-stock-warn" : ""}>{stock}</span>, typeof item.priceMinor === "number" ? formatPrice(item.promotionPriceMinor ?? item.priceMinor, "XOF") : "—", !item.active ? <span key="s" className="dash-badge">{m.productsHidden}</span> : stock === 0 ? <span key="s" className="dash-badge dash-badge-bad">{m.outOfStock}</span> : <span key="s" className="dash-badge dash-status-delivered">{m.productsOnline}</span>] }; })} /><LoadMoreButton resource="products" props={{ ...listProps, m }} />
    </section>} form={<form className="admin-form admin-form-complex product-form-simple" onSubmit={save}><AdminFormTitle title={id ? m.editProduct : m.createProduct} m={m} />
      <div className="pf-layout">
      <div className="pf-main">
      <fieldset className="admin-form-group product-form-section"><legend>{m.productDetailsSection}</legend>
        <label className="field-label"><span>{m.pfName} *</span><input required maxLength={180} value={en.name} onChange={(event) => setEn({ ...en, name: event.target.value })} /></label>
        <label className="field-label"><span>{m.pfDescription}</span><textarea rows={3} value={en.description ?? ""} onChange={(event) => setEn({ ...en, description: event.target.value })} /></label>
      </fieldset>
      {canManageImages && <fieldset className="admin-form-group product-form-section"><legend>{m.pfPhoto}</legend><AdminMediaPicker label={m.pfPhoto} media={media} value={imagePath} onChange={setImagePath} onUploaded={(uploaded) => setMedia((items) => [uploaded, ...items.filter((item) => item.path !== uploaded.path)])} canUpload={canUploadMedia} m={m} allowNone />{id && <button className="text-button admin-gallery-open" type="button" onClick={() => setGalleryOpen(true)}>{m.productImages}</button>}</fieldset>}
      <fieldset className="admin-form-group product-form-section"><legend>{m.productPriceStockSection}</legend>
        <div className="form-grid"><label className="field-label"><span>{m.pfPrice} *</span><input required type="number" inputMode="numeric" min="0" step="1" value={priceMinor} onChange={(event) => setPriceMinor(event.target.value)} /></label><label className="field-label"><span>{m.pfStock} *</span><input required type="number" inputMode="numeric" min="0" step="1" value={stockQuantity} onChange={(event) => setStockQuantity(event.target.value)} /></label><label className="field-label"><span>{m.pfPromo}</span><input type="number" inputMode="numeric" min="0" step="1" value={promotionPriceMinor} onChange={(event) => setPromotionPriceMinor(event.target.value)} /></label><label className="field-label"><span>{m.pfPriceNgn}</span><input type="number" inputMode="numeric" min="1" step="1" value={priceNgn} onChange={(event) => setPriceNgn(event.target.value)} /></label><label className="field-label"><span>{m.pfPriceGhs}</span><input type="number" inputMode="decimal" min="0.01" step="0.01" value={priceGhs} onChange={(event) => setPriceGhs(event.target.value)} /></label></div>
        <p>{m.pfCountryPricesHint}</p>
      </fieldset>
      <details className="admin-form-group product-form-section"><summary>{m.pfOptional}</summary><div className="product-secondary-fields">
        <label className="checkbox-field"><input type="checkbox" checked={includeFr} onChange={(event) => setIncludeFr(event.target.checked)} /><span>{m.pfFrenchVersion}</span></label>
        {includeFr && <div className="form-grid"><label className="field-label"><span>{m.nameFrench}</span><input required maxLength={180} value={fr.name} onChange={(event) => setFr({ ...fr, name: event.target.value })} /></label><label className="field-label"><span>{m.descriptionFrench}</span><textarea rows={3} value={fr.description ?? ""} onChange={(event) => setFr({ ...fr, description: event.target.value })} /></label></div>}
        <div className="form-grid"><label className="field-label"><span>{m.productBrand}</span><input maxLength={180} value={brand} onChange={(event) => setBrand(event.target.value)} /></label><label className="field-label"><span>{m.productPackageQuantity}</span><input maxLength={80} value={packageQuantity} onChange={(event) => setPackageQuantity(event.target.value)} /></label><label className="field-label"><span>{m.productBarcode}</span><input maxLength={120} value={barcode} onChange={(event) => setBarcode(event.target.value)} /></label></div>
      </div></details>
      </div>
      <div className="pf-side">
      <fieldset className="admin-form-group product-form-section product-form-switches"><legend>{m.adminStatus}</legend>
        <Toggle label={m.pfVisible} checked={active} set={setActive} />
        <Toggle label={m.pfFeatured} checked={featured} set={setFeatured} />
      </fieldset>
      <fieldset className="admin-form-group product-form-section"><legend>{m.pfCategory}</legend>
        <label className="field-label"><span className="visually-hidden">{m.pfCategory}</span><select value={categoryIds[0] ?? ""} onChange={(event) => setCategoryIds(event.target.value ? [event.target.value] : [])}><option value="">{m.pfChooseCategory}</option>{categories.filter((category) => category.active && category.parentId === null).map((category) => <option key={category.id} value={category.id}>{category.translations[locale]?.name ?? category.translations.en?.name ?? category.slug}</option>)}</select></label>
      </fieldset>
      </div>
      </div>
      <FormActions busy={busy} m={m} editing={Boolean(id)} />
    </form>} />
    {formRecord !== null && recordLoading && <p className="admin-loading-inline" role="status">{m.loading}</p>}
    {formRecord !== null && recordError && <p className="form-status" role="alert">{recordError}</p>}
    {galleryOpen && formRecord !== null && id && canManageImages && <div className="admin-product-gallery-backdrop" onMouseDown={(event) => { if (event.target === event.currentTarget) setGalleryOpen(false); }}><section className="admin-product-gallery-dialog" role="dialog" aria-modal="true" aria-labelledby="admin-product-gallery-title"><header><h3 id="admin-product-gallery-title">{m.productImages}</h3><button className="text-button" type="button" onClick={() => setGalleryOpen(false)}>{m.cancel}</button></header><ProductImageManager key={id} productId={id} locale={locale} canUploadMedia={canUploadMedia} m={m} /></section></div>}
  </>;
}

export function ProductImageManager({ productId, locale, canUploadMedia, m }: { productId: string; locale: Locale; canUploadMedia: boolean; m: Copy }) {
  const { request } = useSession();
  const [images, setImages] = useState<ProductImageRecord[]>([]);
  const [media, setMedia] = useState<Media[]>([]);
  const [selectedId, setSelectedId] = useState("");
  const [path, setPath] = useState("");
  const [position, setPosition] = useState("0");
  const [cover, setCover] = useState(false);
  const [altEn, setAltEn] = useState("");
  const [altFr, setAltFr] = useState("");
  const [includeFr, setIncludeFr] = useState(false);
  const [attribution, setAttribution] = useState("");
  const [sourceUrl, setSourceUrl] = useState("");
  const [license, setLicense] = useState("");
  const [licenseUrl, setLicenseUrl] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const apiBase = process.env.NEXT_PUBLIC_API_BASE_URL ?? "";

  const refresh = useCallback(async () => {
    const [imageResult, mediaResult] = await Promise.all([
      request<ProductImageRecord[] | { items: ProductImageRecord[] }>(`/api/v1/admin/products/${encodeURIComponent(productId)}/images`, {}, { requiresAuth: true }),
      request<Media[] | { items: Media[] }>("/api/v1/admin/media", {}, { requiresAuth: true }),
    ]);
    const nextImages = recordList(imageResult);
    setImages(nextImages);
    setMedia(recordList(mediaResult));
    return nextImages;
  }, [productId, request]);

  useEffect(() => { void refresh().then((records) => setPosition(String(records.length))).catch((reason) => setError(reason instanceof Error ? reason.message : m.requestFailed)); }, [m.requestFailed, refresh]);

  function choose(imageId: string) {
    setSelectedId(imageId);
    const image = images.find((item) => item.id === imageId);
    setPath(image?.path ?? "");
    setPosition(String(image?.position ?? images.length));
    setCover(image?.cover ?? images.length === 0);
    setAltEn(image?.translations.en?.altText ?? "");
    setAltFr(image?.translations.fr?.altText ?? "");
    setIncludeFr(Boolean(image?.translations.fr));
    setAttribution(image?.sourceAttribution ?? "");
    setSourceUrl(image?.sourceUrl ?? "");
    setLicense(image?.license ?? "");
    setLicenseUrl(image?.licenseUrl ?? "");
    setError("");
    setNotice("");
  }

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const translations: Record<string, { altText: string }> = { en: { altText: altEn } };
    if (includeFr) translations.fr = { altText: altFr };
    const payload = { path, position: Number(position), cover, sourceAttribution: attribution || null, sourceUrl: sourceUrl || null, license: license || null, licenseUrl: licenseUrl || null, translations };
    setBusy(true); setError(""); setNotice("");
    try {
      await request<ProductImageRecord>(selectedId ? `/api/v1/admin/product-images/${encodeURIComponent(selectedId)}` : `/api/v1/admin/products/${encodeURIComponent(productId)}/images`, { method: selectedId ? "PUT" : "POST", body: JSON.stringify(payload) }, { requiresAuth: true });
      const refreshedImages = await refresh();
      setSelectedId(""); setPath(""); setPosition(String(refreshedImages.length)); setCover(refreshedImages.length === 0); setAltEn(""); setAltFr(""); setIncludeFr(false); setAttribution(""); setSourceUrl(""); setLicense(""); setLicenseUrl(""); setNotice(m.adminSaved);
    } catch (reason) { setError(reason instanceof Error ? reason.message : m.requestFailed); }
    finally { setBusy(false); }
  }

  async function remove() {
    if (!selectedId) return;
    setBusy(true); setError(""); setNotice("");
    try { await request<void>(`/api/v1/admin/product-images/${encodeURIComponent(selectedId)}`, { method: "DELETE" }, { requiresAuth: true }); await refresh(); choose(""); setNotice(m.adminSaved); }
    catch (reason) { setError(reason instanceof Error ? reason.message : m.requestFailed); }
    finally { setBusy(false); }
  }

  return <section className="admin-product-images">
    {error && <p role="alert" className="form-status">{error}</p>}{notice && <p role="status" className="form-success">{notice}</p>}
    <div className="admin-record-list">{images.map((image) => <article className="admin-record" key={image.id}><img src={`${apiBase}${image.path}`} alt={image.translations[locale]?.altText ?? image.translations.en?.altText ?? ""} width="76" height="76" loading="lazy" /><strong>{image.translations[locale]?.altText ?? image.translations.en?.altText}</strong><span>{image.cover ? m.coverImage : `${m.position}: ${image.position}`}</span><button type="button" className="admin-table-action" aria-pressed={selectedId === image.id} onClick={() => choose(image.id)}>{m.edit}</button></article>)}</div>
    <form className="admin-form" onSubmit={(event) => void save(event)}><h4>{selectedId ? m.editProductImage : m.addProductImage}</h4>
      <AdminMediaPicker label={m.productImageFile} media={media} value={path} onChange={setPath} onUploaded={(item) => setMedia((items) => [item, ...items.filter((row) => row.path !== item.path)])} canUpload={canUploadMedia} m={m} />
      <Toggle label={m.coverImage} checked={cover} set={setCover} />
      <label className="field-label"><span>{m.altTextEnglish}</span><input required maxLength={250} value={altEn} onChange={(event) => setAltEn(event.target.value)} /></label>
      <Toggle label={m.addFrenchTranslation} checked={includeFr} set={setIncludeFr} />{includeFr && <label className="field-label"><span>{m.altTextFrench}</span><input required maxLength={250} value={altFr} onChange={(event) => setAltFr(event.target.value)} /></label>}
      <details className="admin-form-group product-form-section"><summary>{m.imageAdvancedSettings}</summary><div className="product-secondary-fields"><label className="field-label"><span>{m.position}</span><input required type="number" min="0" step="1" value={position} onChange={(event) => setPosition(event.target.value)} /></label><label className="field-label"><span>{m.imageAttribution}</span><input maxLength={255} value={attribution} onChange={(event) => setAttribution(event.target.value)} /></label><label className="field-label"><span>{m.imageSourceUrl}</span><input type="url" maxLength={500} value={sourceUrl} onChange={(event) => setSourceUrl(event.target.value)} /></label><label className="field-label"><span>{m.imageLicense}</span><input maxLength={80} value={license} onChange={(event) => setLicense(event.target.value)} /></label><label className="field-label"><span>{m.imageLicenseUrl}</span><input type="url" maxLength={500} value={licenseUrl} onChange={(event) => setLicenseUrl(event.target.value)} /></label></div></details>
      <div className="inline-actions admin-form-actions"><button className="button button-primary" disabled={busy}>{busy ? m.loading : selectedId ? m.saveChanges : m.create}</button><button className="text-button" type="button" disabled={busy} onClick={() => choose("")}>{m.cancel}</button>{selectedId && <button type="button" className="text-button" disabled={busy} onClick={() => void remove()}>{m.delete}</button>}</div>
    </form>
  </section>;
}

export function CategoryManager({ locale, categories, formRecord, busy, m, submit, ...listProps }: ManagerProps & { categories: Category[] }) {
  const [id, setId] = useState("");
  const [slug, setSlug] = useState(""); const [icon, setIcon] = useState(""); const [active, setActive] = useState(true); const [en, setEn] = useState<Translation>(emptyTranslation); const [fr, setFr] = useState<Translation>(emptyTranslation); const [includeFr, setIncludeFr] = useState(false);
  function choose(value: string) { setId(value); const row = categories.find((category) => category.id === value); setSlug(row?.slug ?? ""); setIcon(row?.icon ?? ""); setActive(row?.active ?? true); setEn(row?.translations.en ?? emptyTranslation); setFr(row?.translations.fr ?? emptyTranslation); setIncludeFr(Boolean(row?.translations.fr)); }
  function save(event: FormEvent) { event.preventDefault(); if (!icon) return; const translations: Record<string, Translation> = { en }; if (includeFr) translations.fr = fr; const autoSlug = slug || (en.name || "category").normalize("NFKD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, ""); const data = { slug: autoSlug, icon, active, parentId: null, translations }; void submit(id ? `/api/v1/admin/categories/${encodeURIComponent(id)}` : "/api/v1/admin/categories", id ? "PUT" : "POST", data, m.adminSaved); }
  const known = useFormRecord(formRecord, categories, choose);
  return <AdminListAndForm formRecord={formRecord} openId={id} known={known} m={m} list={<section className="admin-section"><AdminSectionHeader title={m.adminCategories} note={m.categoryAdminNote} m={m} formResource="categories" />
    <AdminTable formResource="categories" headers={[m.adminCategories, m.adminStatus]} emptyLabel={m.noAdminRecords} rows={categories.map((row) => ({ id: row.id, label: row.translations[locale]?.name ?? row.translations.en?.name ?? row.slug, visualLabel: <span className="admin-product-thumb adm-cat-thumb"><CategoryIcon icon={row.icon} /></span>, cells: [row.active ? m.active : m.inactive] }))} /><LoadMoreButton resource="categories" props={{ ...listProps, m }} />
    </section>} form={<form className="admin-form" onSubmit={save}><h3>{id ? m.editCategory : m.createCategory}</h3>
      <fieldset className="adm-icon-picker"><legend>{m.categoryIconLabel}</legend>
        <small className="form-hint">{m.categoryIconHint}</small>
        <div className="adm-icon-grid" role="radiogroup" aria-label={m.categoryIconLabel}>
          {Object.entries(categoryIcons).map(([key, entry]) => <label key={key} className={icon === key ? "on" : ""} title={entry[locale]}>
            <input type="radio" name="category-icon" value={key} required checked={icon === key} onChange={() => setIcon(key)} />
            <CategoryIcon icon={key} /><span>{entry[locale]}</span>
          </label>)}
        </div>
      </fieldset>
      <TranslationFields locale="en" value={en} set={setEn} m={m} required includeSeo={false} /><Toggle label={m.pfVisible} checked={active} set={setActive} />
      <label className="checkbox-field"><input type="checkbox" checked={includeFr} onChange={(e) => setIncludeFr(e.target.checked)} /><span>{m.addFrenchTranslation}</span></label>{includeFr && <TranslationFields locale="fr" value={fr} set={setFr} m={m} required includeSeo={false} />}
      <FormActions busy={busy} m={m} editing={Boolean(id)} />
    </form>} />;
}
