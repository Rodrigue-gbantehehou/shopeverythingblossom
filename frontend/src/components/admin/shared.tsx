"use client";

import Link from "next/link";
import Image from "next/image";
import { usePathname, useRouter } from "next/navigation";
import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { resolveProductImage } from "@/lib/catalog";
import { ApiRequestError, useSession } from "@/lib/session";
import type { AdminDetailSection } from "@/lib/admin-sections";


export type Translation = { name: string; description: string | null; seoTitle: string | null; seoDescription: string | null };

export type Product = { id: string; slug: string; brand: string | null; barcode: string | null; packageQuantity: string | null; priceMinor: number | null; promotionPriceMinor: number | null; stockQuantity: number; active: boolean; featured: boolean; coverImagePath?: string | null; managedImagePath?: string | null; translations: Record<string, Translation>; categories: { id: string; slug: string }[] };

export type Category = { id: string; slug: string; icon: string | null; active: boolean; parentId: string | null; translations: Record<string, Translation> };

export type Permission = { id: string; module: string; action: string; code: string; label: string; active: boolean };

export type Role = { id: string; code: string; name: string; active: boolean; permissions: Permission[] };

export type TeamMember = { id: string; email: string; active: boolean; roles: { id: string; code: string; name: string; active: boolean }[] };

export type CmsPage = { id: string; key: string; published: boolean; translations: Record<string, { title: string; slug: string | null; body: string; seoTitle: string | null; seoDescription: string | null }> };

export type FaqItem = { id: string; position: number; published: boolean; translations: Record<string, { question: string; answer: string }> };

export type Customer = { id: string; email: string; active: boolean; emailVerified: boolean; createdAt: string };

export type OrderItem = { productId: string | null; productName: string; unitPriceMinor: number; quantity: number; lineTotalMinor: number; currency: string };

export type Order = { customerName?: string | null; email?: string; shippingAddress?: { recipientName: string; phone: string; countryCode: string; city: string; region: string | null; addressLine1: string; addressLine2: string | null; postalCode: string | null } | null; id: string; orderNumber: string; customerId: string | null; status: string; currency: string; subtotalMinor: number; discountMinor: number; shippingMinor: number; totalMinor: number; createdAt: string; items?: OrderItem[]; statusHistory?: { status: string; note: string | null; createdAt: string }[]; payments?: OrderPayment[] };

export type OrderPayment = { id: string; provider: string; channel: string | null; channelName: Record<Locale, string> | null; reference: string | null; status: string; failureCode?: string | null; amountMinor: number; currency: string; chargedMinor: number; ngnPerThousandXof: string | null; rateDate: string | null; createdAt: string };

export type Media = { path: string; size: number };

export type ProductImageRecord = { id: string; productId: string; path: string; position: number; cover: boolean; sourceAttribution: string | null; sourceUrl: string | null; license: string | null; licenseUrl: string | null; translations: Record<string, { altText: string }> };

export type Banner = { id: string; kind: "product" | "message"; imagePath: string | null; mobileImagePath: string | null; position: number; active: boolean; startsAt: string | null; endsAt: string | null; translations: Record<string, { heading: string; body: string | null; callToActionLabel: string | null; callToActionReference: string | null }> };

export type Coupon = { id: string; code: string; discountType: "percent" | "fixed"; discountValue: number; currency: string | null; startsAt: string | null; endsAt: string | null; usageLimit: number | null; usageCount: number; active: boolean; translations: Record<string, { label: string; description: string | null }> };

export type DashboardData = { ordersByStatus: { status: string; count: number }[]; salesByCurrency: { currency: string; totalMinor: number; orderCount: number }[]; customerCount: number; activeProductCount: number; bestSellers: { productId: string | null; productName: string; quantitySold: number; imagePath?: string | null }[] ; dailySales?: { date: string; totalMinor: number; orderCount: number }[]; salesByPeriod?: Record<"today" | "week" | "month", { totalMinor: number; orderCount: number }>; recentOrders?: { id: string; orderNumber: string; customerName?: string | null; status: string; totalMinor: number; currency: string; createdAt: string }[]; lowStock?: { id: string; slug: string; names: Record<string, string>; stockQuantity: number }[]; lowStockThreshold?: number; pending?: { contacts: number; reviews: number }; refusedNetworks?: { en: string; fr: string }[] };

export type NewsletterRecord = { id: string; email: string; locale: string; consentAt: string; confirmedAt: string | null; unsubscribedAt: string | null };

export type NewsletterCampaign = { id: string; name: string; status: "draft"; sendEnabled: false; translations: Record<string, { subject: string; body: string }>; createdAt: string; updatedAt: string };

export type NewsletterAudiencePreview = { campaign: NewsletterCampaign; sendEnabled: false; eligibleRecipients: number; eligibleByLocale: Record<"en" | "fr", number> };

export type ContactRecord = { id: string; name: string; email: string; subject: string; message: string; locale: string; status: string; createdAt: string };

export type ReviewRecord = { id: string; productId: string; productNames?: Record<string, string>; authorId: string | null; rating: number; locale: string; title: string | null; content: string; status: string; createdAt: string };

export type Shipment = { id: string; orderId: string; orderNumber: string; methodCode: string; carrier: string | null; trackingNumber: string | null; status: "pending" | "shipped" | "delivered"; cost: { amountMinor: number; currency: string }; shippedAt: string | null; deliveredAt: string | null };

export type Tab = "dashboard" | "stock" | "products" | "categories" | "roles" | "permissions" | "users" | "commerce" | "pages" | "faqs" | "customers" | "orders" | "media" | "banners" | "coupons" | "newsletter" | "contacts" | "reviews";

export type ListResource = "products" | "categories" | "roles" | "permissions" | "team" | "customers" | "orders" | "newsletter" | "contacts" | "reviews" | "pages";

export type Copy = ReturnType<typeof getMessages>;

export const formResourceByTab: Partial<Record<Tab, string>> = { products: "products", categories: "categories", roles: "roles", permissions: "permissions", users: "users", pages: "pages", faqs: "faqs", media: "media", banners: "banners", coupons: "coupons", newsletter: "newsletter" };

export const tabByFormResource = { ...Object.fromEntries(Object.entries(formResourceByTab).map(([tab, resource]) => [resource, tab])), roles: "users", permissions: "users" } as Record<string, Tab>;

export function adminRootPath(pathname: string): string {
  const match = pathname.match(/^\/(en|fr)\/admin/);
  return match ? match[0] : "/en/admin";
}

/** Read-only page of a record, e.g. /fr/admin/orders/{id}. */
export function adminDetailPath(pathname: string, resource: AdminDetailSection, record: string): string {
  return `${adminRootPath(pathname)}/${resource}/${encodeURIComponent(record)}`;
}

export function adminFormPath(pathname: string, tab: Tab, record: string): string | null {
  const resource = formResourceByTab[tab];
  return resource ? `${adminRootPath(pathname)}/forms/${resource}/${record}` : null;
}

export function adminResourceFormPath(pathname: string, resource: string, record: string): string {
  return `${adminRootPath(pathname)}/forms/${resource}/${record}`;
}

/** "users" is the single Settings entry: team, roles and order alerts are its tabs.
 * Commerce settings are not listed on purpose: authorised accounts open them at /admin?section=commerce. */
export const adminNavGroups: { label: keyof Copy; items: Tab[] }[] = [
  { label: "adminGroupOverview", items: ["dashboard", "orders"] },
  { label: "adminGroupCatalog", items: ["products", "stock", "categories"] },
  { label: "adminGroupCustomers", items: ["customers", "contacts", "reviews"] },
  { label: "adminGroupMarketing", items: ["coupons", "newsletter", "pages", "faqs", "banners", "media"] },
  { label: "adminGroupSettings", items: ["users"] },
];

export const tabPermissionCodes: Record<Tab, string[]> = {
  dashboard: ["dashboard.read"],
  stock: ["catalog.manage"],
  products: ["catalog.read", "catalog.manage"], categories: ["catalog.read", "catalog.manage"],
  roles: ["roles.read", "roles.manage"], permissions: ["permissions.read", "permissions.manage"], users: ["users.assign_roles", "roles.read", "roles.manage", "permissions.read", "permissions.manage"],
  pages: ["content.read", "content.manage"], faqs: ["content.read", "content.manage"], banners: ["content.read", "content.manage"],
  customers: ["customers.read", "customers.manage"], orders: ["orders.read", "orders.manage"], media: ["media.read", "media.manage"], coupons: ["coupons.read", "coupons.manage"],
  newsletter: ["newsletter.read", "newsletter.manage"], contacts: ["contact.read", "contact.manage"], reviews: ["reviews.read", "reviews.manage"],
  commerce: ["commerce_settings.read"],
};

export function canAccessAdminTab(tab: Tab, permissions: string[]): boolean {
  if (tab === "users") return ["roles.read", "permissions.read", "commerce_settings.read"].some((permission) => permissions.includes(permission));
  return tabPermissionCodes[tab].some((permission) => permissions.includes(permission));
}

export const emptyTranslation: Translation = { name: "", description: "", seoTitle: "", seoDescription: "" };

export function recordList<T>(value: T[] | { items?: T[] } | null): T[] {
  if (Array.isArray(value)) return value;
  return value?.items ?? [];
}

export function ReadOnlyRecords({ title, note, headers, empty, rows, loadMoreProps, resource, action }: { title: string; note: string; headers: string[]; empty: string; rows: { id: string; label: string; cells: React.ReactNode[]; viewHref?: string }[]; loadMoreProps: Pick<ManagerProps, "hasMore" | "loadingMore" | "loadMore" | "m">; resource: ListResource; action?: React.ReactNode }) {
  return <section className="admin-section"><header className="admin-section-heading"><div><h2>{title}</h2><p>{note}</p></div>{action}</header><AdminTable headers={headers} emptyLabel={empty} rows={rows} /><LoadMoreButton resource={resource} props={loadMoreProps} /></section>;
}

export type ManagerProps = { locale: Locale; busy: boolean; m: Copy; submit: (path: string, method: "POST" | "PUT", payload: unknown, success: string, after?: () => void) => Promise<void>; hasMore: Record<ListResource, boolean>; loadingMore: ListResource | null; loadMore: (resource: ListResource) => Promise<void> };

export function LoadMoreButton({ resource, props }: { resource: ListResource; props: Pick<ManagerProps, "hasMore" | "loadingMore" | "loadMore" | "m"> }) {
  if (!props.hasMore[resource]) return null;
  return <button className="text-button load-more" type="button" disabled={props.loadingMore !== null} onClick={() => void props.loadMore(resource)}>{props.loadingMore === resource ? props.m.loading : props.m.loadMore}</button>;
}

export type AdminTableRow = { id: string; label: string; visualLabel?: ReactNode; cells: ReactNode[]; selected?: boolean; onSelect?: () => void; /** Read-only page of the record: shows a "View" link instead of the "Edit" button. */ viewHref?: string };

export function revealAdminForm() {
  requestAnimationFrame(() => {
    const form = document.querySelector<HTMLElement>(".admin-section > .admin-form");
    if (!form) return;
    form.scrollIntoView({ behavior: "smooth", block: "start" });
    form.querySelector<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>("input:not([type=hidden]):not(:disabled), select:not(:disabled), textarea:not(:disabled)")?.focus({ preventScroll: true });
  });
}

export function AdminTable({ headers, rows, emptyLabel, formResource }: { headers: string[]; rows: AdminTableRow[]; emptyLabel: string; formResource?: string }) {
  const pathname = usePathname();
  const router = useRouter();
  const locale = pathname.split("/")[1] === "fr" ? "fr" : "en";
  const m = getMessages(locale);
  const [search, setSearch] = useState("");
  const actionColumn = headers.at(-1) === m.edit;
  const filteredRows = rows.filter((row) => `${row.label} ${row.cells.filter((cell) => typeof cell === "string" || typeof cell === "number").join(" ")}`.toLocaleLowerCase(locale).includes(search.trim().toLocaleLowerCase(locale)));
  const columns = actionColumn ? headers : rows.some((row) => row.viewHref) ? [...headers, m.adminView] : rows.some((row) => row.onSelect) ? [...headers, m.edit] : headers;
  return <div className="admin-table-card"><div className="admin-table-toolbar"><form className="admin-table-search-form" role="search" onSubmit={(event) => event.preventDefault()}><label className="admin-table-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.5"/><path d="m16 16 5 5"/></svg><input aria-label={m.adminSearch} type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder={m.adminSearch} /></label>{search && <button type="button" className="admin-search-clear" onClick={() => setSearch("")}>{m.cancel}</button>}</form><span className="admin-table-count">{filteredRows.length} {m.adminRecordsCount}</span></div><div className="admin-table-scroll"><table className="admin-table"><caption className="visually-hidden">{headers.join(" · ")}</caption><thead><tr>{columns.map((header) => <th scope="col" key={header}>{header}</th>)}</tr></thead><tbody>{filteredRows.length ? filteredRows.map((row) => <tr key={row.id} data-admin-record-id={row.id} aria-selected={row.selected || undefined}><th scope="row">{row.visualLabel ? <span className="admin-table-visual-label">{row.visualLabel}<span>{row.label}</span></span> : row.label}</th>{row.cells.slice(0, actionColumn && row.onSelect ? -1 : row.cells.length).map((cell, index) => <td key={`${row.id}-${index}`}>{cell}</td>)}{(actionColumn || columns.length > headers.length) && <td className="admin-table-action-cell">{row.viewHref ? <Link className="admin-table-action" href={row.viewHref} aria-label={`${m.adminView} ${row.label}`}>{m.adminView}</Link> : row.onSelect && <button type="button" className="admin-table-action" onClick={(event) => { row.onSelect?.(); const workspace = event.currentTarget.closest<HTMLElement>(".admin-workspace"); const target = formResource ? adminResourceFormPath(pathname, formResource, row.id) : actionColumn && workspace?.dataset.adminTab ? adminFormPath(pathname, workspace.dataset.adminTab as Tab, row.id) : null; if (target) router.push(target); else revealAdminForm(); }}>{m.edit}</button>}</td>}</tr>) : <tr><td className="admin-table-empty" colSpan={columns.length}>{emptyLabel}</td></tr>}</tbody></table></div></div>;
}

export function AdminCreateAction({ m, label = m.create, formResource }: { m: Copy; label?: string; formResource?: string }) {
  const pathname = usePathname();
  const router = useRouter();
  return <button type="button" className="admin-section-create" onClick={() => {
    document.querySelector<HTMLButtonElement>(".admin-section > .admin-form .admin-form-actions .text-button, .admin-section > .admin-form .inline-actions .text-button")?.click();
    const section = document.activeElement?.closest?.(".admin-section") as HTMLElement | null;
    const tab = document.querySelector<HTMLElement>(".admin-workspace")?.dataset.adminTab as Tab | undefined;
    const resource = section?.dataset.adminFormResource;
    const target = formResource ? adminResourceFormPath(pathname, formResource, "new") : resource ? adminResourceFormPath(pathname, resource, "new") : tab ? adminFormPath(pathname, tab, "new") : null;
    if (target) router.push(target);
  }}>{label}</button>;
}

export function AdminSectionHeader({ title, note, m, canCreate = true, createLabel, formResource }: { title: string; note: string; m: Copy; canCreate?: boolean; createLabel?: string; formResource?: string }) {
  return <header className="admin-section-heading"><div><h2>{title}</h2><p>{note}</p></div>{canCreate && <AdminCreateAction m={m} label={createLabel} formResource={formResource} />}</header>;
}

export type ContentManagerProps = Pick<ManagerProps, "locale" | "busy" | "m" | "submit">;

export function TranslationFields({ locale, value, set, m, required = false, includeSeo = true, includeSeoOnly = false }: { locale: "en" | "fr"; value: Translation; set: (value: Translation) => void; m: Copy; required?: boolean; includeSeo?: boolean; includeSeoOnly?: boolean }) {
  const field = (key: keyof Translation, label: string, max?: number) => <label className="field-label" key={key}><span>{label}</span>{key === "description" || key === "seoDescription" ? <textarea rows={key === "description" ? 4 : 3} maxLength={max} value={value[key] ?? ""} onChange={(e) => set({ ...value, [key]: e.target.value })} /> : <input required={required && key === "name"} maxLength={max} value={value[key] ?? ""} onChange={(e) => set({ ...value, [key]: e.target.value })} />}</label>;
  return <fieldset className="translation-fields"><legend>{locale === "en" ? m.languageEnglish : m.languageFrench}</legend>{!includeSeoOnly && <>{field("name", locale === "en" ? m.nameEnglish : m.nameFrench, 180)}{field("description", locale === "en" ? m.descriptionEnglish : m.descriptionFrench)}</>}{(includeSeo || includeSeoOnly) && <>{field("seoTitle", m.seoTitle, 180)}{field("seoDescription", m.seoDescription, 320)}</>}</fieldset>;
}

export function Toggle({ label, checked, set }: { label: string; checked: boolean; set: (value: boolean) => void }) {
  return <label className="checkbox-field"><input type="checkbox" checked={checked} onChange={(event) => set(event.target.checked)} /><span>{label}</span></label>;
}

export function AdminFormTitle({ title, m }: { title: string; m: Copy }) {
  return <div className="admin-form-page-title"><h3>{title}</h3></div>;
}

export function FormActions({ busy, m, reset, editing }: { busy: boolean; m: Copy; reset: () => void; editing: boolean }) {
  const pathname = usePathname();
  const router = useRouter();
  const cancel = () => /\/admin\/forms\//.test(pathname) ? router.push(adminRootPath(pathname)) : reset();
  return <div className="inline-actions admin-form-actions"><button className="button button-primary" disabled={busy}>{busy ? m.loading : editing ? m.saveChanges : m.create}</button><button className="text-button" type="button" disabled={busy} onClick={cancel}>{m.cancel}</button></div>;
}
