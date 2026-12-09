"use client";

import Link from "next/link";
import Image from "next/image";
import { usePathname, useRouter } from "next/navigation";
import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { resolveProductImage } from "@/lib/catalog";
import { ApiRequestError, useSession } from "@/lib/session";

type Translation = { name: string; description: string | null; seoTitle: string | null; seoDescription: string | null };
type Product = { id: string; slug: string; brand: string | null; barcode: string | null; packageQuantity: string | null; active: boolean; featured: boolean; coverImagePath?: string | null; managedImagePath?: string | null; translations: Record<string, Translation>; categories: { id: string; slug: string }[]; variants: Variant[] };
type Category = { id: string; slug: string; imagePath: string | null; active: boolean; parentId: string | null; translations: Record<string, Translation> };
type Variant = { id: string; sku: string; options: Record<string, string | number | boolean | null>; price: { amountMinor: number; currency: string }; active: boolean; allowBackorder: boolean; inventory: { onHand: number; reserved: number; available: number } | null };
type Permission = { id: string; module: string; action: string; code: string; label: string; active: boolean };
type Role = { id: string; code: string; name: string; active: boolean; permissions: Permission[] };
type TeamMember = { id: string; email: string; active: boolean; roles: { id: string; code: string; name: string; active: boolean }[] };
type CmsPage = { id: string; key: string; published: boolean; translations: Record<string, { title: string; slug: string | null; body: string; seoTitle: string | null; seoDescription: string | null }> };
type FaqItem = { id: string; position: number; published: boolean; translations: Record<string, { question: string; answer: string }> };
type Customer = { id: string; email: string; active: boolean; emailVerified: boolean; createdAt: string };
type OrderItem = { productId: string | null; variantId: string | null; productName: string; variantLabel: string | null; sku: string; variantOptions: Record<string, unknown>; unitPriceMinor: number; quantity: number; lineTotalMinor: number; currency: string };
type Order = { id: string; orderNumber: string; customerId: string | null; status: string; currency: string; subtotalMinor: number; discountMinor: number; shippingMinor: number; totalMinor: number; createdAt: string; items?: OrderItem[]; statusHistory?: { status: string; note: string | null; createdAt: string }[] };
type Media = { path: string; size: number };
type ProductImageRecord = { id: string; productId: string; path: string; position: number; cover: boolean; sourceAttribution: string | null; sourceUrl: string | null; license: string | null; licenseUrl: string | null; translations: Record<string, { altText: string }> };
type Banner = { id: string; imagePath: string; mobileImagePath: string | null; position: number; active: boolean; startsAt: string | null; endsAt: string | null; translations: Record<string, { heading: string; body: string | null }> };
type Coupon = { id: string; code: string; discountType: "percent" | "fixed"; discountValue: number; currency: string | null; startsAt: string | null; endsAt: string | null; usageLimit: number | null; usageCount: number; active: boolean; translations: Record<string, { label: string; description: string | null }> };
type Promotion = { id: string; variantId: string; productName: string; sku: string; discountType: "percent" | "fixed"; discountValue: number; currency: string | null; startsAt: string; endsAt: string; active: boolean };
type DashboardData = { ordersByStatus: { status: string; count: number }[]; salesByCurrency: { currency: string; totalMinor: number; orderCount: number }[]; customerCount: number; activeProductCount: number; bestSellers: { productId: string | null; productName: string; quantitySold: number }[] };
type NewsletterRecord = { id: string; email: string; locale: string; consentAt: string; confirmedAt: string | null; unsubscribedAt: string | null };
type NewsletterCampaign = { id: string; name: string; status: "draft"; sendEnabled: false; translations: Record<string, { subject: string; body: string }>; createdAt: string; updatedAt: string };
type NewsletterAudiencePreview = { campaign: NewsletterCampaign; sendEnabled: false; eligibleRecipients: number; eligibleByLocale: Record<"en" | "fr", number> };
type ContactRecord = { id: string; name: string; email: string; subject: string; message: string; locale: string; status: string; createdAt: string };
type ReviewRecord = { id: string; productId: string; authorId: string | null; rating: number; locale: string; title: string | null; content: string; status: string; createdAt: string };
type Shipment = { id: string; orderId: string; orderNumber: string; methodCode: string; carrier: string | null; trackingNumber: string | null; status: "pending" | "shipped" | "delivered"; cost: { amountMinor: number; currency: string }; shippedAt: string | null; deliveredAt: string | null };
type Tab = "dashboard" | "products" | "categories" | "inventory" | "markets" | "roles" | "permissions" | "users" | "pages" | "faqs" | "customers" | "orders" | "media" | "banners" | "coupons" | "promotions" | "newsletter" | "contacts" | "reviews";
type ListResource = "products" | "categories" | "roles" | "permissions" | "team" | "customers" | "orders" | "newsletter" | "contacts" | "reviews" | "pages";
type Copy = ReturnType<typeof getMessages>;

const formResourceByTab: Partial<Record<Tab, string>> = { products: "products", categories: "categories", inventory: "inventory", markets: "markets", roles: "roles", permissions: "permissions", users: "users", pages: "pages", faqs: "faqs", media: "media", banners: "banners", coupons: "coupons", promotions: "promotions", newsletter: "newsletter" };
const tabByFormResource = { ...Object.fromEntries(Object.entries(formResourceByTab).map(([tab, resource]) => [resource, tab])), roles: "users", permissions: "users" } as Record<string, Tab>;

function adminRootPath(pathname: string): string {
  const match = pathname.match(/^\/(en|fr)\/admin/);
  return match ? match[0] : "/en/admin";
}

function adminFormPath(pathname: string, tab: Tab, record: string): string | null {
  const resource = formResourceByTab[tab];
  return resource ? `${adminRootPath(pathname)}/forms/${resource}/${record}` : null;
}
function adminResourceFormPath(pathname: string, resource: string, record: string): string {
  return `${adminRootPath(pathname)}/forms/${resource}/${record}`;
}
const adminNavGroups: { label: keyof Copy; items: Tab[] }[] = [
  { label: "adminGroupOverview", items: ["dashboard"] },
  { label: "adminGroupCatalog", items: ["products", "categories", "inventory"] },
  { label: "adminGroupSales", items: ["orders", "customers", "markets", "coupons", "promotions"] },
  { label: "adminGroupContent", items: ["pages", "faqs", "banners", "media", "newsletter", "contacts", "reviews"] },
  { label: "adminGroupAccess", items: ["users"] },
];
const tabPermissionCodes: Record<Tab, string[]> = {
  dashboard: ["dashboard.read"],
  products: ["catalog.read", "catalog.manage"], categories: ["catalog.read", "catalog.manage"], inventory: ["catalog.read", "catalog.manage"], markets: ["catalog.read", "catalog.manage"],
  roles: ["roles.read", "roles.manage"], permissions: ["permissions.read", "permissions.manage"], users: ["users.assign_roles", "roles.read", "roles.manage", "permissions.read", "permissions.manage"],
  pages: ["content.read", "content.manage"], faqs: ["content.read", "content.manage"], banners: ["content.read", "content.manage"],
  customers: ["customers.read", "customers.manage"], orders: ["orders.read", "orders.manage"], media: ["media.read", "media.manage"], coupons: ["coupons.read", "coupons.manage"], promotions: ["catalog.read", "catalog.manage"],
  newsletter: ["newsletter.read", "newsletter.manage"], contacts: ["contact.read", "contact.manage"], reviews: ["reviews.read", "reviews.manage"],
};
function canAccessAdminTab(tab: Tab, permissions: string[]): boolean {
  if (tab === "users") return permissions.includes("roles.read") || permissions.includes("permissions.read");
  return tabPermissionCodes[tab].some((permission) => permissions.includes(permission));
}
const emptyTranslation: Translation = { name: "", description: "", seoTitle: "", seoDescription: "" };

function recordList<T>(value: T[] | { items?: T[] } | null): T[] {
  if (Array.isArray(value)) return value;
  return value?.items ?? [];
}

export function AdminConsole({ locale }: { locale: Locale }) {
  const pathname = usePathname();
  const router = useRouter();
  const formSegments = pathname.match(/\/admin\/forms\/([^/]+)\/([^/]+)$/);
  const formTab = formSegments ? tabByFormResource[formSegments[1]] ?? null : null;
  const formRecord = formSegments?.[2] ?? null;
  const isAdminFormPage = formTab !== null;
  const m = getMessages(locale);
  const { request, signOut, isAuthenticated, isRestoring } = useSession();
  const [tab, setTab] = useState<Tab>(formTab ?? "dashboard");
  const [accountPermissions, setAccountPermissions] = useState<string[] | null>(null);
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<Category[]>([]);
  const [roles, setRoles] = useState<Role[]>([]);
  const [permissions, setPermissions] = useState<Permission[]>([]);
  const [teamMembers, setTeamMembers] = useState<TeamMember[]>([]);
  const [pages, setPages] = useState<CmsPage[]>([]);
  const [faqs, setFaqs] = useState<FaqItem[]>([]);
  const [customers, setCustomers] = useState<Customer[]>([]);
  const [customerDetail, setCustomerDetail] = useState<Customer | null>(null);
  const [orders, setOrders] = useState<Order[]>([]);
  const [orderDetail, setOrderDetail] = useState<Order | null>(null);
  const [media, setMedia] = useState<Media[]>([]);
  const [banners, setBanners] = useState<Banner[]>([]);
  const [coupons, setCoupons] = useState<Coupon[]>([]);
  const [promotions, setPromotions] = useState<Promotion[]>([]);
  const [dashboard, setDashboard] = useState<DashboardData | null>(null);
  const [dashboardAccessDenied, setDashboardAccessDenied] = useState(false);
  const [newsletterRecords, setNewsletterRecords] = useState<NewsletterRecord[]>([]);
  const [newsletterCampaigns, setNewsletterCampaigns] = useState<NewsletterCampaign[]>([]);
  const [contactRecords, setContactRecords] = useState<ContactRecord[]>([]);
  const [reviewRecords, setReviewRecords] = useState<ReviewRecord[]>([]);
  const [resourcePages, setResourcePages] = useState<Record<ListResource, number>>({ products: 1, categories: 1, roles: 1, permissions: 1, team: 1, customers: 1, orders: 1, newsletter: 1, contacts: 1, reviews: 1, pages: 1 });
  const [hasMore, setHasMore] = useState<Record<ListResource, boolean>>({ products: false, categories: false, roles: false, permissions: false, team: false, customers: false, orders: false, newsletter: false, contacts: false, reviews: false, pages: false });
  const [loadingMore, setLoadingMore] = useState<ListResource | null>(null);
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const reportAdminError = useCallback((message: string) => setError(message), []);

  const load = useCallback(async (target: Tab = tab) => {
    setLoading(true); setError(""); setDashboardAccessDenied(false);
    setResourcePages({ products: 1, categories: 1, roles: 1, permissions: 1, team: 1, customers: 1, orders: 1, newsletter: 1, contacts: 1, reviews: 1, pages: 1 });
    setHasMore({ products: false, categories: false, roles: false, permissions: false, team: false, customers: false, orders: false, newsletter: false, contacts: false, reviews: false, pages: false });
    try {
      if (target === "dashboard") setDashboard(await request<DashboardData>("/api/v1/admin/dashboard", {}, { requiresAuth: true }));
      if (target === "products" || target === "inventory" || target === "markets" || target === "promotions") {
        const result = await request<Product[] | { items: Product[] }>("/api/v1/admin/products?page=1&size=100", {}, { requiresAuth: true });
        const items = recordList(result); setProducts(items); setHasMore((current) => ({ ...current, products: items.length === 100 }));
      }
      if (target === "products" || target === "inventory" || target === "categories") {
        const result = await request<Category[] | { items: Category[] }>("/api/v1/admin/categories?page=1&size=100", {}, { requiresAuth: true });
        const items = recordList(result); setCategories(items); setHasMore((current) => ({ ...current, categories: items.length === 100 }));
      }
      if ((target === "roles" || target === "users") && accountPermissions?.includes("roles.read")) {
        const result = await request<Role[] | { items: Role[] }>("/api/v1/admin/roles?page=1&size=100", {}, { requiresAuth: true });
        const items = recordList(result); setRoles(items); setHasMore((current) => ({ ...current, roles: items.length === 100 }));
      }
      if (target === "users" && accountPermissions?.includes("users.assign_roles") && accountPermissions.includes("roles.read")) {
        const result = await request<TeamMember[] | { items: TeamMember[] }>("/api/v1/admin/users?page=1&size=50", {}, { requiresAuth: true });
        const items = recordList(result); setTeamMembers(items); setHasMore((current) => ({ ...current, team: items.length === 50 }));
      }
      if ((target === "roles" || target === "permissions" || target === "users") && accountPermissions?.includes("permissions.read")) {
        const result = await request<Permission[] | { items: Permission[] }>("/api/v1/admin/permissions?page=1&size=100", {}, { requiresAuth: true });
        const items = recordList(result); setPermissions(items); setHasMore((current) => ({ ...current, permissions: items.length === 100 }));
      }
      if (target === "pages") { const items = recordList(await request<CmsPage[] | { items: CmsPage[] }>("/api/v1/admin/pages?page=1&size=100", {}, { requiresAuth: true })); setPages(items); setHasMore((current) => ({ ...current, pages: items.length === 100 })); }
      if (target === "faqs") setFaqs(recordList(await request<FaqItem[] | { items: FaqItem[] }>("/api/v1/admin/faqs", {}, { requiresAuth: true })));
      if (target === "customers") { const result = await request<Customer[] | { items: Customer[] }>("/api/v1/admin/customers?page=1&size=100", {}, { requiresAuth: true }); const items = recordList(result); setCustomers(items); setHasMore((current) => ({ ...current, customers: items.length === 100 })); setCustomerDetail(null); }
      if (target === "orders") { const result = await request<Order[] | { items: Order[] }>("/api/v1/admin/orders?page=1&size=100", {}, { requiresAuth: true }); const items = recordList(result); setOrders(items); setHasMore((current) => ({ ...current, orders: items.length === 100 })); setOrderDetail(null); }
      if (target === "media") setMedia(recordList(await request<Media[] | { items: Media[] }>("/api/v1/admin/media", {}, { requiresAuth: true })));
      if (target === "banners") setBanners(recordList(await request<Banner[] | { items: Banner[] }>("/api/v1/admin/banners", {}, { requiresAuth: true })));
      if (target === "coupons") setCoupons(recordList(await request<Coupon[] | { items: Coupon[] }>("/api/v1/admin/coupons?page=1&size=100", {}, { requiresAuth: true })));
      if (target === "promotions") setPromotions(recordList(await request<Promotion[] | { items: Promotion[] }>("/api/v1/admin/promotions", {}, { requiresAuth: true })));
      if (target === "newsletter") {
        const [subscriberResult, campaignResult] = await Promise.all([
          request<NewsletterRecord[] | { items: NewsletterRecord[] }>("/api/v1/admin/newsletter/subscribers?page=1&size=100", {}, { requiresAuth: true }),
          request<NewsletterCampaign[] | { items: NewsletterCampaign[] }>("/api/v1/admin/newsletter/campaigns?page=1&size=100", {}, { requiresAuth: true }),
        ]);
        const subscribers = recordList(subscriberResult); setNewsletterRecords(subscribers); setHasMore((current) => ({ ...current, newsletter: subscribers.length === 100 }));
        setNewsletterCampaigns(recordList(campaignResult));
      }
      if (target === "contacts") { const result = recordList(await request<ContactRecord[] | { items: ContactRecord[] }>("/api/v1/admin/contact-messages?page=1&size=100", {}, { requiresAuth: true })); setContactRecords(result); setHasMore((current) => ({ ...current, contacts: result.length === 100 })); }
      if (target === "reviews") { const result = recordList(await request<ReviewRecord[] | { items: ReviewRecord[] }>("/api/v1/admin/reviews?page=1&size=100", {}, { requiresAuth: true })); setReviewRecords(result); setHasMore((current) => ({ ...current, reviews: result.length === 100 })); }
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : m.requestFailed);
      if (target === "dashboard" && reason instanceof ApiRequestError && reason.status === 403) setDashboardAccessDenied(true);
    } finally { setLoading(false); }
  }, [accountPermissions, m.requestFailed, request, tab]);

  const loadMore = useCallback(async (resource: ListResource) => {
    if (loadingMore) return;
    const page = resourcePages[resource] + 1;
    setLoadingMore(resource); setError("");
    try {
      const path = `/api/v1/admin/${resource}?page=${page}&size=100`;
      if (resource === "products") {
        const result = await request<Product[] | { items: Product[] }>(path, {}, { requiresAuth: true });
        const items = recordList(result); setProducts((current) => [...current, ...items]); setHasMore((current) => ({ ...current, products: items.length === 100 }));
      } else if (resource === "categories") {
        const result = await request<Category[] | { items: Category[] }>(path, {}, { requiresAuth: true });
        const items = recordList(result); setCategories((current) => [...current, ...items]); setHasMore((current) => ({ ...current, categories: items.length === 100 }));
      } else if (resource === "roles") {
        const result = await request<Role[] | { items: Role[] }>(path, {}, { requiresAuth: true });
        const items = recordList(result); setRoles((current) => [...current, ...items]); setHasMore((current) => ({ ...current, roles: items.length === 100 }));
      } else if (resource === "permissions") {
        const result = await request<Permission[] | { items: Permission[] }>(path, {}, { requiresAuth: true });
        const items = recordList(result); setPermissions((current) => [...current, ...items]); setHasMore((current) => ({ ...current, permissions: items.length === 100 }));
      } else if (resource === "team") {
        const result = await request<TeamMember[] | { items: TeamMember[] }>(`/api/v1/admin/users?page=${page}&size=50`, {}, { requiresAuth: true });
        const items = recordList(result); setTeamMembers((current) => [...current, ...items]); setHasMore((current) => ({ ...current, team: items.length === 50 }));
      } else if (resource === "orders") {
        const result = await request<Order[] | { items: Order[] }>(path, {}, { requiresAuth: true });
        const items = recordList(result); setOrders((current) => [...current, ...items]); setHasMore((current) => ({ ...current, orders: items.length === 100 }));
      } else if (resource === "customers") {
        const result = await request<Customer[] | { items: Customer[] }>(`/api/v1/admin/customers?page=${page}&size=100`, {}, { requiresAuth: true });
        const items = recordList(result); setCustomers((current) => [...current, ...items]); setHasMore((current) => ({ ...current, customers: items.length === 100 }));
      } else if (resource === "newsletter") {
        const items = recordList(await request<NewsletterRecord[] | { items: NewsletterRecord[] }>(`/api/v1/admin/newsletter/subscribers?page=${page}&size=100`, {}, { requiresAuth: true })); setNewsletterRecords((current) => [...current, ...items]); setHasMore((current) => ({ ...current, newsletter: items.length === 100 }));
      } else if (resource === "pages") {
        const items = recordList(await request<CmsPage[] | { items: CmsPage[] }>(path, {}, { requiresAuth: true })); setPages((current) => [...current, ...items]); setHasMore((current) => ({ ...current, pages: items.length === 100 }));
      } else if (resource === "contacts") {
        const items = recordList(await request<ContactRecord[] | { items: ContactRecord[] }>(`/api/v1/admin/contact-messages?page=${page}&size=100`, {}, { requiresAuth: true })); setContactRecords((current) => [...current, ...items]); setHasMore((current) => ({ ...current, contacts: items.length === 100 }));
      } else {
        const items = recordList(await request<ReviewRecord[] | { items: ReviewRecord[] }>(`/api/v1/admin/reviews?page=${page}&size=100`, {}, { requiresAuth: true })); setReviewRecords((current) => [...current, ...items]); setHasMore((current) => ({ ...current, reviews: items.length === 100 }));
      }
      setResourcePages((current) => ({ ...current, [resource]: page }));
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : m.requestFailed);
    } finally { setLoadingMore(null); }
  }, [loadingMore, m.requestFailed, request, resourcePages]);

  useEffect(() => { if (!isRestoring && isAuthenticated) void load(tab); }, [isAuthenticated, isRestoring, load, tab]);

  useEffect(() => { if (formTab && formTab !== tab) setTab(formTab); }, [formTab, tab]);

  useEffect(() => {
    if (!isAuthenticated || !formTab || !formRecord || formRecord === "new" || formRecord === "edit" || loading) return;
    if (formTab === "products") return;
    const row = [...document.querySelectorAll<HTMLTableRowElement>("tr[data-admin-record-id]")].find((item) => item.dataset.adminRecordId === formRecord);
    row?.querySelector<HTMLButtonElement>(".admin-table-action")?.click();
  }, [formRecord, formTab, isAuthenticated, loading]);

  useEffect(() => {
    if (isRestoring || !isAuthenticated) return;
    let current = true;
    void request<{ permissions: string[] }>("/api/v1/account/permissions", {}, { requiresAuth: true })
      .then((result) => {
        if (!current) return;
        setAccountPermissions(result.permissions);
        const available = adminNavGroups.flatMap((group) => group.items).find((key) => canAccessAdminTab(key, result.permissions));
        if (available) setTab((active) => canAccessAdminTab(active, result.permissions) ? active : available);
      })
      .catch(() => { if (current) setAccountPermissions([]); });
    return () => { current = false; };
  }, [isAuthenticated, isRestoring, request]);
  useEffect(() => {
    if (!sidebarOpen) return;
    const closeOnEscape = (event: KeyboardEvent) => { if (event.key === "Escape") setSidebarOpen(false); };
    window.addEventListener("keydown", closeOnEscape);
    return () => window.removeEventListener("keydown", closeOnEscape);
  }, [sidebarOpen]);

  if (isRestoring) return <main id="main-content" className="admin-loading"><p>{m.loading}</p></main>;
  if (!isAuthenticated) return <main id="main-content" className="admin-login-required"><div><Image className="admin-login-brand" src="/brand/blossom-treasure-cosmetics-20261206.png" alt="Blossom Treasure Cosmetics" width={689} height={278} /><p className="eyebrow">{m.admin}</p><h1>{m.adminAccessRequired}</h1><Link className="button button-primary" href={`/${locale}/account/login`}>{m.signIn}</Link></div></main>;

  async function submit(path: string, method: "POST" | "PUT", payload: unknown, success: string, after?: () => void) {
    setBusy(true); setError(""); setNotice("");
    try {
      const result = await request<{ id?: string }>(path, { method, body: JSON.stringify(payload) }, { requiresAuth: true });
      setNotice(success); after?.(); await load(tab);
      if (isAdminFormPage && formTab === "products" && formRecord === "new" && method === "POST" && result.id) router.push(adminResourceFormPath(pathname, "products", result.id));
      else if (isAdminFormPage) router.push(adminRootPath(pathname));
    } catch (reason) {
      setError(reason instanceof ApiRequestError && reason.status === 403 ? `${reason.message} — ${m.permissionRequired}` : reason instanceof Error ? reason.message : m.requestFailed);
    } finally { setBusy(false); }
  }

  return <main id="main-content" className={`admin-shell${sidebarOpen ? " admin-sidebar-open" : ""}${isAdminFormPage ? " admin-form-page" : ""}`}>
    <button className="admin-mobile-scrim" type="button" aria-label={m.closeAdminMenu} onClick={() => setSidebarOpen(false)} tabIndex={sidebarOpen ? 0 : -1} />
    <aside id="admin-sidebar" className="admin-sidebar" aria-label={m.adminSections}>
      <Link className="admin-brand" href={`/${locale}`} aria-label={m.homeLabel}><Image src="/brand/blossom-treasure-cosmetics-20261206.png" alt="" width={689} height={278} /><small>BLOSSOM · ADMIN</small></Link>
      <nav className="admin-nav" aria-label={m.adminSections}>{adminNavGroups.map((group) => {
        const visibleItems = accountPermissions === null ? [] : group.items.filter((key) => canAccessAdminTab(key, accountPermissions));
        if (!visibleItems.length) return null;
        return <div className="admin-nav-group" key={group.label}><p className="admin-nav-heading">{m[group.label]}</p>{visibleItems.map((key) => <button type="button" key={key} aria-current={tab === key ? "page" : undefined} onClick={() => { if (isAdminFormPage) router.push(adminRootPath(pathname)); setTab(key); setError(""); setNotice(""); setSidebarOpen(false); }}><AdminNavIcon tab={key} />{m[tabMessageKey[key]]}</button>)}</div>;
      })}</nav>
      <div className="admin-sidebar-footer"><Link className="admin-store-link" href={`/${locale}`}>{m.viewStore}</Link><button type="button" className="admin-signout" onClick={() => void signOut()}><span aria-hidden="true">⏻</span>{m.signOut}</button></div>
    </aside>
    <section className="admin-main-column">
      <header className="admin-topbar"><button className="admin-menu-toggle" type="button" aria-label={sidebarOpen ? m.closeAdminMenu : m.adminSections} aria-expanded={sidebarOpen} aria-controls="admin-sidebar" onClick={() => setSidebarOpen((open) => !open)}><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" /></svg></button><div><span className="admin-topbar-label">{m.admin}</span></div><Link href={`/${locale}`} className="admin-topbar-store">{m.viewStore}</Link></header>
      <div className="admin-content">
    {tab === "dashboard" && <div className="admin-page-heading"><p className="eyebrow">{m.admin}</p><h1>{m[tabMessageKey[tab]]}</h1><p>{m.dashboardAdminNote}</p></div>}
    {error && tab !== "dashboard" && <p role="alert" className="form-status">{error}</p>}{notice && <p role="status" className="form-success">{notice}</p>}
    {isAdminFormPage && <Link className="admin-form-return" href={adminRootPath(pathname)}>{m.adminBackToList}</Link>}
    {loading ? <p className="admin-loading-inline">{m.loading}</p> : <div className="admin-workspace" data-admin-tab={tab}>
      {tab === "dashboard" && dashboard && <DashboardManager data={dashboard} locale={locale} m={m} canManageCatalog={accountPermissions?.includes("catalog.manage") === true} canViewOrders={accountPermissions?.some((permission) => permission === "orders.read" || permission === "orders.manage") === true} onCreateProduct={() => router.push(adminResourceFormPath(pathname, "products", "new"))} onNavigate={(target) => { if (isAdminFormPage) router.push(adminRootPath(pathname)); setTab(target); setError(""); setNotice(""); }} />}
      {tab === "dashboard" && !dashboard && error && <section className="admin-dashboard-state" role="alert"><h2>{m.adminDashboard}</h2><p>{error}</p>{dashboardAccessDenied && <p>{m.adminDashboardPermissionHint}</p>}<button type="button" className="admin-dashboard-retry" disabled={loading} onClick={() => void load("dashboard")}>{loading ? m.loading : m.retry}</button></section>}
      {tab === "dashboard" && !dashboard && !error && <p className="admin-loading-inline" role="status">{m.loading}</p>}
      {tab === "products" && <ProductManager locale={locale} products={products} categories={categories} canManageImages={accountPermissions?.includes("catalog.manage") === true && accountPermissions.includes("media.read")} canUploadMedia={accountPermissions?.includes("media.manage") === true} canManage={accountPermissions?.includes("catalog.manage") === true} showForm={isAdminFormPage} formRecord={formRecord} busy={busy} m={m} submit={submit} hasMore={hasMore} loadingMore={loadingMore} loadMore={loadMore} />}
      {tab === "categories" && <CategoryManager locale={locale} categories={categories} canUploadMedia={accountPermissions?.includes("media.manage") === true} busy={busy} m={m} submit={submit} hasMore={hasMore} loadingMore={loadingMore} loadMore={loadMore} />}
      {tab === "inventory" && <InventoryManager locale={locale} products={products} busy={busy} m={m} submit={submit} hasMore={hasMore} loadingMore={loadingMore} loadMore={loadMore} />}
      {tab === "markets" && <MarketManager locale={locale} products={products} busy={busy} m={m} submit={submit} hasMore={hasMore} loadingMore={loadingMore} loadMore={loadMore} />}
    {tab === "users" && <UserAccessManager locale={locale} initialView={formSegments?.[1] === "roles" ? "roles" : formSegments?.[1] === "permissions" ? "permissions" : "members"} formRecord={formRecord} teamMembers={teamMembers} roles={roles} permissions={permissions} canAssignRoles={accountPermissions?.includes("users.assign_roles") === true} canReadRoles={accountPermissions?.includes("roles.read") === true} canManageRoles={accountPermissions?.includes("roles.manage") === true} canReadPermissions={accountPermissions?.includes("permissions.read") === true} canManagePermissions={accountPermissions?.includes("permissions.manage") === true} busy={busy} m={m} submit={submit} hasMore={hasMore} loadingMore={loadingMore} loadMore={loadMore} />}
      {tab === "pages" && <CmsPageManager locale={locale} pages={pages} busy={busy} m={m} submit={submit} listProps={{ hasMore, loadingMore, loadMore, m }} />}
      {tab === "faqs" && <FaqManager locale={locale} faqs={faqs} busy={busy} m={m} submit={submit} />}
      {tab === "customers" && <CustomerManager locale={locale} customers={customers} selected={customerDetail} canManage={accountPermissions?.includes("customers.manage") ?? false} canReadOrders={accountPermissions?.includes("orders.read") ?? false} setActive={(customer, active) => void submit(`/api/v1/admin/customers/${encodeURIComponent(customer.id)}`, "PUT", { active }, m.adminSaved, () => { setCustomers((rows) => rows.map((row) => row.id === customer.id ? { ...row, active } : row)); void request<Customer>(`/api/v1/admin/customers/${encodeURIComponent(customer.id)}`, {}, { requiresAuth: true }).then(setCustomerDetail).catch((reason) => setError(reason instanceof Error ? reason.message : m.requestFailed)); })} select={async (id) => { try { setCustomerDetail(await request<Customer>(`/api/v1/admin/customers/${encodeURIComponent(id)}`, {}, { requiresAuth: true })); setError(""); } catch (reason) { setError(reason instanceof Error ? reason.message : m.requestFailed); } }} busy={busy} listProps={{ hasMore, loadingMore, loadMore, m }} />}
      {tab === "orders" && <OrderManager locale={locale} orders={orders} selected={orderDetail} select={async (id) => { try { setOrderDetail(await request<Order>(`/api/v1/admin/orders/${encodeURIComponent(id)}`, {}, { requiresAuth: true })); setError(""); } catch (reason) { setError(reason instanceof Error ? reason.message : m.requestFailed); } }} listProps={{ hasMore, loadingMore, loadMore, m }} />}
      {tab === "media" && <MediaManager uploadOnly={isAdminFormPage && formRecord === "new"} media={media} m={m} refresh={() => load("media")} onUploaded={(uploaded) => setMedia((items) => [uploaded, ...items.filter((item) => item.path !== uploaded.path)])} reportError={reportAdminError} />}
      {tab === "banners" && <BannerManager banners={banners} locale={locale} canUploadMedia={accountPermissions?.includes("media.manage") === true} busy={busy} m={m} submit={submit} refresh={() => load("banners")} reportError={reportAdminError} />}
      {tab === "coupons" && <CouponManager coupons={coupons} locale={locale} busy={busy} m={m} submit={submit} />}
      {tab === "promotions" && <PromotionManager promotions={promotions} products={products} canManage={accountPermissions?.includes("catalog.manage") === true} locale={locale} busy={busy} m={m} submit={submit} />}
      {tab === "newsletter" && <div className="admin-stack"><NewsletterCampaignManager campaigns={newsletterCampaigns} locale={locale} canManage={accountPermissions?.includes("newsletter.manage") === true} busy={busy} m={m} submit={submit} reportError={reportAdminError} /><ReadOnlyRecords title={m.adminNewsletter} note={m.newsletterAdminNote} headers={[m.email, m.language, m.consentRecorded, m.unsubscribed]} empty={m.noAdminRecords} rows={newsletterRecords.map((r) => ({ id: r.id, label: r.email, cells: [r.locale.toUpperCase(), new Date(r.consentAt).toLocaleString(locale), r.unsubscribedAt ? new Date(r.unsubscribedAt).toLocaleString(locale) : m.no] }))} loadMoreProps={{ hasMore, loadingMore, loadMore, m }} resource="newsletter" action={<NewsletterSubscriberExport locale={locale} m={m} />} /></div>}
      {tab === "contacts" && <ReadOnlyRecords title={m.adminContacts} note={m.contactAdminNote} headers={[m.contactName, m.email, m.contactSubject, m.adminStatus, m.createdAt, m.message, m.moderationAction]} empty={m.noAdminRecords} rows={contactRecords.map((r) => ({ id: r.id, label: r.name, cells: [r.email, r.subject, r.status, new Date(r.createdAt).toLocaleString(locale), r.message, <select aria-label={m.moderationAction} value={r.status} disabled={busy} onChange={(event) => void submit(`/api/v1/admin/contact-messages/${encodeURIComponent(r.id)}`, "PUT", { status: event.target.value }, m.adminSaved)}><option value="new">{m.messageStatusNew}</option><option value="read">{m.messageStatusRead}</option><option value="closed">{m.messageStatusClosed}</option></select>] }))} loadMoreProps={{ hasMore, loadingMore, loadMore, m }} resource="contacts" />}
      {tab === "reviews" && <ReadOnlyRecords title={m.adminReviews} note={m.reviewAdminNote} headers={[m.reviewContent, m.rating, m.adminStatus, m.createdAt, m.moderationAction]} empty={m.noAdminRecords} rows={reviewRecords.map((r) => ({ id: r.id, label: r.title || r.content, cells: [r.rating, r.status, new Date(r.createdAt).toLocaleString(locale), <select aria-label={m.moderationAction} value={r.status} disabled={busy} onChange={(event) => void submit(`/api/v1/admin/reviews/${encodeURIComponent(r.id)}`, "PUT", { status: event.target.value }, m.adminSaved)}><option value="pending">{m.reviewStatusPending}</option><option value="approved">{m.reviewStatusApproved}</option><option value="rejected">{m.reviewStatusRejected}</option></select>] }))} loadMoreProps={{ hasMore, loadingMore, loadMore, m }} resource="reviews" />}
    </div>}
      </div>
    </section>
  </main>;
}

const tabMessageKey: Record<Tab, keyof Copy> = { dashboard: "adminDashboard", products: "adminProducts", categories: "adminCategories", inventory: "adminInventory", markets: "adminMarkets", roles: "adminRoles", permissions: "adminPermissions", users: "teamSectionLabel", pages: "adminContentPages", faqs: "adminFaqs", customers: "adminCustomers", orders: "adminOrders", media: "adminMedia", banners: "adminBanners", coupons: "adminCoupons", promotions: "adminPromotions", newsletter: "adminNewsletter", contacts: "adminContacts", reviews: "adminReviews" };
function AdminNavIcon({ tab }: { tab: Tab }) {
  const shared = { fill: "none", stroke: "currentColor", strokeWidth: 1.7, strokeLinecap: "round" as const, strokeLinejoin: "round" as const };
  const icon: Record<Tab, ReactNode> = {
    dashboard: <><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="4" rx="1"/><rect x="14" y="10" width="7" height="11" rx="1"/><rect x="3" y="13" width="7" height="8" rx="1"/></>,
    products: <><path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z"/><path d="m4.5 7.5 7.5 4 7.5-4M12 12v9"/></>,
    categories: <><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></>,
    inventory: <><path d="M4 7h16v14H4zM2 3h20v4H2z"/><path d="M10 12h4"/></>,
    markets: <><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></>,
    roles: <><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/></>,
    permissions: <><circle cx="8" cy="15" r="4"/><path d="m11 12 8-8 3 3-3 3h-3v3h-3"/></>,
    users: <><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/></>,
    pages: <><path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 13h7M9 17h7"/></>,
    faqs: <><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8A8.5 8.5 0 0 1 12.5 20a8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7A8.4 8.4 0 0 1 4 11.5 8.5 8.5 0 0 1 8.7 4a8.4 8.4 0 0 1 3.8-.9h.5A8.5 8.5 0 0 1 21 11v.5Z"/><path d="M9.5 9a2.5 2.5 0 0 1 5 0c0 1.5-2.5 2-2.5 3.5M12 16h.01"/></>,
    customers: <><circle cx="9" cy="8" r="4"/><path d="M2 21v-2a7 7 0 0 1 14 0v2M16 4a4 4 0 0 1 0 8M18 14a6 6 0 0 1 4 5v2"/></>,
    orders: <><path d="M3 3h2l2.5 12h11l2-8H6"/><circle cx="9" cy="19" r="1"/><circle cx="18" cy="19" r="1"/></>,
    media: <><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></>,
    banners: <><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 10v10"/></>,
    coupons: <><path d="M3 8a2 2 0 0 0 0 4 2 2 0 0 1 0 4v4h18v-4a2 2 0 0 1 0-4 2 2 0 0 0 0-4V4H3v4Z"/><path d="m9 9 6 6M15 9h.01M9 15h.01"/></>,
    promotions: <><path d="m12 2 1.8 6.2L20 10l-6.2 1.8L12 18l-1.8-6.2L4 10l6.2-1.8L12 2Z"/><path d="m19 15 .8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8L19 15Z"/></>,
    newsletter: <><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></>,
    contacts: <><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8A8.5 8.5 0 0 1 12.5 20a8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7A8.4 8.4 0 0 1 4 11.5 8.5 8.5 0 0 1 12.5 3h.5a8.5 8.5 0 0 1 8 8v.5Z"/></>,
    reviews: <><path d="m12 3 2.7 5.5 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3Z"/></>,
  };
  return <svg className="admin-nav-icon" viewBox="0 0 24 24" aria-hidden="true" {...shared}>{icon[tab]}</svg>;
}

function DashboardManager({ data, locale, m, onNavigate, onCreateProduct, canManageCatalog, canViewOrders }: { data: DashboardData; locale: Locale; m: Copy; onNavigate: (tab: Tab) => void; onCreateProduct: () => void; canManageCatalog: boolean; canViewOrders: boolean }) {
  const format = (minor: number, currency: string) => { const formatter = new Intl.NumberFormat(locale, { style: "currency", currency }); const digits = formatter.resolvedOptions().maximumFractionDigits ?? 2; return formatter.format(minor / (10 ** digits)); };
  const orderCount = data.ordersByStatus.reduce((total, row) => total + row.count, 0);
  return <section className="admin-section admin-dashboard">
    <section className="admin-quick-actions" aria-labelledby="admin-quick-actions-title">
      <h2 id="admin-quick-actions-title">{m.adminQuickActions}</h2>
      <div>
        {canManageCatalog && <button type="button" onClick={onCreateProduct}>{m.quickAddProduct}</button>}
        {canManageCatalog && <button type="button" onClick={() => onNavigate("inventory")}>{m.quickUpdateStock}</button>}
        {canViewOrders && <button type="button" onClick={() => onNavigate("orders")}>{m.quickViewOrders}</button>}
        {canManageCatalog && <button type="button" onClick={() => onNavigate("promotions")}>{m.quickCreatePromotion}</button>}
      </div>
    </section>
    <div className="admin-metric-grid"><article className="admin-metric-card"><span>{m.orderCount}</span><strong>{orderCount}</strong></article><article className="admin-metric-card"><span>{m.customerCount}</span><strong>{data.customerCount}</strong></article><article className="admin-metric-card"><span>{m.activeProductsCount}</span><strong>{data.activeProductCount}</strong></article></div>
    <div className="admin-dashboard-table-grid"><AdminTable headers={[m.orderStatus, m.orderCount]} emptyLabel={m.noAdminRecords} rows={data.ordersByStatus.map((row) => ({ id: row.status, label: row.status, cells: [row.count] }))} />
    <AdminTable headers={[m.salesByCurrency, m.orderCount]} emptyLabel={m.noAdminRecords} rows={data.salesByCurrency.map((row) => ({ id: row.currency, label: row.currency, cells: [format(row.totalMinor, row.currency), row.orderCount] }))} />
    <AdminTable headers={[m.bestSellingProducts, m.quantitySold]} emptyLabel={m.noAdminRecords} rows={data.bestSellers.map((row) => ({ id: row.productId ?? row.productName, label: row.productName, cells: [row.quantitySold] }))} /></div>
  </section>;
}

function ReadOnlyRecords({ title, note, headers, empty, rows, loadMoreProps, resource, action }: { title: string; note: string; headers: string[]; empty: string; rows: { id: string; label: string; cells: React.ReactNode[] }[]; loadMoreProps: Pick<ManagerProps, "hasMore" | "loadingMore" | "loadMore" | "m">; resource: ListResource; action?: React.ReactNode }) {
  return <section className="admin-section"><header className="admin-section-heading"><div><h2>{title}</h2><p>{note}</p></div>{action}</header><AdminTable headers={headers} emptyLabel={empty} rows={rows} /><LoadMoreButton resource={resource} props={loadMoreProps} /></section>;
}

function NewsletterSubscriberExport({ locale, m }: { locale: Locale; m: Copy }) {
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
type ManagerProps = { locale: Locale; busy: boolean; m: Copy; submit: (path: string, method: "POST" | "PUT", payload: unknown, success: string, after?: () => void) => Promise<void>; hasMore: Record<ListResource, boolean>; loadingMore: ListResource | null; loadMore: (resource: ListResource) => Promise<void> };

function formatVariantLabel(variant: Variant, m: Copy): string {
  const choices = Object.entries(variant.options).filter(([, value]) => value !== null && value !== "").map(([name, value]) => `${name.replace(/[_-]+/g, " ")}: ${value}`);
  return choices.join(" · ") || m.defaultVariantName;
}

function currencyDecimals(locale: Locale, currency: string): number {
  try { return new Intl.NumberFormat(locale, { style: "currency", currency }).resolvedOptions().maximumFractionDigits ?? 2; }
  catch { return 2; }
}

function LoadMoreButton({ resource, props }: { resource: ListResource; props: Pick<ManagerProps, "hasMore" | "loadingMore" | "loadMore" | "m"> }) {
  if (!props.hasMore[resource]) return null;
  return <button className="text-button load-more" type="button" disabled={props.loadingMore !== null} onClick={() => void props.loadMore(resource)}>{props.loadingMore === resource ? props.m.loading : props.m.loadMore}</button>;
}

type AdminTableRow = { id: string; label: string; visualLabel?: ReactNode; cells: ReactNode[]; selected?: boolean; onSelect?: () => void };
function revealAdminForm() {
  requestAnimationFrame(() => {
    const form = document.querySelector<HTMLElement>(".admin-section > .admin-form");
    if (!form) return;
    form.scrollIntoView({ behavior: "smooth", block: "start" });
    form.querySelector<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>("input:not([type=hidden]):not(:disabled), select:not(:disabled), textarea:not(:disabled)")?.focus({ preventScroll: true });
  });
}

function AdminTable({ headers, rows, emptyLabel, formResource }: { headers: string[]; rows: AdminTableRow[]; emptyLabel: string; formResource?: string }) {
  const pathname = usePathname();
  const router = useRouter();
  const locale = pathname.split("/")[1] === "fr" ? "fr" : "en";
  const m = getMessages(locale);
  const [search, setSearch] = useState("");
  const actionColumn = headers.at(-1) === m.edit;
  const filteredRows = rows.filter((row) => `${row.label} ${row.cells.filter((cell) => typeof cell === "string" || typeof cell === "number").join(" ")}`.toLocaleLowerCase(locale).includes(search.trim().toLocaleLowerCase(locale)));
  const columns = actionColumn ? headers : rows.some((row) => row.onSelect) ? [...headers, m.edit] : headers;
  return <div className="admin-table-card"><div className="admin-table-toolbar"><form className="admin-table-search-form" role="search" onSubmit={(event) => event.preventDefault()}><label className="admin-table-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.5"/><path d="m16 16 5 5"/></svg><input aria-label={m.adminSearch} type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder={m.adminSearch} /></label>{search && <button type="button" className="admin-search-clear" onClick={() => setSearch("")}>{m.cancel}</button>}</form><span className="admin-table-count">{filteredRows.length} {m.adminRecordsCount}</span></div><div className="admin-table-scroll"><table className="admin-table"><caption className="visually-hidden">{headers.join(" · ")}</caption><thead><tr>{columns.map((header) => <th scope="col" key={header}>{header}</th>)}</tr></thead><tbody>{filteredRows.length ? filteredRows.map((row) => <tr key={row.id} data-admin-record-id={row.id} aria-selected={row.selected || undefined}><th scope="row">{row.visualLabel ? <span className="admin-table-visual-label">{row.visualLabel}<span>{row.label}</span></span> : row.label}</th>{row.cells.slice(0, actionColumn && row.onSelect ? -1 : row.cells.length).map((cell, index) => <td key={`${row.id}-${index}`}>{cell}</td>)}{(actionColumn || columns.length > headers.length) && <td className="admin-table-action-cell">{row.onSelect && <button type="button" className="admin-table-action" onClick={(event) => { row.onSelect?.(); const workspace = event.currentTarget.closest<HTMLElement>(".admin-workspace"); const target = formResource ? adminResourceFormPath(pathname, formResource, row.id) : actionColumn && workspace?.dataset.adminTab ? adminFormPath(pathname, workspace.dataset.adminTab as Tab, row.id) : null; if (target) router.push(target); else revealAdminForm(); }}>{m.edit}</button>}</td>}</tr>) : <tr><td className="admin-table-empty" colSpan={columns.length}>{emptyLabel}</td></tr>}</tbody></table></div></div>;
}

function AdminCreateAction({ m, label = m.create, formResource }: { m: Copy; label?: string; formResource?: string }) {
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

function AdminSectionHeader({ title, note, m, canCreate = true, createLabel, formResource }: { title: string; note: string; m: Copy; canCreate?: boolean; createLabel?: string; formResource?: string }) {
  return <header className="admin-section-heading"><div><h2>{title}</h2><p>{note}</p></div>{canCreate && <AdminCreateAction m={m} label={createLabel} formResource={formResource} />}</header>;
}

function ProductManager({ locale, products, categories, canManageImages, canUploadMedia, canManage, showForm, formRecord, busy, m, submit, ...listProps }: ManagerProps & { products: Product[]; categories: Category[]; canManageImages: boolean; canUploadMedia: boolean; canManage: boolean; showForm: boolean; formRecord: string | null }) {
  const { request } = useSession();
  const [id, setId] = useState("");
  const [loadedProduct, setLoadedProduct] = useState<Product | null>(null);
  const [recordLoading, setRecordLoading] = useState(false);
  const [recordError, setRecordError] = useState("");
  const [slug, setSlug] = useState(""); const [active, setActive] = useState(true); const [featured, setFeatured] = useState(false); const [categoryIds, setCategoryIds] = useState<string[]>([]);
  const [brand, setBrand] = useState(""); const [barcode, setBarcode] = useState(""); const [packageQuantity, setPackageQuantity] = useState("");
  const [media, setMedia] = useState<Media[]>([]); const [imagePath, setImagePath] = useState(""); const [initialImagePath, setInitialImagePath] = useState("");
  const [en, setEn] = useState<Translation>(emptyTranslation); const [fr, setFr] = useState<Translation>(emptyTranslation); const [includeFr, setIncludeFr] = useState(false);
  const managedProducts = loadedProduct && !products.some((product) => product.id === loadedProduct.id) ? [...products, loadedProduct] : products;
  function formatPrice(amountMinor: number, currency: string) { const formatter = new Intl.NumberFormat(locale, { style: "currency", currency }); const digits = formatter.resolvedOptions().maximumFractionDigits ?? 2; return formatter.format(amountMinor / (10 ** digits)); }
  useEffect(() => { if (!canManageImages) return; let current = true; void request<Media[] | { items: Media[] }>("/api/v1/admin/media", {}, { requiresAuth: true }).then((result) => { if (current) setMedia(recordList(result)); }).catch(() => { if (current) setMedia([]); }); return () => { current = false; }; }, [canManageImages, request]);
  function choose(value: string) { setId(value); const item = managedProducts.find((product) => product.id === value); setSlug(item?.slug ?? ""); setBrand(item?.brand ?? ""); setBarcode(item?.barcode ?? ""); setPackageQuantity(item?.packageQuantity ?? ""); setActive(item?.active ?? true); setFeatured(item?.featured ?? false); setCategoryIds(item?.categories.map((c) => c.id) ?? []); setImagePath(item?.managedImagePath ?? ""); setInitialImagePath(item?.managedImagePath ?? ""); setEn(item?.translations.en ?? emptyTranslation); setFr(item?.translations.fr ?? emptyTranslation); setIncludeFr(Boolean(item?.translations.fr)); }
  useEffect(() => {
    if (!showForm || !formRecord || formRecord === "new") return;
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
  }, [showForm, formRecord, products, loadedProduct, request, m.requestFailed]);
  function save(event: FormEvent) { event.preventDefault(); const translations: Record<string, Translation> = { en: en.name ? en : { ...en, name: "" } }; if (includeFr) translations.fr = fr; const generatedSlug = slug || `${(en.name || fr.name || "product").normalize("NFKD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "")}-${crypto.randomUUID().slice(0, 8)}`; const data = { slug: generatedSlug, brand: brand.trim() || null, barcode: barcode.trim() || null, packageQuantity: packageQuantity.trim() || null, active, featured, categoryIds, translations, imagePath: imagePath || null, removeImage: Boolean(id && initialImagePath && !imagePath) }; void submit(id ? `/api/v1/admin/products/${encodeURIComponent(id)}` : "/api/v1/admin/products", id ? "PUT" : "POST", data, m.adminSaved, () => choose("")); }
  function renderCategory(category: Category) { return <label className="checkbox-field" key={category.id}><input type="checkbox" checked={categoryIds.includes(category.id)} onChange={(event) => setCategoryIds(event.target.checked ? [...categoryIds, category.id] : categoryIds.filter((value) => value !== category.id))} /><span>{category.translations[locale]?.name ?? category.translations.en?.name ?? category.slug}</span></label>; }
  return <section className="admin-section"><AdminSectionHeader title={m.adminProducts} note={m.productAdminNote} m={m} />
    <AdminTable headers={[m.product, m.adminCategories, m.adminVariants, m.adminInventory, m.adminPrice, m.adminStatus, m.edit]} emptyLabel={m.noAdminRecords} rows={products.map((item) => { const names = item.translations[locale]?.name ?? item.translations.en?.name ?? item.slug; const variants = item.variants ?? []; const currencies = [...new Set(variants.map((variant) => variant.price.currency))]; const lowestPrice = currencies.length === 1 ? variants.reduce<number | null>((lowest, variant) => lowest === null || variant.price.amountMinor < lowest ? variant.price.amountMinor : lowest, null) : null; const stock = variants.reduce((total, variant) => total + (variant.inventory?.onHand ?? 0), 0); const cover = item.coverImagePath ? resolveProductImage(item.coverImagePath) : null; return { id: item.id, label: names, visualLabel: <span className="admin-product-thumb">{cover ? <img src={cover} alt="" loading="lazy" /> : <span aria-hidden="true">—</span>}</span>, cells: [item.categories.map((category) => { const record = categories.find((candidate) => candidate.id === category.id); return record?.translations[locale]?.name ?? record?.translations.en?.name ?? category.slug; }).join(", ") || "—", variants.length, stock, lowestPrice === null ? currencies.length > 1 ? m.adminMixedPriceCurrencies : "—" : formatPrice(lowestPrice, currencies[0]), item.active ? m.active : m.inactive, m.edit], selected: id === item.id, onSelect: () => choose(item.id) }; })} /><LoadMoreButton resource="products" props={{ ...listProps, m }} />
    <form className="admin-form admin-form-complex" onSubmit={save}><AdminFormTitle title={id ? m.editProduct : m.createProduct} m={m} />
      <div className="form-grid"><label className="field-label"><span>{m.productBrand}</span><input maxLength={180} value={brand} onChange={(event) => setBrand(event.target.value)} /></label><label className="field-label"><span>{m.productPackageQuantity}</span><input maxLength={80} value={packageQuantity} onChange={(event) => setPackageQuantity(event.target.value)} /></label></div>
      <div className="admin-checkboxes"><Toggle label={m.active} checked={active} set={setActive} /><Toggle label={m.featured} checked={featured} set={setFeatured} /></div>
      <fieldset className="admin-form-group"><legend>{m.adminCategories}</legend><div className="admin-category-groups">{categories.filter((category) => category.active && category.parentId === null).map((department) => {
        const departmentName = department.translations[locale]?.name ?? department.translations.en?.name ?? department.slug;
        const children = categories.filter((category) => category.active && category.parentId === department.id);
        return <section className="admin-category-group" key={department.id}><h4>{departmentName}</h4>{renderCategory(department)}{children.length > 0 && <div>{children.map(renderCategory)}</div>}</section>;
      })}{categories.filter((category) => category.active && category.parentId !== null && !categories.some((parent) => parent.id === category.parentId)).map((category) => <section className="admin-category-group" key={category.id}><h4>{category.translations[locale]?.name ?? category.translations.en?.name ?? category.slug}</h4>{categories.filter((child) => child.active && child.parentId === category.id).map(renderCategory)}</section>)}</div></fieldset>
      {canManageImages && <AdminMediaPicker label={m.coverImage} media={media} value={imagePath} onChange={setImagePath} onUploaded={(uploaded) => setMedia((items) => [uploaded, ...items.filter((item) => item.path !== uploaded.path)])} canUpload={canUploadMedia} m={m} allowNone />}
      <TranslationFields locale="en" value={en} set={setEn} m={m} required />
      <label className="checkbox-field"><input type="checkbox" checked={includeFr} onChange={(e) => setIncludeFr(e.target.checked)} /><span>{m.addFrenchTranslation}</span></label>
      {includeFr && <TranslationFields locale="fr" value={fr} set={setFr} m={m} required />}
      <FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} />
    </form>
    {showForm && recordLoading && <p className="admin-loading-inline" role="status">{m.loading}</p>}
    {showForm && recordError && <p className="form-status" role="alert">{recordError}</p>}
    {showForm && formRecord === "new" && <p className="form-hint admin-product-next-step">{m.saveProductBeforeVariants}</p>}
    {showForm && id && canManage && <section className="admin-product-related-section"><VariantManager key={id} locale={locale} products={managedProducts} fixedProductId={id} busy={busy} m={m} submit={submit} /></section>}
    {showForm && id && canManageImages && <details className="admin-product-images-disclosure"><summary>{m.productImages}</summary><ProductImageManager key={id} productId={id} locale={locale} canUploadMedia={canUploadMedia} m={m} /></details>}
  </section>;
}

function ProductImageManager({ productId, locale, canUploadMedia, m }: { productId: string; locale: Locale; canUploadMedia: boolean; m: Copy }) {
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
    setImages(recordList(imageResult));
    setMedia(recordList(mediaResult));
  }, [productId, request]);

  useEffect(() => { void refresh().catch((reason) => setError(reason instanceof Error ? reason.message : m.requestFailed)); }, [m.requestFailed, refresh]);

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
      await refresh(); choose(""); setNotice(m.adminSaved);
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

  return <section className="admin-card admin-product-images"><header><div><h3>{m.productImages}</h3><p>{m.productImagesNote}</p></div></header>
    {error && <p role="alert" className="form-status">{error}</p>}{notice && <p role="status" className="form-success">{notice}</p>}
    <div className="admin-record-list">{images.map((image) => <article className="admin-record" key={image.id}><img src={`${apiBase}${image.path}`} alt={image.translations[locale]?.altText ?? image.translations.en?.altText ?? ""} width="76" height="76" loading="lazy" /><strong>{image.translations[locale]?.altText ?? image.translations.en?.altText}</strong><span>{image.cover ? m.coverImage : `${m.position}: ${image.position}`}</span><button type="button" className="admin-table-action" aria-pressed={selectedId === image.id} onClick={() => choose(image.id)}>{m.edit}</button></article>)}</div>
    <form className="admin-form" onSubmit={(event) => void save(event)}><h4>{selectedId ? m.editProductImage : m.addProductImage}</h4>
      <AdminMediaPicker label={m.productImageFile} media={media} value={path} onChange={setPath} onUploaded={(item) => setMedia((items) => [item, ...items.filter((row) => row.path !== item.path)])} canUpload={canUploadMedia} m={m} />
      <div className="form-grid"><label className="field-label"><span>{m.position}</span><input required type="number" min="0" step="1" value={position} onChange={(event) => setPosition(event.target.value)} /></label><Toggle label={m.coverImage} checked={cover} set={setCover} /></div>
      <label className="field-label"><span>{m.altTextEnglish}</span><input required maxLength={250} value={altEn} onChange={(event) => setAltEn(event.target.value)} /></label>
      <Toggle label={m.addFrenchTranslation} checked={includeFr} set={setIncludeFr} />{includeFr && <label className="field-label"><span>{m.altTextFrench}</span><input required maxLength={250} value={altFr} onChange={(event) => setAltFr(event.target.value)} /></label>}
      <label className="field-label"><span>{m.imageAttribution}</span><input maxLength={255} value={attribution} onChange={(event) => setAttribution(event.target.value)} /></label>
      <label className="field-label"><span>{m.imageSourceUrl}</span><input type="url" maxLength={500} value={sourceUrl} onChange={(event) => setSourceUrl(event.target.value)} /></label>
      <label className="field-label"><span>{m.imageLicense}</span><input maxLength={80} value={license} onChange={(event) => setLicense(event.target.value)} /></label>
      <label className="field-label"><span>{m.imageLicenseUrl}</span><input type="url" maxLength={500} value={licenseUrl} onChange={(event) => setLicenseUrl(event.target.value)} /></label>
      <FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(selectedId)} />{selectedId && <button type="button" className="text-button" disabled={busy} onClick={() => void remove()}>{m.delete}</button>}
    </form>
  </section>;
}

function CategoryManager({ locale, categories, canUploadMedia, busy, m, submit, ...listProps }: ManagerProps & { categories: Category[]; canUploadMedia: boolean }) {
  const { request } = useSession();
  const [id, setId] = useState("");
  const [media, setMedia] = useState<Media[]>([]);
  const [slug, setSlug] = useState(""); const [imagePath, setImagePath] = useState(""); const [parentId, setParentId] = useState(""); const [active, setActive] = useState(true); const [en, setEn] = useState<Translation>(emptyTranslation); const [fr, setFr] = useState<Translation>(emptyTranslation); const [includeFr, setIncludeFr] = useState(false);
  useEffect(() => { let current = true; void request<Media[] | { items: Media[] }>("/api/v1/admin/media", {}, { requiresAuth: true }).then((result) => { if (current) setMedia(recordList(result)); }).catch(() => { if (current) setMedia([]); }); return () => { current = false; }; }, [request]);
  function choose(value: string) { setId(value); const row = categories.find((category) => category.id === value); setSlug(row?.slug ?? ""); setImagePath(row?.imagePath ?? ""); setParentId(row?.parentId ?? ""); setActive(row?.active ?? true); setEn(row?.translations.en ?? emptyTranslation); setFr(row?.translations.fr ?? emptyTranslation); setIncludeFr(Boolean(row?.translations.fr)); }
  function save(event: FormEvent) { event.preventDefault(); const translations: Record<string, Translation> = { en }; if (includeFr) translations.fr = fr; const data = { slug, imagePath: imagePath || null, active, parentId: parentId || null, translations }; void submit(id ? `/api/v1/admin/categories/${encodeURIComponent(id)}` : "/api/v1/admin/categories", id ? "PUT" : "POST", data, m.adminSaved, () => choose("")); }
  return <section className="admin-section"><AdminSectionHeader title={m.adminCategories} note={m.categoryAdminNote} m={m} />
    <AdminTable headers={[m.adminCategories, m.adminStatus, m.edit]} emptyLabel={m.noAdminRecords} rows={categories.map((row) => { const image = row.imagePath ? resolveProductImage(row.imagePath) : null; return { id: row.id, label: row.translations[locale]?.name ?? row.translations.en?.name ?? row.slug, visualLabel: <span className="admin-product-thumb">{image ? <img src={image} alt="" loading="lazy" /> : <span aria-hidden="true">—</span>}</span>, cells: [row.active ? m.active : m.inactive, m.edit], selected: id === row.id, onSelect: () => choose(row.id) }; })} /><LoadMoreButton resource="categories" props={{ ...listProps, m }} />
    <form className="admin-form" onSubmit={save}><h3>{id ? m.editCategory : m.createCategory}</h3><label className="field-label"><span>{m.slug}</span><input required maxLength={180} pattern="[a-z0-9]+(?:-[a-z0-9]+)*" value={slug} onChange={(e) => setSlug(e.target.value)} /></label>
      <AdminMediaPicker label={m.categoryImage} media={media} value={imagePath} onChange={setImagePath} onUploaded={(item) => setMedia((items) => [item, ...items.filter((row) => row.path !== item.path)])} canUpload={canUploadMedia} m={m} allowNone noneLabel={m.noCategoryImage} />
      <small className="form-hint">{m.categoryImageHint}</small>
      <label className="field-label"><span>{m.parentCategory}</span><select value={parentId} onChange={(e) => setParentId(e.target.value)}><option value="">{m.noParent}</option>{categories.filter((row) => row.id !== id).map((row) => <option value={row.id} key={row.id}>{row.translations[locale]?.name ?? row.translations.en?.name ?? row.slug}</option>)}</select></label>
      <Toggle label={m.active} checked={active} set={setActive} /><TranslationFields locale="en" value={en} set={setEn} m={m} required />
      <label className="checkbox-field"><input type="checkbox" checked={includeFr} onChange={(e) => setIncludeFr(e.target.checked)} /><span>{m.addFrenchTranslation}</span></label>{includeFr && <TranslationFields locale="fr" value={fr} set={setFr} m={m} required />}
      <FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} />
    </form>
  </section>;
}

function VariantManager({ locale, products, fixedProductId, busy, m, submit }: Pick<ManagerProps, "locale" | "busy" | "m" | "submit"> & { products: Product[]; fixedProductId: string }) {
  type OptionRow = { id: string; name: string; value: string };
  const productId = fixedProductId;
  const product = products.find((row) => row.id === productId);
  const [id, setId] = useState("");
  const [sku, setSku] = useState("");
  const [options, setOptions] = useState<OptionRow[]>([]);
  const [optionsError, setOptionsError] = useState("");
  const [price, setPrice] = useState("");
  const [currency, setCurrency] = useState("");
  const [active, setActive] = useState(true);
  const [allowBackorder, setAllowBackorder] = useState(false);

  function currencyDigits(code: string): number { return currencyDecimals(locale, code); }
  function money(amountMinor: number, code: string): string {
    const digits = currencyDigits(code);
    return new Intl.NumberFormat(locale, { style: "currency", currency: code }).format(amountMinor / (10 ** digits));
  }
  function optionKey(value: string): string {
    return value.normalize("NFKD").replace(/[\u0300-\u036f]/g, "").trim().toLowerCase().replace(/[^a-z0-9]+/g, "_").replace(/^_+|_+$/g, "").slice(0, 40);
  }
  function optionLabel(key: string): string {
    return key.replace(/[_-]+/g, " ").replace(/\b\w/g, (letter) => letter.toUpperCase());
  }
  function choose(value: string) {
    setId(value);
    const variant = product?.variants.find((row) => row.id === value);
    setSku(variant?.sku ?? "");
    setOptions(variant ? Object.entries(variant.options).map(([name, optionValue]) => ({ id: crypto.randomUUID(), name: optionLabel(name), value: optionValue === null ? "" : String(optionValue) })) : []);
    const digits = variant ? currencyDigits(variant.price.currency) : 2;
    setPrice(variant ? (variant.price.amountMinor / (10 ** digits)).toFixed(digits) : "");
    setCurrency(variant?.price.currency ?? "");
    setActive(variant?.active ?? true);
    setAllowBackorder(variant?.allowBackorder ?? false);
    setOptionsError("");
  }
  function save(event: FormEvent) {
    event.preventDefault();
    const optionValues: Record<string, string | null> = {};
    for (const option of options) {
      if (!option.name.trim() && !option.value.trim()) continue;
      const key = optionKey(option.name);
      if (!key || !option.value.trim() || Object.hasOwn(optionValues, key)) {
        setOptionsError(m.variantInputError);
        return;
      }
      optionValues[key] = option.value.trim();
    }
    const normalizedCurrency = currency.trim().toUpperCase();
    const amount = Number(price);
    if (!Number.isFinite(amount) || amount < 0 || !/^[A-Z]{3}$/.test(normalizedCurrency)) {
      setOptionsError(m.variantInputError);
      return;
    }
    const priceMinor = Math.round(amount * (10 ** currencyDigits(normalizedCurrency)));
    const data = { sku: id ? sku : `EB-${crypto.randomUUID()}`, options: optionValues, priceMinor, currency: normalizedCurrency, active, allowBackorder };
    setOptionsError("");
    void submit(id ? `/api/v1/admin/variants/${encodeURIComponent(id)}` : `/api/v1/admin/products/${encodeURIComponent(productId)}/variants`, id ? "PUT" : "POST", data, m.adminSaved, () => choose(""));
  }

  return <section className="admin-section admin-product-variant-section">
    <header><div><h3>{m.adminVariants}</h3><p>{m.variantAdminNote}</p></div><button type="button" className="text-button" onClick={() => choose("")}>{m.createVariant}</button></header>
    {product && <>
      <div className="admin-record-list">{product.variants.map((row) => <button className="admin-record" type="button" key={row.id} onClick={() => choose(row.id)} aria-pressed={id === row.id}>
        <strong>{Object.entries(row.options).map(([key, value]) => `${optionLabel(key)}: ${value ?? ""}`).filter(Boolean).join(" · ") || m.defaultVariantName}</strong>
        <span>{money(row.price.amountMinor, row.price.currency)}</span><span>{row.active ? m.active : m.inactive}</span>
      </button>)}</div>
      <form className="admin-form" onSubmit={save}>
        <h3>{id ? m.editVariant : m.createVariant}</h3>
        <p className="form-hint">{m.variantOptionsHint}</p>
        {options.map((option) => <div className="admin-variant-option-row" key={option.id}>
          <label className="field-label"><span>{m.variantOptionName}</span><input maxLength={40} value={option.name} onChange={(event) => setOptions((rows) => rows.map((row) => row.id === option.id ? { ...row, name: event.target.value } : row))} /></label>
          <label className="field-label"><span>{m.variantOptionValue}</span><input maxLength={120} value={option.value} onChange={(event) => setOptions((rows) => rows.map((row) => row.id === option.id ? { ...row, value: event.target.value } : row))} /></label>
          <button type="button" className="text-button" onClick={() => setOptions((rows) => rows.filter((row) => row.id !== option.id))}>{m.delete}</button>
        </div>)}
        <button type="button" className="text-button" disabled={options.length >= 20} onClick={() => setOptions((rows) => rows.length >= 20 ? rows : [...rows, { id: crypto.randomUUID(), name: "", value: "" }])}>{m.addVariantOption}</button>
        {optionsError && <p role="alert" className="form-status">{optionsError}</p>}
        <div className="form-grid">
          <label className="field-label"><span>{m.priceAmount}</span><input required type="number" min="0" step={1 / (10 ** currencyDecimals(locale, currency))} value={price} onChange={(event) => setPrice(event.target.value)} /><small className="form-hint">{m.priceAmountHint}</small></label>
          <label className="field-label"><span>{m.currency}</span><input required minLength={3} maxLength={3} pattern="[A-Za-z]{3}" placeholder="XOF" value={currency} onChange={(event) => setCurrency(event.target.value.toUpperCase())} /></label>
        </div>
        <Toggle label={m.allowBackorder} checked={allowBackorder} set={setAllowBackorder} />
        <Toggle label={m.active} checked={active} set={setActive} />
        <FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} />
      </form>
    </>}
  </section>;
}

function InventoryManager({ locale, products, busy, m, submit, ...listProps }: ManagerProps & { products: Product[] }) {
  const adjustmentDialogRef = useRef<HTMLDialogElement>(null);
  const variants = useMemo(() => products.flatMap((product) => product.variants.map((variant) => ({ ...variant, productName: product.translations[locale]?.name ?? product.translations.en?.name ?? product.slug }))), [locale, products]);
  const [id, setId] = useState(""); const selected = variants.find((row) => row.id === id); const [quantity, setQuantity] = useState(""); const [direction, setDirection] = useState<"add" | "remove">("add"); const [reason, setReason] = useState("restock"); const [reference, setReference] = useState(""); const [search, setSearch] = useState(""); const [filter, setFilter] = useState<"all" | "available" | "out">("all");
  const availableCount = variants.filter((row) => (row.inventory?.available ?? 0) > 0).length;
  const outOfStockCount = variants.length - availableCount;
  const visibleVariants = variants.filter((row) => {
    const available = row.inventory?.available ?? 0;
    const matchesFilter = filter === "all" || (filter === "available" ? available > 0 : available === 0);
    const label = `${row.productName} ${formatVariantLabel(row, m)}`.toLocaleLowerCase(locale);
    return matchesFilter && label.includes(search.trim().toLocaleLowerCase(locale));
  });
  const quantityValue = Number(quantity);
  const currentAvailable = selected?.inventory?.available ?? 0;
  const afterQuantity = currentAvailable + (direction === "add" ? quantityValue : -quantityValue);
  useEffect(() => {
    const dialog = adjustmentDialogRef.current;
    if (selected && dialog && !dialog.open) dialog.showModal();
    else if (!selected && dialog?.open) dialog.close();
  }, [selected]);
  function chooseVariant(variantId: string) { setId(variantId); setQuantity(""); setReference(""); setDirection("add"); setReason("restock"); }
  function save(event: FormEvent) { event.preventDefault(); const signedQuantity = direction === "add" ? quantityValue : -quantityValue; void submit(`/api/v1/admin/variants/${encodeURIComponent(id)}/inventory-adjustments`, "POST", { quantityDelta: signedQuantity, reason, reference: reference || null }, m.adminSaved, () => { setQuantity(""); setId(""); }); }
  return <section className="admin-section admin-inventory-section">
    <header className="admin-section-heading"><div><h2>{m.adminInventory}</h2><p>{m.inventoryAdminNote}</p></div></header>
    <div className="admin-inventory-summary" aria-label={m.adminInventory}>
      <div><span>{m.stockFilterAll}</span><strong>{variants.length}</strong></div>
      <div><span>{m.stockFilterAvailable}</span><strong>{availableCount}</strong></div>
      <div><span>{m.stockFilterOut}</span><strong>{outOfStockCount}</strong></div>
    </div>
    <div className="admin-inventory-toolbar">
      <label className="field-label"><span>{m.adminSearch}</span><input type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder={m.stockSearchPlaceholder} /></label>
      <div className="admin-inventory-filters" role="group" aria-label={m.filterAvailability}>
        <button type="button" aria-pressed={filter === "all"} onClick={() => setFilter("all")}>{m.stockFilterAll}</button>
        <button type="button" aria-pressed={filter === "available"} onClick={() => setFilter("available")}>{m.stockFilterAvailable}</button>
        <button type="button" aria-pressed={filter === "out"} onClick={() => setFilter("out")}>{m.stockFilterOut}</button>
      </div>
    </div>
    <LoadMoreButton resource="products" props={{ ...listProps, m }} />
    {selected && <dialog ref={adjustmentDialogRef} className="admin-inventory-adjustment" aria-labelledby="inventory-adjustment-title" onCancel={(event) => { event.preventDefault(); setId(""); }}>
      <div className="admin-inventory-adjustment-heading"><div><h3 id="inventory-adjustment-title">{m.stockAdjustmentTitle}</h3><p>{selected.productName} · {formatVariantLabel(selected, m)}</p><small>{m.stockBefore}: <strong>{currentAvailable}</strong>{selected.inventory?.reserved ? ` · ${m.stockReservedShort}: ${selected.inventory.reserved}` : ""}</small></div><button type="button" className="text-button" onClick={() => setId("")}>{m.stockCloseAdjustment}</button></div>
      <p className="form-hint">{m.stockAdjustmentHint}</p>
      <form className="admin-form inventory-adjustment-form" onSubmit={save}>
        <label className="field-label"><span>{m.adminAction}</span><select value={direction} onChange={(event) => { const next = event.target.value as "add" | "remove"; setDirection(next); setReason(next === "add" ? "restock" : "correction"); }}><option value="add">{m.stockAdd}</option><option value="remove">{m.stockRemove}</option></select></label>
        <label className="field-label"><span>{m.stockQuantity}</span><input autoFocus required type="number" min="1" max={direction === "remove" ? currentAvailable : 1000000} step="1" value={quantity} onChange={(event) => setQuantity(event.target.value)} /></label>
        <label className="field-label"><span>{m.reason}</span><select value={reason} onChange={(event) => setReason(event.target.value)}><option value="restock">{m.restock}</option><option value="correction">{m.correction}</option><option value="damage">{m.damage}</option><option value="return">{m.returnReason}</option></select></label>
        {quantityValue > 0 && <p className="admin-inventory-preview" role="status">{m.stockAfter}: <strong>{afterQuantity}</strong></p>}
        <label className="field-label"><span>{m.reference}</span><input maxLength={190} value={reference} onChange={(event) => setReference(event.target.value)} /></label>
        <button className="button button-primary" disabled={busy || !quantity || quantityValue < 1 || afterQuantity < 0}>{busy ? m.loading : m.applyAdjustment}</button>
      </form>
    </dialog>}
    <p className="admin-inventory-count" role="status">{visibleVariants.length} {m.stockShownCount}</p>
    <div className="admin-table-card"><div className="admin-table-scroll"><table className="admin-table"><caption className="visually-hidden">{m.adminInventory}</caption><thead><tr><th scope="col">{m.product}</th><th scope="col">{m.stockVariant}</th><th scope="col">{m.available}</th><th scope="col">{m.reserved}</th><th scope="col">{m.adminAction}</th></tr></thead><tbody>
      {visibleVariants.length ? visibleVariants.map((row) => <tr key={row.id} aria-selected={id === row.id || undefined}><th scope="row">{row.productName}</th><td>{formatVariantLabel(row, m)}</td><td><strong className={(row.inventory?.available ?? 0) > 0 ? "admin-stock-positive" : "admin-stock-zero"}>{row.inventory?.available ?? 0}</strong></td><td>{row.inventory?.reserved ?? 0}</td><td><button type="button" className="admin-table-action" aria-pressed={id === row.id} onClick={() => chooseVariant(row.id)}>{m.stockAdjust}</button></td></tr>) : <tr><td className="admin-table-empty" colSpan={5}>{m.stockNoResults}</td></tr>}
    </tbody></table></div></div>
  </section>;
}

type MarketRecord = { id: string; countryCode: string; countryName: string; currency: string; active: boolean };
type MarketPriceRecord = { variantId: string; productId: string; sku: string; barcode: string | null; productSlug: string; amountMinor: number; currency: string };
type MarketOptions = { countries: { code: string; name: string }[]; currencies: { code: string; name: string }[] };

function MarketManager({ locale, products, busy, m, submit }: ManagerProps & { products: Product[] }) {
  const { request } = useSession();
  const router = useRouter();
  const [markets, setMarkets] = useState<MarketRecord[]>([]);
  const [options, setOptions] = useState<MarketOptions>({ countries: [], currencies: [] });
  const [selected, setSelected] = useState("");
  const [countryCode, setCountryCode] = useState("");
  const [currency, setCurrency] = useState("");
  const [active, setActive] = useState(true);
  const [variantId, setVariantId] = useState("");
  const [amount, setAmount] = useState("");
  const [prices, setPrices] = useState<MarketPriceRecord[]>([]);
  const [loadingPrices, setLoadingPrices] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  const loadMarkets = useCallback(async () => {
    try {
      const [configured, available] = await Promise.all([
        request<MarketRecord[] | { items: MarketRecord[] }>("/api/v1/admin/markets", {}, { requiresAuth: true }),
        request<MarketOptions>("/api/v1/admin/markets/options", {}, { requiresAuth: true }),
      ]);
      setMarkets(recordList(configured)); setOptions(available);
    }
    catch (reason) { setError(reason instanceof Error ? reason.message : m.requestFailed); }
  }, [m.requestFailed, request]);

  useEffect(() => { void loadMarkets(); }, [loadMarkets]);
  useEffect(() => {
    if (!selected) { setPrices([]); return; }
    let cancelled = false;
    setLoadingPrices(true);
    void request<MarketPriceRecord[]>(`/api/v1/admin/markets/${encodeURIComponent(selected)}/prices`, {}, { requiresAuth: true })
      .then((rows) => { if (!cancelled) setPrices(recordList(rows)); })
      .catch((reason) => { if (!cancelled) setError(reason instanceof Error ? reason.message : m.requestFailed); })
      .finally(() => { if (!cancelled) setLoadingPrices(false); });
    return () => { cancelled = true; };
  }, [m.requestFailed, request, selected]);

  function chooseMarket(id: string) {
    setSelected(id);
    const market = markets.find((row) => row.id === id);
    setCountryCode(market?.countryCode ?? ""); setCurrency(market?.currency ?? ""); setActive(market?.active ?? true);
  }

  function saveMarket(event: FormEvent) {
    event.preventDefault(); setError(""); setNotice("");
    const path = selected ? `/api/v1/admin/markets/${encodeURIComponent(selected)}` : "/api/v1/admin/markets";
    void submit(path, selected ? "PUT" : "POST", { countryCode: countryCode.toUpperCase(), currency: currency.toUpperCase(), active }, m.adminSaved, () => { setSelected(""); void loadMarkets(); router.refresh(); });
  }

  async function savePrice(event: FormEvent) {
    event.preventDefault(); if (!selected || !variantId) return;
    setError(""); setNotice("");
    try {
      const selectedCurrency = markets.find((market) => market.id === selected)?.currency ?? "";
      const digits = new Intl.NumberFormat(locale, { style: "currency", currency: selectedCurrency }).resolvedOptions().maximumFractionDigits ?? 2;
      const amountMinor = Math.round(Number(amount) * (10 ** digits));
      const result = await request<MarketPriceRecord>(`/api/v1/admin/markets/${encodeURIComponent(selected)}/variants/${encodeURIComponent(variantId)}/price`, { method: "PUT", body: JSON.stringify({ amountMinor }) }, { requiresAuth: true });
      const variant = products.flatMap((product) => product.variants).find((row) => row.id === variantId);
      const product = products.find((row) => row.variants.some((item) => item.id === variantId));
      setPrices((rows) => [...rows.filter((row) => row.variantId !== variantId), { ...result, sku: variant?.sku ?? variantId, productId: product?.id ?? "", productSlug: product?.slug ?? "", barcode: null }]);
      setNotice(m.adminSaved);
      setAmount("");
    } catch (reason) { setError(reason instanceof Error ? reason.message : m.requestFailed); }
  }

  async function removePrice(id: string) {
    if (!selected) return;
    setError("");
    try { await request(`/api/v1/admin/markets/${encodeURIComponent(selected)}/variants/${encodeURIComponent(id)}/price`, { method: "DELETE" }, { requiresAuth: true }); setPrices((rows) => rows.filter((row) => row.variantId !== id)); }
    catch (reason) { setError(reason instanceof Error ? reason.message : m.requestFailed); }
  }

  const variants = products.flatMap((product) => product.variants.map((variant) => ({ variant, product })));
  return <section className="admin-section">
    <header><div><h2>{m.adminMarkets}</h2><p>{m.marketAdminNote}</p></div></header>
    {error && <p role="alert" className="form-status">{error}</p>}{notice && <p role="status" className="form-success">{notice}</p>}
    <AdminTable headers={[m.countryCodeLabel, m.currency, m.adminStatus, m.edit]} emptyLabel={m.noAdminRecords} rows={markets.map((market) => ({ id: market.id, label: market.countryName, cells: [market.countryCode, market.currency, market.active ? m.active : m.inactive, m.edit], selected: selected === market.id, onSelect: () => chooseMarket(market.id) }))} />
    <form className="admin-form" onSubmit={saveMarket}><h3>{selected ? (locale === "fr" ? "Modifier le marché" : "Edit market") : (locale === "fr" ? "Créer un marché" : "Create market")}</h3>
      <div className="form-grid"><label className="field-label"><span>{m.countryCodeLabel}</span><select required value={countryCode} onChange={(event) => setCountryCode(event.target.value)}><option value="">{locale === "fr" ? "Choisir un pays" : "Select a country"}</option>{options.countries.map((country) => <option key={country.code} value={country.code}>{country.name} ({country.code})</option>)}</select></label><label className="field-label"><span>{m.currency}</span><select required value={currency} onChange={(event) => setCurrency(event.target.value)}><option value="">{locale === "fr" ? "Choisir une devise" : "Select a currency"}</option>{options.currencies.map((item) => <option key={item.code} value={item.code}>{item.name} ({item.code})</option>)}</select></label></div>
      <Toggle label={m.active} checked={active} set={setActive} /><FormActions busy={busy} m={m} reset={() => chooseMarket("")} editing={Boolean(selected)} />
    </form>
    {selected && <><div className="admin-record-list"><h3>{locale === "fr" ? "Tarifs enregistrés" : "Configured prices"}</h3>{loadingPrices ? <p>{m.loading}</p> : prices.length ? prices.map((price) => { const selectedVariant = variants.find(({ variant }) => variant.id === price.variantId); const digits = new Intl.NumberFormat(locale, { style: "currency", currency: price.currency }).resolvedOptions().maximumFractionDigits ?? 2; return <div className="admin-record-row" key={price.variantId}><strong>{selectedVariant ? `${selectedVariant.product.translations[locale]?.name ?? selectedVariant.product.translations.en?.name ?? selectedVariant.product.slug} · ${formatVariantLabel(selectedVariant.variant, m)}` : price.productSlug}</strong><span>{new Intl.NumberFormat(locale, { style: "currency", currency: price.currency }).format(price.amountMinor / (10 ** digits))}</span><button type="button" className="text-button" onClick={() => void removePrice(price.variantId)}>{m.remove}</button></div>; }) : <p>{m.noMarketPrices}</p>}</div>
      <form className="admin-form" onSubmit={savePrice}><h3>{locale === "fr" ? "Définir un tarif par pays" : "Set a price for this country"}</h3><label className="field-label"><span>{m.variant}</span><select required value={variantId} onChange={(event) => setVariantId(event.target.value)}><option value="">{m.selectVariant}</option>{variants.map(({ variant, product }) => <option key={variant.id} value={variant.id}>{product.translations[locale]?.name ?? product.translations.en?.name ?? product.slug} · {formatVariantLabel(variant, m)}</option>)}</select></label><label className="field-label"><span>{m.priceAmount} ({markets.find((market) => market.id === selected)?.currency})</span><input required type="number" min={0} step="any" value={amount} onChange={(event) => setAmount(event.target.value)} /><small className="form-hint">{m.priceAmountHint}</small></label><button className="button button-primary" type="submit">{m.saveChanges}</button></form></>}
  </section>;
}

function RoleManager({ roles, permissions, canManage, busy, m, submit, ...listProps }: ManagerProps & { roles: Role[]; permissions: Permission[]; canManage: boolean }) {
  const [id, setId] = useState(""); const [name, setName] = useState(""); const [active, setActive] = useState(true); const [permissionIds, setPermissionIds] = useState<string[]>([]);
  function choose(value: string) { setId(value); const row = roles.find((item) => item.id === value); setName(row?.name ?? ""); setActive(row?.active ?? true); setPermissionIds(row?.permissions.map((permission) => permission.id) ?? []); }
  function save(event: FormEvent) { event.preventDefault(); const normalizedName = name.normalize("NFKD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 60) || "role"; const data = id ? { name, active, permissionIds } : { code: `custom-${normalizedName}-${crypto.randomUUID().slice(0, 8)}`, name, permissionIds }; void submit(id ? `/api/v1/admin/roles/${encodeURIComponent(id)}` : "/api/v1/admin/roles", id ? "PUT" : "POST", data, m.adminSaved, () => choose("")); }
  return <section className="admin-section"><AdminSectionHeader title={m.adminRoles} note={m.roleAdminNote} m={m} canCreate={canManage} formResource="roles" /><AdminTable formResource="roles" headers={[m.roleName, m.adminStatus, ...(canManage ? [m.edit] : [])]} emptyLabel={m.noAdminRecords} rows={roles.map((row) => ({ id: row.id, label: row.name, cells: [row.active ? m.active : m.inactive, ...(canManage ? [m.edit] : [])], selected: canManage && id === row.id, onSelect: canManage ? () => choose(row.id) : undefined }))} /><LoadMoreButton resource="roles" props={{ ...listProps, m }} />
    {canManage && <form className="admin-form admin-form-complex" onSubmit={save}><AdminFormTitle title={id ? m.editRole : m.createRole} m={m} /><label className="field-label"><span>{m.roleName}</span><input required maxLength={120} value={name} onChange={(e) => setName(e.target.value)} /></label>{id && <Toggle label={m.active} checked={active} set={setActive} />}
      <fieldset className="permission-picker"><legend>{m.choosePermissions}</legend>{permissions.filter((permission) => permission.active).map((permission) => <label className="checkbox-field" key={permission.id}><input type="checkbox" checked={permissionIds.includes(permission.id)} onChange={(e) => setPermissionIds(e.target.checked ? [...permissionIds, permission.id] : permissionIds.filter((value) => value !== permission.id))} /><span>{permission.label}</span></label>)}{permissions.length === 0 && <p>{m.noPermissions}</p>}</fieldset>
      <FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} /></form>}
  </section>;
}

function PermissionManager({ permissions, canManage, busy, m, submit, ...listProps }: ManagerProps & { permissions: Permission[]; canManage: boolean }) {
  const [id, setId] = useState(""); const permission = permissions.find((row) => row.id === id); const [module, setModule] = useState(""); const [action, setAction] = useState(""); const [label, setLabel] = useState(""); const [active, setActive] = useState(true);
  function choose(value: string) { setId(value); const row = permissions.find((item) => item.id === value); setModule(row?.module ?? ""); setAction(row?.action ?? ""); setLabel(row?.label ?? ""); setActive(row?.active ?? true); }
  function save(event: FormEvent) { event.preventDefault(); const data = id ? { label, active } : { module, action, label }; void submit(id ? `/api/v1/admin/permissions/${encodeURIComponent(id)}` : "/api/v1/admin/permissions", id ? "PUT" : "POST", data, m.adminSaved, () => choose("")); }
  return <section className="admin-section"><AdminSectionHeader title={m.adminPermissions} note={m.permissionAdminNote} m={m} canCreate={canManage} formResource="permissions" /><AdminTable formResource="permissions" headers={[m.label, m.adminPermissions, m.adminStatus, ...(canManage ? [m.edit] : [])]} emptyLabel={m.noAdminRecords} rows={permissions.map((row) => ({ id: row.id, label: row.label, cells: [row.code, row.active ? m.active : m.inactive, ...(canManage ? [m.edit] : [])], selected: canManage && id === row.id, onSelect: canManage ? () => choose(row.id) : undefined }))} /><LoadMoreButton resource="permissions" props={{ ...listProps, m }} />
    {canManage && <form className="admin-form admin-form-complex" onSubmit={save}><AdminFormTitle title={id ? m.editPermission : m.createPermission} m={m} />{!id && <div className="form-grid"><label className="field-label"><span>{m.module}</span><input required maxLength={80} pattern="[a-z][a-z0-9_-]*" value={module} onChange={(e) => setModule(e.target.value)} /></label><label className="field-label"><span>{m.action}</span><input required maxLength={80} pattern="[a-z][a-z0-9_-]*" value={action} onChange={(e) => setAction(e.target.value)} /></label></div>}<label className="field-label"><span>{m.label}</span><input required maxLength={160} value={label} onChange={(e) => setLabel(e.target.value)} /></label>{id && <Toggle label={m.active} checked={active} set={setActive} />}<FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} /></form>}
  </section>;
}

function TeamMembersManager({ members, canManage, m, listProps }: { members: TeamMember[]; canManage: boolean; m: Copy; listProps: Pick<ManagerProps, "hasMore" | "loadingMore" | "loadMore"> }) {
  return <section className="admin-section admin-team-members">
    <AdminSectionHeader title={m.teamMembers} note={m.teamAdminNote} m={m} canCreate={canManage} createLabel={m.addTeamMember} formResource="users" />
    <AdminTable formResource="users" headers={[m.email, m.teamRoles, m.adminStatus, ...(canManage ? [m.edit] : [])]} emptyLabel={m.noTeamMembers} rows={members.map((member) => ({ id: member.id, label: member.email, cells: [member.roles.map((role) => role.name).join(", ") || "—", member.active ? m.active : m.inactive, ...(canManage ? [m.edit] : [])], selected: false, onSelect: canManage ? () => undefined : undefined }))} />
    <LoadMoreButton resource="team" props={{ ...listProps, m }} />
  </section>;
}

function UserRoleManager({ roles, initialMember, memberId, busy, m, submit }: ManagerProps & { roles: Role[]; initialMember: TeamMember | null; memberId: string | null }) {
  const { request } = useSession();
  const [email, setEmail] = useState(initialMember?.email ?? ""); const [accountId, setAccountId] = useState(initialMember?.id ?? ""); const [roleIds, setRoleIds] = useState<string[]>(initialMember?.roles.filter((role) => role.active).map((role) => role.id) ?? []);
  const [lookupBusy, setLookupBusy] = useState(false); const [lookupError, setLookupError] = useState(""); const [accountLoaded, setAccountLoaded] = useState(false);
  useEffect(() => {
    let current = true;
    const applyMember = (member: TeamMember) => { if (!current) return; setEmail(member.email); setAccountId(member.id); setRoleIds(member.roles.filter((role) => role.active).map((role) => role.id)); setAccountLoaded(true); setLookupError(""); };
    if (initialMember) applyMember(initialMember);
    else if (memberId) void request<TeamMember>(`/api/v1/admin/users/${encodeURIComponent(memberId)}`, {}, { requiresAuth: true }).then(applyMember).catch((reason) => { if (current) setLookupError(reason instanceof Error ? reason.message : m.requestFailed); });
    return () => { current = false; };
  }, [initialMember, memberId, m.requestFailed, request]);
  async function lookupAccount() {
    setLookupBusy(true); setLookupError(""); setAccountLoaded(false); setAccountId(""); setRoleIds([]);
    try {
      const account = await request<{ id: string; email: string; roles: string[] }>(`/api/v1/admin/users/lookup?email=${encodeURIComponent(email.trim())}`, {}, { requiresAuth: true });
      setAccountId(account.id); setRoleIds(account.roles.filter((roleId) => roles.some((role) => role.id === roleId && role.active))); setAccountLoaded(true);
    } catch (reason) { setLookupError(reason instanceof Error ? reason.message : m.accountLookupFailed); }
    finally { setLookupBusy(false); }
  }
  function save(event: FormEvent) { event.preventDefault(); if (!accountId) return; void submit(`/api/v1/admin/users/${encodeURIComponent(accountId)}/roles`, "PUT", { roleIds }, m.adminSaved); }
  const activeRoles = roles.filter((role) => role.active);
  return <section className="admin-section admin-role-assignment">
    <header className="admin-section-heading"><div><h2>{memberId ? m.editTeamAccess : m.addTeamMember}</h2><p>{initialMember?.email ?? (memberId ? m.loading : m.teamAccountRequired)}</p></div></header>
    <form className="admin-form admin-form-complex admin-role-assignment-form" onSubmit={save}>
      {!memberId && <div className="admin-role-step"><span className="admin-role-step-number" aria-hidden="true">1</span><div className="admin-role-account-lookup"><label className="field-label"><span>{m.email}</span><input required type="email" maxLength={190} autoComplete="email" value={email} onChange={(e) => { setEmail(e.target.value); setAccountId(""); setAccountLoaded(false); setRoleIds([]); setLookupError(""); }} /></label><button className="button button-secondary" type="button" disabled={lookupBusy || !email.trim()} onClick={() => void lookupAccount()}>{lookupBusy ? m.loading : m.lookupAccount}</button>{lookupError && <p role="alert" className="form-status">{lookupError}</p>}{accountLoaded && <p role="status" className="form-success">{m.accountFound}</p>}</div></div>}
      <fieldset className="permission-picker admin-assignment-roles"><legend><span className="admin-role-step-number" aria-hidden="true">2</span>{m.assignRoles}</legend><p className="admin-role-picker-hint">{m.assignmentRoleHint}</p>
        {activeRoles.length ? <div className="admin-role-options">{activeRoles.map((role) => <label className="checkbox-field admin-role-option" key={role.id}><input type="checkbox" checked={roleIds.includes(role.id)} onChange={(e) => setRoleIds(e.target.checked ? [...roleIds, role.id] : roleIds.filter((value) => value !== role.id))} /><span><strong>{role.name}</strong></span></label>)}</div> : <p className="admin-role-empty">{m.noActiveRoles}</p>}
      </fieldset>
      <aside className="admin-role-warning" aria-label={m.rolesReplaceTitle}><strong>{m.rolesReplaceTitle}</strong><p>{m.rolesReplaceNote}</p></aside>
      <div className="inline-actions"><button className="button button-primary" type="submit" disabled={busy || !accountId || activeRoles.length === 0}>{busy ? m.loading : m.saveAssignment}</button></div>
    </form>
  </section>;
}

type AccessView = "members" | "roles" | "permissions";
function UserAccessManager({ locale, initialView, formRecord, teamMembers, roles, permissions, canAssignRoles, canReadRoles, canManageRoles, canReadPermissions, canManagePermissions, busy, m, submit, ...listProps }: ManagerProps & { initialView: AccessView; formRecord: string | null; teamMembers: TeamMember[]; roles: Role[]; permissions: Permission[]; canAssignRoles: boolean; canReadRoles: boolean; canManageRoles: boolean; canReadPermissions: boolean; canManagePermissions: boolean }) {
  const [selectedView, setSelectedView] = useState<AccessView>(initialView === "permissions" ? "roles" : initialView);
  useEffect(() => setSelectedView(initialView === "permissions" ? "roles" : initialView), [initialView]);
  const isAssignmentForm = formRecord !== null && (initialView === "members");
  const selectedMember = formRecord && formRecord !== "new" ? teamMembers.find((member) => member.id === formRecord) ?? null : null;
  const isPermissionsForm = formRecord !== null && initialView === "permissions";
  const views: { id: AccessView; label: string; visible: boolean }[] = [
    { id: "members", label: m.teamMembers, visible: canAssignRoles && canReadRoles },
    { id: "roles", label: m.accessRoles, visible: canReadRoles },
  ];
  const visibleViews = views.filter((view) => view.visible);
  const view = visibleViews.some((item) => item.id === selectedView) ? selectedView : visibleViews[0]?.id;
  const canViewAdvanced = canReadPermissions;
  return <div className="admin-access-workspace">{visibleViews.length > 1 && <nav className="admin-tabs" aria-label={m.adminGroupAccess}>{visibleViews.map((item) => <button key={item.id} type="button" aria-current={view === item.id ? "page" : undefined} onClick={() => setSelectedView(item.id)}>{item.label}</button>)}</nav>}
    {view === "members" && canAssignRoles && canReadRoles && <>
      {!isAssignmentForm && <TeamMembersManager members={teamMembers} canManage={canAssignRoles} m={m} listProps={{ hasMore: listProps.hasMore, loadingMore: listProps.loadingMore, loadMore: listProps.loadMore }} />}
      {isAssignmentForm && <UserRoleManager locale={locale} roles={roles} initialMember={selectedMember} memberId={formRecord && formRecord !== "new" ? formRecord : null} busy={busy} m={m} submit={submit} hasMore={listProps.hasMore} loadingMore={listProps.loadingMore} loadMore={listProps.loadMore} />}
    </>}
    {view === "roles" && canReadRoles && <>
      {!isPermissionsForm && <RoleManager locale={locale} roles={roles} permissions={permissions} canManage={canManageRoles && canReadPermissions} busy={busy} m={m} submit={submit} hasMore={listProps.hasMore} loadingMore={listProps.loadingMore} loadMore={listProps.loadMore} />}
    </>}
    {canViewAdvanced && <details className="admin-access-advanced" open={isPermissionsForm}><summary>{m.advancedPermissions}</summary><PermissionManager locale={locale} permissions={permissions} canManage={canManagePermissions} busy={busy} m={m} submit={submit} hasMore={listProps.hasMore} loadingMore={listProps.loadingMore} loadMore={listProps.loadMore} /></details>}
  </div>;
}

type ContentManagerProps = Pick<ManagerProps, "locale" | "busy" | "m" | "submit">;
function AdminMediaPicker({ label, media, value, onChange, onUploaded, m, allowNone = false, canUpload = false, noneLabel }: { label: string; media: Media[]; value: string; onChange: (path: string) => void; onUploaded: (item: Media) => void; m: Copy; allowNone?: boolean; canUpload?: boolean; noneLabel?: string }) {
  const { request } = useSession();
  const [open, setOpen] = useState(false);
  const triggerRef = useRef<HTMLButtonElement>(null);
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

  async function upload() {
    if (!file) return;
    if (file.size > 5 * 1024 * 1024) { setError(m.mediaTooLarge); return; }
    setBusy(true); setError("");
    const body = new FormData(); body.append("file", file);
    try {
      const uploaded = await request<Media>("/api/v1/admin/media", { method: "POST", body }, { requiresAuth: true });
      onUploaded(uploaded); onChange(uploaded.path); setFile(null); setView("library"); setOpen(false);
    } catch (reason) { setError(reason instanceof Error ? reason.message : m.requestFailed); }
    finally { setBusy(false); }
  }

  function choose(path: string) { onChange(path); setOpen(false); setError(""); }
  return <div className="admin-media-picker">
    <span className="admin-media-picker-label">{label}</span>
    <div className="admin-media-picker-selection">
      {selected ? <><img src={resolveProductImage(selected.path) ?? ""} alt="" /><span title={fileName(selected.path)}>{fileName(selected.path)}</span></> : <span className="admin-media-picker-placeholder">{noneLabel ?? m.noProductImage}</span>}
      <button ref={triggerRef} className="button button-secondary" type="button" onClick={() => { setOpen(true); setView("library"); }}>{m.selectMedia}</button>
      {value && allowNone && <button className="text-button" type="button" onClick={() => choose("")}>{noneLabel ?? m.noProductImage}</button>}
    </div>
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

function MediaManager({ media, m, refresh, onUploaded, reportError, uploadOnly }: { media: Media[]; m: Copy; refresh: () => Promise<void>; onUploaded: (item: Media) => void; reportError: (message: string) => void; uploadOnly: boolean }) {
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
        <button type="button" className="text-button admin-media-delete" disabled={busy} onClick={() => void remove(item)}>{m.delete}</button>
      </article>)}</div> : <div className="admin-media-empty"><p>{search ? m.noMediaSearch : m.noMedia}</p>{!search && <button type="button" className="button button-secondary" onClick={() => setView("upload")}>{m.mediaUploadTab}</button>}</div>}
    </> : <form className="admin-media-upload" onSubmit={(event) => void upload(event)}>
      <label className="admin-media-dropzone"><span className="admin-media-upload-icon" aria-hidden="true">＋</span><strong>{m.uploadImage}</strong><span>{selectedFile || m.mediaChooseFile}</span><input required name="file" type="file" accept="image/jpeg,image/png,image/webp" disabled={busy} onChange={(event) => setSelectedFile(event.currentTarget.files?.[0]?.name ?? "")} /></label>
      <p className="form-hint">{m.mediaFileLimit}</p>
      <div className="inline-actions"><button className="button button-primary" disabled={busy || !selectedFile}>{busy ? m.loading : m.uploadImage}</button></div>
    </form>}
  </section>;
}
function BannerManager({ banners, locale, canUploadMedia, busy, m, submit, refresh, reportError }: ContentManagerProps & { banners: Banner[]; canUploadMedia: boolean; refresh: () => Promise<void>; reportError: (message: string) => void }) {
  const { request } = useSession(); const [id, setId] = useState(""); const [imagePath, setImagePath] = useState(""); const [mobileImagePath, setMobileImagePath] = useState(""); const [position, setPosition] = useState("0"); const [active, setActive] = useState(true); const [startsAt, setStartsAt] = useState(""); const [endsAt, setEndsAt] = useState(""); const [en, setEn] = useState({ heading: "", body: "" }); const [fr, setFr] = useState({ heading: "", body: "" }); const [includeFr, setIncludeFr] = useState(false); const [media, setMedia] = useState<Media[]>([]);
  useEffect(() => { void request<Media[] | { items: Media[] }>("/api/v1/admin/media", {}, { requiresAuth: true }).then((result) => setMedia(recordList(result))).catch((reason) => reportError(reason instanceof Error ? reason.message : m.requestFailed)); }, [m.requestFailed, reportError, request]);
  function choose(value: string) { setId(value); const row = banners.find((item) => item.id === value); setImagePath(row?.imagePath ?? ""); setMobileImagePath(row?.mobileImagePath ?? ""); setPosition(String(row?.position ?? 0)); setActive(row?.active ?? true); setStartsAt(row?.startsAt ? row.startsAt.slice(0, 16) : ""); setEndsAt(row?.endsAt ? row.endsAt.slice(0, 16) : ""); setEn({ heading: row?.translations.en?.heading ?? "", body: row?.translations.en?.body ?? "" }); setFr({ heading: row?.translations.fr?.heading ?? "", body: row?.translations.fr?.body ?? "" }); setIncludeFr(Boolean(row?.translations.fr)); }
  async function remove() { if (!id) return; try { await request<void>(`/api/v1/admin/banners/${encodeURIComponent(id)}`, { method: "DELETE" }, { requiresAuth: true }); choose(""); await refresh(); } catch (reason) { reportError(reason instanceof Error ? reason.message : m.requestFailed); } }
  function save(event: FormEvent) { event.preventDefault(); if (!imagePath) { reportError(m.selectMedia); return; } const translations: Record<string, typeof en> = { en }; if (includeFr) translations.fr = fr; const asDate = (value: string) => value ? new Date(value).toISOString() : null; void submit(id ? `/api/v1/admin/banners/${encodeURIComponent(id)}` : "/api/v1/admin/banners", id ? "PUT" : "POST", { imagePath, mobileImagePath: mobileImagePath || null, position: Number(position), active, startsAt: asDate(startsAt), endsAt: asDate(endsAt), translations }, m.adminSaved, () => choose("")); }
  const translationFields = (lang: "en" | "fr", value: typeof en, set: (v: typeof en) => void) => <fieldset className="translation-fields"><legend>{lang === "en" ? m.languageEnglish : m.languageFrench}</legend><label className="field-label"><span>{m.bannerHeading}</span><input required value={value.heading} onChange={(e) => set({ ...value, heading: e.target.value })} /></label><label className="field-label"><span>{m.bannerBody}</span><textarea rows={4} value={value.body} onChange={(e) => set({ ...value, body: e.target.value })} /></label></fieldset>;
  return <section className="admin-section"><AdminSectionHeader title={m.adminBanners} note={m.bannerAdminNote} m={m} /><AdminTable headers={[m.bannerHeading, m.bannerImage, m.adminStatus, m.edit]} emptyLabel={m.noAdminRecords} rows={banners.map((row) => ({ id: row.id, label: row.translations[locale]?.heading ?? row.translations.en?.heading ?? row.id, cells: [row.imagePath, row.active ? m.active : m.inactive, m.edit], selected: id === row.id, onSelect: () => choose(row.id) }))} /><form className="admin-form admin-form-complex" onSubmit={save}><AdminFormTitle title={id ? m.editBanner : m.createBanner} m={m} /><AdminMediaPicker label={m.bannerImage} media={media} value={imagePath} onChange={setImagePath} onUploaded={(item) => setMedia((items) => [item, ...items.filter((row) => row.path !== item.path)])} canUpload={canUploadMedia} m={m} /><AdminMediaPicker label={m.bannerMobileImage} media={media} value={mobileImagePath} onChange={setMobileImagePath} onUploaded={(item) => setMedia((items) => [item, ...items.filter((row) => row.path !== item.path)])} canUpload={canUploadMedia} m={m} allowNone noneLabel={m.noMobileImage} /><div className="form-grid"><label className="field-label"><span>{m.position}</span><input type="number" min="0" step="1" value={position} onChange={(e) => setPosition(e.target.value)} /></label><Toggle label={m.active} checked={active} set={setActive} /></div><div className="form-grid"><label className="field-label"><span>{m.startsAt}</span><input type="datetime-local" value={startsAt} onChange={(e) => setStartsAt(e.target.value)} /></label><label className="field-label"><span>{m.endsAt}</span><input type="datetime-local" value={endsAt} onChange={(e) => setEndsAt(e.target.value)} /></label></div>{translationFields("en", en, setEn)}<Toggle label={m.addFrenchTranslation} checked={includeFr} set={setIncludeFr} />{includeFr && translationFields("fr", fr, setFr)}<FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} />{id && <button className="text-button" type="button" disabled={busy} onClick={() => void remove()}>{m.deleteBanner}</button>}</form></section>;
}

function CustomerManager({ locale, customers, selected, select, listProps, canManage, canReadOrders, setActive, busy }: { locale: Locale; customers: Customer[]; selected: Customer | null; select: (id: string) => Promise<void>; canManage: boolean; canReadOrders: boolean; setActive: (customer: Customer, active: boolean) => void; busy: boolean; listProps: Pick<ManagerProps, "hasMore" | "loadingMore" | "loadMore" | "m"> }) {
  const m = listProps.m; const { request } = useSession();
  const [customerOrders, setCustomerOrders] = useState<Order[]>([]); const [customerOrdersPage, setCustomerOrdersPage] = useState(1); const [customerOrdersHasMore, setCustomerOrdersHasMore] = useState(false); const [customerOrdersLoading, setCustomerOrdersLoading] = useState(false); const [selectedCustomerOrder, setSelectedCustomerOrder] = useState<Order | null>(null); const [orderDetailLoading, setOrderDetailLoading] = useState(false); const [ordersError, setOrdersError] = useState("");
  async function chooseCustomer(id: string) { setCustomerOrders([]); setCustomerOrdersPage(1); setCustomerOrdersHasMore(false); setSelectedCustomerOrder(null); setOrdersError(""); await select(id); if (!canReadOrders) return; setCustomerOrdersLoading(true); try { const rows = recordList(await request<Order[] | { items: Order[] }>(`/api/v1/admin/customers/${encodeURIComponent(id)}/orders?page=1&size=20`, {}, { requiresAuth: true })); setCustomerOrders(rows); setCustomerOrdersHasMore(rows.length === 20); } catch { setOrdersError(m.requestFailed); } finally { setCustomerOrdersLoading(false); } }
  async function loadCustomerOrders() { if (!selected || !canReadOrders || customerOrdersLoading || !customerOrdersHasMore) return; const page = customerOrdersPage + 1; setCustomerOrdersLoading(true); setOrdersError(""); try { const rows = recordList(await request<Order[] | { items: Order[] }>(`/api/v1/admin/customers/${encodeURIComponent(selected.id)}/orders?page=${page}&size=20`, {}, { requiresAuth: true })); setCustomerOrders((current) => [...current, ...rows]); setCustomerOrdersPage(page); setCustomerOrdersHasMore(rows.length === 20); } catch { setOrdersError(m.requestFailed); } finally { setCustomerOrdersLoading(false); } }
  async function openCustomerOrder(id: string) { setOrderDetailLoading(true); setSelectedCustomerOrder(null); setOrdersError(""); try { setSelectedCustomerOrder(await request<Order>(`/api/v1/admin/orders/${encodeURIComponent(id)}`, {}, { requiresAuth: true })); } catch { setOrdersError(m.requestFailed); } finally { setOrderDetailLoading(false); } }
  const money = (minor: number, currency: string) => { const formatter = new Intl.NumberFormat(locale, { style: "currency", currency }); const digits = formatter.resolvedOptions().maximumFractionDigits ?? 2; return formatter.format(minor / (10 ** digits)); };
  const date = (value: string) => new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short" }).format(new Date(value));
  return <section className="admin-section"><header><div><h2>{m.adminCustomers}</h2><p>{m.customerAdminNote}</p></div></header><AdminTable headers={[m.email, m.adminStatus, m.emailVerified, m.edit]} emptyLabel={m.noAdminRecords} rows={customers.map((customer) => ({ id: customer.id, label: customer.email, cells: [customer.active ? m.active : m.inactive, customer.emailVerified ? m.verified : m.unverified, m.edit], selected: selected?.id === customer.id, onSelect: () => void chooseCustomer(customer.id) }))} /><LoadMoreButton resource="customers" props={listProps} />{selected && <section className="admin-card" aria-live="polite"><h3>{m.customerDetails}</h3><dl><dt>{m.email}</dt><dd>{selected.email}</dd><dt>{m.resourceId}</dt><dd>{selected.id}</dd><dt>{m.active}</dt><dd>{selected.active ? m.yes : m.no}</dd><dt>{m.emailVerified}</dt><dd>{selected.emailVerified ? m.verified : m.unverified}</dd><dt>{m.createdAt}</dt><dd>{date(selected.createdAt)}</dd></dl>{canManage && <button type="button" className="button button-secondary" disabled={busy} onClick={() => setActive(selected, !selected.active)}>{selected.active ? m.deactivateCustomer : m.activateCustomer}</button>}{canReadOrders && <div className="customer-order-panel"><h4>{m.customerOrders}</h4>{ordersError && <p role="alert" className="form-status">{ordersError}</p>}{customerOrdersLoading && <p role="status">{m.loading}</p>}{!ordersError && !customerOrdersLoading && customerOrders.length === 0 && <p>{m.noCustomerOrders}</p>}{customerOrders.length > 0 && <><AdminTable headers={[m.orderDetails, m.adminStatus, m.createdAt, m.orderTotal]} emptyLabel={m.noCustomerOrders} rows={customerOrders.map((order) => ({ id: order.id, label: order.orderNumber, cells: [order.status, date(order.createdAt), money(order.totalMinor, order.currency)], selected: selectedCustomerOrder?.id === order.id, onSelect: () => void openCustomerOrder(order.id) }))} />{customerOrdersHasMore && <button type="button" className="button button-secondary" disabled={customerOrdersLoading} onClick={() => void loadCustomerOrders()}>{customerOrdersLoading ? m.loading : m.loadMoreCustomerOrders}</button>}</>}{orderDetailLoading && <p role="status">{m.loading}</p>}{selectedCustomerOrder && <div className="admin-card customer-order-detail"><h4>{m.customerOrderDetails}: {selectedCustomerOrder.orderNumber}</h4><dl><dt>{m.orderStatus}</dt><dd>{selectedCustomerOrder.status}</dd><dt>{m.createdAt}</dt><dd>{date(selectedCustomerOrder.createdAt)}</dd><dt>{m.subtotal}</dt><dd>{money(selectedCustomerOrder.subtotalMinor, selectedCustomerOrder.currency)}</dd><dt>{m.discount}</dt><dd>{money(selectedCustomerOrder.discountMinor, selectedCustomerOrder.currency)}</dd><dt>{m.shipping}</dt><dd>{selectedCustomerOrder.shippingMinor > 0 ? money(selectedCustomerOrder.shippingMinor, selectedCustomerOrder.currency) : m.checkoutShippingManualNote}</dd><dt>{m.orderTotal}</dt><dd>{money(selectedCustomerOrder.totalMinor, selectedCustomerOrder.currency)}</dd></dl><h5>{m.orderItems}</h5>{selectedCustomerOrder.items?.map((item, index) => <article className="admin-record" key={`${item.variantId ?? item.productId ?? "line"}-${index}`}><strong>{item.productName}{item.variantLabel ? ` · ${item.variantLabel}` : ""}</strong><span>{m.sku}: {item.sku} · {m.quantity}: {item.quantity}</span><span>{money(item.lineTotalMinor, item.currency)}</span></article>)}</div>}</div>}</section>}</section>;
}

function OrderManager({ locale, orders, selected, select, listProps }: { locale: Locale; orders: Order[]; selected: Order | null; select: (id: string) => Promise<void>; listProps: Pick<ManagerProps, "hasMore" | "loadingMore" | "loadMore" | "m"> }) {
  const m = listProps.m;
  const money = (minor: number, currency: string) => { const format = new Intl.NumberFormat(locale, { style: "currency", currency }); const digits = format.resolvedOptions().maximumFractionDigits ?? 2; return format.format(minor / (10 ** digits)); };
  const date = (value: string) => new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short" }).format(new Date(value));
  return <section className="admin-section"><header><div><h2>{m.adminOrders}</h2><p>{m.orderAdminNote}</p></div></header><AdminTable headers={[m.orderDetails, m.adminStatus, m.orderTotal, m.createdAt]} emptyLabel={m.noAdminRecords} rows={orders.map((order) => ({ id: order.id, label: order.orderNumber, cells: [order.status, money(order.totalMinor, order.currency), date(order.createdAt)], selected: selected?.id === order.id, onSelect: () => void select(order.id) }))} /><LoadMoreButton resource="orders" props={listProps} />{selected && <section className="admin-card" aria-live="polite"><h3>{m.orderDetails}: {selected.orderNumber}</h3><dl><dt>{m.orderStatus}</dt><dd>{selected.status}</dd><dt>{m.customerId}</dt><dd>{selected.customerId ?? m.notAvailable}</dd><dt>{m.createdAt}</dt><dd>{date(selected.createdAt)}</dd><dt>{m.subtotal}</dt><dd>{money(selected.subtotalMinor, selected.currency)}</dd><dt>{m.discount}</dt><dd>{money(selected.discountMinor, selected.currency)}</dd><dt>{m.shipping}</dt><dd>{selected.shippingMinor > 0 ? money(selected.shippingMinor, selected.currency) : m.checkoutShippingManualNote}</dd><dt>{m.orderTotal}</dt><dd>{money(selected.totalMinor, selected.currency)}</dd></dl>{selected.statusHistory?.some((entry) => entry.note) && <div className="admin-record-list">{selected.statusHistory.filter((entry) => entry.note).map((entry, index) => <p className="admin-record" key={`${entry.createdAt}-${index}`}>{entry.note}</p>)}</div>}<h4>{m.orderItems}</h4>{selected.items?.length ? <div className="admin-record-list">{selected.items.map((item, index) => <article className="admin-record" key={`${item.variantId ?? item.productId ?? "line"}-${index}`}><strong>{item.productName}{item.variantLabel ? ` · ${item.variantLabel}` : ""}</strong><span>{m.quantity}: {item.quantity}</span><span>{money(item.unitPriceMinor, item.currency)} × {item.quantity} = {money(item.lineTotalMinor, item.currency)}</span></article>)}</div> : <p>{m.noOrderItems}</p>}<ShipmentManager order={selected} locale={locale} m={m} /></section>}</section>;
}

function ShipmentManager({ order, locale, m }: { order: Order; locale: Locale; m: Copy }) {
  const { request } = useSession();
  const [shipments, setShipments] = useState<Shipment[]>([]); const [methodCode, setMethodCode] = useState(""); const [costMinor, setCostMinor] = useState("0"); const [currency, setCurrency] = useState(order.currency); const [busy, setBusy] = useState(false); const [error, setError] = useState("");
  const load = useCallback(async () => { try { setShipments(recordList(await request<Shipment[] | { items: Shipment[] }>(`/api/v1/admin/orders/${encodeURIComponent(order.id)}/shipments`, {}, { requiresAuth: true }))); } catch (e) { setError(e instanceof Error ? e.message : m.requestFailed); } }, [m.requestFailed, order.id, request]);
  useEffect(() => { void load(); }, [load]);
  async function create(event: FormEvent) { event.preventDefault(); setBusy(true); setError(""); try { await request(`/api/v1/admin/orders/${encodeURIComponent(order.id)}/shipments`, { method: "POST", body: JSON.stringify({ methodCode, costMinor: Number(costMinor), currency: currency.toUpperCase() }) }, { requiresAuth: true }); setMethodCode(""); await load(); } catch (e) { setError(e instanceof Error ? e.message : m.requestFailed); } finally { setBusy(false); } }
  async function advance(shipment: Shipment, status: "shipped" | "delivered") { setBusy(true); setError(""); try { await request(`/api/v1/admin/shipments/${encodeURIComponent(shipment.id)}`, { method: "PUT", body: JSON.stringify({ status, carrier: shipment.carrier, trackingNumber: shipment.trackingNumber }) }, { requiresAuth: true }); await load(); } catch (e) { setError(e instanceof Error ? e.message : m.requestFailed); } finally { setBusy(false); } }
  return <section className="admin-section"><header><div><h4>{m.shipments}</h4><p>{m.shipmentEmailNotice}</p></div></header>{error && <p role="alert" className="form-status">{error}</p>}{shipments.map((s) => <article className="admin-record" key={s.id}><strong>{s.methodCode} · {s.status}</strong><span>{s.carrier ?? "—"} {s.trackingNumber ?? ""}</span><span>{new Intl.NumberFormat(locale, { style: "currency", currency: s.cost.currency }).format(s.cost.amountMinor / 100)}</span>{s.status === "pending" && <button className="button button-secondary" disabled={busy} type="button" onClick={() => void advance(s, "shipped")}>{m.markShipped}</button>}{s.status === "shipped" && <button className="button button-secondary" disabled={busy} type="button" onClick={() => void advance(s, "delivered")}>{m.markDelivered}</button>}</article>)}<form className="admin-form" onSubmit={create}><h4>{m.recordShipment}</h4><div className="form-grid"><label className="field-label"><span>{m.shippingMethod}</span><input required maxLength={80} value={methodCode} onChange={(e) => setMethodCode(e.target.value)} /></label><label className="field-label"><span>{m.shippingCostMinor}</span><input required type="number" min="0" step="1" value={costMinor} onChange={(e) => setCostMinor(e.target.value)} /></label><label className="field-label"><span>{m.currency}</span><input required minLength={3} maxLength={3} value={currency} onChange={(e) => setCurrency(e.target.value)} /></label></div><button className="button button-primary" disabled={busy}>{busy ? m.loading : m.create}</button></form></section>;
}

function CmsPageManager({ locale, pages, busy, m, submit, listProps }: ContentManagerProps & { pages: CmsPage[]; listProps: Pick<ManagerProps, "hasMore" | "loadingMore" | "loadMore" | "m"> }) {
  const [id, setId] = useState(""); const [key, setKey] = useState(""); const [published, setPublished] = useState(false);
  const empty = { title: "", slug: "", body: "", seoTitle: "", seoDescription: "" };
  const [en, setEn] = useState(empty); const [fr, setFr] = useState(empty); const [includeFr, setIncludeFr] = useState(false);
  function choose(value: string) { setId(value); const row = pages.find((item) => item.id === value); setKey(row?.key ?? ""); setPublished(row?.published ?? false); setEn({ ...empty, ...row?.translations.en, slug: row?.translations.en?.slug ?? "", seoTitle: row?.translations.en?.seoTitle ?? "", seoDescription: row?.translations.en?.seoDescription ?? "" }); setFr({ ...empty, ...row?.translations.fr, slug: row?.translations.fr?.slug ?? "", seoTitle: row?.translations.fr?.seoTitle ?? "", seoDescription: row?.translations.fr?.seoDescription ?? "" }); setIncludeFr(Boolean(row?.translations.fr)); }
  function save(event: FormEvent) { event.preventDefault(); const translations: Record<string, typeof en> = { en }; if (includeFr) translations.fr = fr; void submit(id ? `/api/v1/admin/pages/${encodeURIComponent(id)}` : "/api/v1/admin/pages", id ? "PUT" : "POST", { ...(id ? {} : { key }), published, translations }, m.adminSaved, () => choose("")); }
  const fields = (lang: "en" | "fr", value: typeof en, set: (v: typeof en) => void) => <fieldset className="translation-fields"><legend>{lang === "en" ? m.languageEnglish : m.languageFrench}</legend><label className="field-label"><span>{m.contentTitle}</span><input required value={value.title} onChange={(e) => set({ ...value, title: e.target.value })} /></label><label className="field-label"><span>{m.slug}</span><input value={value.slug} onChange={(e) => set({ ...value, slug: e.target.value })} /></label><label className="field-label"><span>{m.contentBody}</span><textarea required rows={8} value={value.body} onChange={(e) => set({ ...value, body: e.target.value })} /></label><label className="field-label"><span>{m.seoTitle}</span><input value={value.seoTitle} onChange={(e) => set({ ...value, seoTitle: e.target.value })} /></label><label className="field-label"><span>{m.seoDescription}</span><textarea rows={3} value={value.seoDescription} onChange={(e) => set({ ...value, seoDescription: e.target.value })} /></label></fieldset>;
  return <section className="admin-section"><AdminSectionHeader title={m.adminContentPages} note={m.contentAdminNote} m={m} /><AdminTable headers={[m.contentTitle, m.contentKey, m.published, m.edit]} emptyLabel={m.noAdminRecords} rows={pages.map((row) => ({ id: row.id, label: row.translations[locale]?.title ?? row.translations.en?.title ?? row.key, cells: [row.key, row.published ? m.published : m.unpublished, m.edit], selected: id === row.id, onSelect: () => choose(row.id) }))} /><LoadMoreButton resource="pages" props={listProps} /><form className="admin-form admin-form-complex" onSubmit={save}><AdminFormTitle title={id ? m.editContentPage : m.createContentPage} m={m} />{!id && <label className="field-label"><span>{m.contentKey}</span><input required pattern="[a-z0-9][a-z0-9_-]{0,99}" value={key} onChange={(e) => setKey(e.target.value)} /></label>}<Toggle label={m.published} checked={published} set={setPublished} />{fields("en", en, setEn)}<Toggle label={m.addFrenchTranslation} checked={includeFr} set={setIncludeFr} />{includeFr && fields("fr", fr, setFr)}<FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} /></form></section>;
}

function FaqManager({ locale, faqs, busy, m, submit }: ContentManagerProps & { faqs: FaqItem[] }) {
  const [id, setId] = useState(""); const [position, setPosition] = useState("0"); const [published, setPublished] = useState(false); const empty = { question: "", answer: "" }; const [en, setEn] = useState(empty); const [fr, setFr] = useState(empty); const [includeFr, setIncludeFr] = useState(false);
  function choose(value: string) { setId(value); const row = faqs.find((item) => item.id === value); setPosition(String(row?.position ?? 0)); setPublished(row?.published ?? false); setEn({ ...empty, ...row?.translations.en }); setFr({ ...empty, ...row?.translations.fr }); setIncludeFr(Boolean(row?.translations.fr)); }
  function save(event: FormEvent) { event.preventDefault(); const translations: Record<string, typeof en> = { en }; if (includeFr) translations.fr = fr; void submit(id ? `/api/v1/admin/faqs/${encodeURIComponent(id)}` : "/api/v1/admin/faqs", id ? "PUT" : "POST", { position: Number(position), published, translations }, m.adminSaved, () => choose("")); }
  const fields = (lang: "en" | "fr", value: typeof en, set: (v: typeof en) => void) => <fieldset className="translation-fields"><legend>{lang === "en" ? m.languageEnglish : m.languageFrench}</legend><label className="field-label"><span>{m.faqQuestion}</span><input required value={value.question} onChange={(e) => set({ ...value, question: e.target.value })} /></label><label className="field-label"><span>{m.faqAnswer}</span><textarea required rows={5} value={value.answer} onChange={(e) => set({ ...value, answer: e.target.value })} /></label></fieldset>;
  return <section className="admin-section"><AdminSectionHeader title={m.adminFaqs} note={m.faqAdminNote} m={m} /><AdminTable headers={[m.faqQuestion, m.position, m.published, m.edit]} emptyLabel={m.noAdminRecords} rows={faqs.map((row) => ({ id: row.id, label: row.translations[locale]?.question ?? row.translations.en?.question ?? row.id, cells: [row.position, row.published ? m.published : m.unpublished, m.edit], selected: id === row.id, onSelect: () => choose(row.id) }))} /><form className="admin-form admin-form-complex" onSubmit={save}><AdminFormTitle title={id ? m.editFaq : m.createFaq} m={m} /><label className="field-label"><span>{m.position}</span><input required type="number" min="0" step="1" value={position} onChange={(e) => setPosition(e.target.value)} /></label><Toggle label={m.published} checked={published} set={setPublished} />{fields("en", en, setEn)}<Toggle label={m.addFrenchTranslation} checked={includeFr} set={setIncludeFr} />{includeFr && fields("fr", fr, setFr)}<FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} /></form></section>;
}

function NewsletterCampaignManager({ campaigns, locale, canManage, busy, m, submit, reportError }: ContentManagerProps & { campaigns: NewsletterCampaign[]; canManage: boolean; reportError: (message: string) => void }) {
  const { request } = useSession();
  const empty = { subject: "", body: "" };
  const [id, setId] = useState(""); const [name, setName] = useState(""); const [en, setEn] = useState(empty); const [fr, setFr] = useState(empty); const [includeFr, setIncludeFr] = useState(false);
  const [preview, setPreview] = useState<NewsletterAudiencePreview | null>(null); const [previewBusy, setPreviewBusy] = useState(false);
  function choose(value: string) { setId(value); const row = campaigns.find((item) => item.id === value); setName(row?.name ?? ""); setEn({ ...empty, ...row?.translations.en }); setFr({ ...empty, ...row?.translations.fr }); setIncludeFr(Boolean(row?.translations.fr)); setPreview(null); }
  function save(event: FormEvent) { event.preventDefault(); const translations: Record<string, typeof en> = { en }; if (includeFr) translations.fr = fr; void submit(id ? `/api/v1/admin/newsletter/campaigns/${encodeURIComponent(id)}` : "/api/v1/admin/newsletter/campaigns", id ? "PUT" : "POST", { name, translations }, m.adminSaved, () => choose("")); }
  async function previewAudience() { if (!id) return; setPreviewBusy(true); reportError(""); setPreview(null); try { setPreview(await request<NewsletterAudiencePreview>(`/api/v1/admin/newsletter/campaigns/${encodeURIComponent(id)}/preview`, {}, { requiresAuth: true })); } catch (reason) { reportError(reason instanceof Error ? reason.message : m.requestFailed); } finally { setPreviewBusy(false); } }
  const translationFields = (language: "en" | "fr", value: typeof en, set: (next: typeof en) => void) => <fieldset className="translation-fields"><legend>{language === "en" ? m.languageEnglish : m.languageFrench}</legend><label className="field-label"><span>{m.campaignSubject}</span><input required maxLength={180} value={value.subject} onChange={(event) => set({ ...value, subject: event.target.value })} /></label><label className="field-label"><span>{m.campaignBody}</span><textarea required maxLength={20000} rows={7} value={value.body} onChange={(event) => set({ ...value, body: event.target.value })} /></label></fieldset>;
  return <section className="admin-section newsletter-campaign-section"><AdminSectionHeader title={m.newsletterCampaigns} note={`${m.newsletterCampaignNote} · ${m.newsletterSendState}`} m={m} /><AdminTable headers={[m.campaignName, m.adminStatus, m.language, m.edit]} emptyLabel={m.noNewsletterCampaigns} rows={campaigns.map((campaign) => ({ id: campaign.id, label: campaign.name, cells: [m.campaignDraft, Object.keys(campaign.translations).map((key) => key.toUpperCase()).join(", "), m.edit], selected: id === campaign.id, onSelect: () => choose(campaign.id) }))} />
    {id && <div className="newsletter-preview"><button type="button" className="button button-secondary" disabled={previewBusy} onClick={() => void previewAudience()}>{previewBusy ? m.loading : m.previewNewsletterAudience}</button>{preview && <div role="status"><strong>{m.newsletterEligibleRecipients}: {preview.eligibleRecipients}</strong><p>EN: {preview.eligibleByLocale.en} · FR: {preview.eligibleByLocale.fr}</p><p>{m.newsletterSendState}</p><p>{m.newsletterNoSendNotice}</p></div>}</div>}
    {canManage && <form className="admin-form admin-form-complex" onSubmit={save}><AdminFormTitle title={id ? m.editNewsletterCampaign : m.createNewsletterCampaign} m={m} /><p className="form-hint">{m.newsletterNoSendNotice}</p><label className="field-label"><span>{m.campaignName}</span><input required maxLength={120} value={name} onChange={(event) => setName(event.target.value)} /></label>{translationFields("en", en, setEn)}<Toggle label={m.addFrenchTranslation} checked={includeFr} set={setIncludeFr} />{includeFr && translationFields("fr", fr, setFr)}<FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} /></form>}
  </section>;
}

const promotionTimeZone = "Africa/Porto-Novo";

function toLocalDateTime(value: string | null | undefined, timeZone = promotionTimeZone): string {
  if (!value) return "";
  const parts = new Intl.DateTimeFormat("en-US", { timeZone, year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", hourCycle: "h23" }).formatToParts(new Date(value));
  const part = (type: string) => parts.find((item) => item.type === type)?.value ?? "";
  return `${part("year")}-${part("month")}-${part("day")}T${part("hour")}:${part("minute")}`;
}

function toUtcIso(value: string, timeZone = promotionTimeZone): string | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/.exec(value);
  if (!match) return null;
  const [, y, mo, d, h, mi] = match;
  const wallTime = Date.UTC(Number(y), Number(mo) - 1, Number(d), Number(h), Number(mi));
  const parts = new Intl.DateTimeFormat("en-US", { timeZone, year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", second: "2-digit", hourCycle: "h23" }).formatToParts(new Date(wallTime));
  const part = (type: string) => Number(parts.find((item) => item.type === type)?.value ?? 0);
  const zoneWallTime = Date.UTC(part("year"), part("month") - 1, part("day"), part("hour"), part("minute"), part("second"));
  return new Date(wallTime - (zoneWallTime - wallTime)).toISOString();
}

function PromotionManager({ promotions, products, canManage, locale, busy, m, submit }: ContentManagerProps & { promotions: Promotion[]; products: Product[]; canManage: boolean }) {
  const [id, setId] = useState("");
  const [variantId, setVariantId] = useState("");
  const [discountType, setDiscountType] = useState<"percent" | "fixed">("percent");
  const [discountValue, setDiscountValue] = useState("10");
  const [currency, setCurrency] = useState("");
  const [startsAt, setStartsAt] = useState("");
  const [endsAt, setEndsAt] = useState("");
  const [active, setActive] = useState(true);
  const productLabel = (product: Product) => product.translations[locale]?.name ?? product.translations.en?.name ?? product.slug;
  const date = (value: string) => new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short", timeZone: promotionTimeZone }).format(new Date(value));
  const now = Date.now();
  const getStatus = (promotion: Promotion) => {
    if (!promotion.active) return "inactive";
    if (now < new Date(promotion.startsAt).getTime()) return "scheduled";
    if (now >= new Date(promotion.endsAt).getTime()) return "ended";
    return "live";
  };
  const liveCount = promotions.filter((promotion) => getStatus(promotion) === "live").length;
  const scheduledCount = promotions.filter((promotion) => getStatus(promotion) === "scheduled").length;
  const inactiveOrEndedCount = promotions.length - liveCount - scheduledCount;

  function choose(value: string) {
    setId(value);
    const row = promotions.find((item) => item.id === value);
    const selectedVariant = products.flatMap((product) => product.variants).find((variant) => variant.id === row?.variantId);
    setVariantId(row?.variantId ?? "");
    setDiscountType(row?.discountType ?? "percent");
    const nextCurrency = row?.currency ?? selectedVariant?.price.currency ?? "";
    setDiscountValue(String(row?.discountType === "fixed" && nextCurrency ? row.discountValue / (10 ** currencyDecimals(locale, nextCurrency)) : row?.discountValue ?? 10));
    setCurrency(nextCurrency);
    setStartsAt(toLocalDateTime(row?.startsAt));
    setEndsAt(toLocalDateTime(row?.endsAt));
    setActive(row?.active ?? true);
  }

  function save(event: FormEvent) {
    event.preventDefault();
    const normalizedCurrency = currency.trim().toUpperCase();
    const enteredValue = Number(discountValue);
    const storedValue = discountType === "fixed" ? Math.round(enteredValue * (10 ** currencyDecimals(locale, normalizedCurrency))) : enteredValue;
    const data = { variantId, discountType, discountValue: storedValue, currency: discountType === "fixed" ? normalizedCurrency : null, startsAt: toUtcIso(startsAt), endsAt: toUtcIso(endsAt), active };
    void submit(id ? `/api/v1/admin/promotions/${encodeURIComponent(id)}` : "/api/v1/admin/promotions", id ? "PUT" : "POST", data, m.adminSaved, () => choose(""));
  }

  return <section className="admin-section admin-promotions-section">
    <AdminSectionHeader title={m.adminPromotions} note={m.promotionsAdminNote} m={m} canCreate={canManage} />
    <div className="promotion-overview" role="group" aria-label={m.adminPromotions}>
      <article className="promotion-metric promotion-metric-live"><span>{m.promotionCountLive}</span><strong>{liveCount}</strong></article>
      <article className="promotion-metric promotion-metric-scheduled"><span>{m.promotionCountScheduled}</span><strong>{scheduledCount}</strong></article>
      <article className="promotion-metric promotion-metric-ended"><span>{m.promotionCountInactiveOrEnded}</span><strong>{inactiveOrEndedCount}</strong></article>
    </div>
    <div className="promotion-rules-note"><p>{m.promotionNoCouponStack}</p><p>{m.promotionTimeZoneNote}</p></div>
    <AdminTable headers={[m.promotionTarget, m.discountValue, m.startsAt, m.endsAt, m.adminStatus, m.edit]} emptyLabel={m.noPromotions} rows={promotions.map((row) => {
      const variant = products.flatMap((product) => product.variants).find((item) => item.id === row.variantId);
      const value = row.discountType === "percent" ? `${row.discountValue}%` : row.currency ? new Intl.NumberFormat(locale, { style: "currency", currency: row.currency }).format(row.discountValue / (10 ** currencyDecimals(locale, row.currency))) : String(row.discountValue);
      const status = getStatus(row);
      const statusLabel = status === "live" ? m.active : status === "scheduled" ? m.promotionStatusScheduled : status === "ended" ? m.promotionStatusEnded : m.inactive;
      return {
        id: row.id,
        label: `${row.productName} · ${variant ? formatVariantLabel(variant, m) : row.sku}`,
        cells: [value, date(row.startsAt), date(row.endsAt), <span className={`promotion-status promotion-status-${status}`} key={`${row.id}-status`}>{statusLabel}</span>, m.edit],
        selected: id === row.id,
        onSelect: canManage ? () => choose(row.id) : undefined,
      };
    })} />
    {canManage && <form className="admin-form admin-promotion-form" onSubmit={save}>
      <h3>{id ? m.editPromotion : m.createPromotion}</h3>
      <label className="field-label"><span>{m.promotionTarget}</span><select required value={variantId} onChange={(event) => { setVariantId(event.target.value); const selectedVariant = products.flatMap((product) => product.variants).find((variant) => variant.id === event.target.value); if (selectedVariant && discountType === "fixed" && !currency) setCurrency(selectedVariant.price.currency); }}><option value="">{m.selectVariant}</option>{products.map((product) => product.variants.map((variant) => <option key={variant.id} value={variant.id}>{productLabel(product)} · {formatVariantLabel(variant, m)}</option>))}</select></label>
      <div className="form-grid">
        <label className="field-label"><span>{m.discountType}</span><select value={discountType} onChange={(event) => { const nextType = event.target.value as "percent" | "fixed"; setDiscountType(nextType); if (nextType === "fixed" && !currency) setCurrency(products.flatMap((product) => product.variants).find((variant) => variant.id === variantId)?.price.currency ?? ""); }}><option value="percent">{m.percentDiscount}</option><option value="fixed">{m.fixedDiscount}</option></select></label>
        <label className="field-label"><span>{discountType === "fixed" ? m.priceAmount : m.discountValue}</span><input required type="number" min={discountType === "fixed" ? 0 : 1} max={discountType === "percent" ? 100 : undefined} step={discountType === "fixed" ? "any" : 1} value={discountValue} onChange={(event) => setDiscountValue(event.target.value)} /></label>
        {discountType === "fixed" && <label className="field-label"><span>{m.currency}</span><input required maxLength={3} minLength={3} pattern="[A-Za-z]{3}" value={currency} onChange={(event) => setCurrency(event.target.value.toUpperCase())} /></label>}
        <label className="field-label"><span>{m.startsAt}</span><input required type="datetime-local" value={startsAt} onChange={(event) => setStartsAt(event.target.value)} /></label>
        <label className="field-label"><span>{m.endsAt}</span><input required type="datetime-local" value={endsAt} onChange={(event) => setEndsAt(event.target.value)} /></label>
      </div>
      <Toggle label={m.active} checked={active} set={setActive} />
      <FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} />
    </form>}
  </section>;
}

function CouponManager({ coupons, locale, busy, m, submit }: ContentManagerProps & { coupons: Coupon[] }) {
  const [id, setId] = useState(""); const [code, setCode] = useState(""); const [discountType, setDiscountType] = useState<"percent" | "fixed">("percent"); const [discountValue, setDiscountValue] = useState("10"); const [currency, setCurrency] = useState(""); const [startsAt, setStartsAt] = useState(""); const [endsAt, setEndsAt] = useState(""); const [usageLimit, setUsageLimit] = useState(""); const [active, setActive] = useState(true); const [en, setEn] = useState({ label: "", description: "" }); const [fr, setFr] = useState({ label: "", description: "" }); const [includeFr, setIncludeFr] = useState(false);
  function choose(value: string) { setId(value); const row = coupons.find((item) => item.id === value); setCode(row?.code ?? ""); setDiscountType(row?.discountType ?? "percent"); setDiscountValue(String(row?.discountValue ?? 10)); setCurrency(row?.currency ?? ""); setStartsAt(toLocalDateTime(row?.startsAt)); setEndsAt(toLocalDateTime(row?.endsAt)); setUsageLimit(row?.usageLimit == null ? "" : String(row.usageLimit)); setActive(row?.active ?? true); setEn({ label: row?.translations.en?.label ?? "", description: row?.translations.en?.description ?? "" }); setFr({ label: row?.translations.fr?.label ?? "", description: row?.translations.fr?.description ?? "" }); setIncludeFr(Boolean(row?.translations.fr)); }
  function save(event: FormEvent) { event.preventDefault(); const translations: Record<string, { label: string; description: string | null }> = { en: { ...en, description: en.description || null } }; if (includeFr) translations.fr = { ...fr, description: fr.description || null }; void submit(id ? `/api/v1/admin/coupons/${encodeURIComponent(id)}` : "/api/v1/admin/coupons", id ? "PUT" : "POST", { code, discountType, discountValue: Number(discountValue), currency: currency.trim() || null, startsAt: startsAt ? toUtcIso(startsAt) : null, endsAt: endsAt ? toUtcIso(endsAt) : null, usageLimit: usageLimit ? Number(usageLimit) : null, active, translations }, m.adminSaved, () => choose("")); }
  return <section className="admin-section"><AdminSectionHeader title={m.adminCoupons} note={m.couponAdminNote} m={m} /><AdminTable headers={[m.couponCode, m.discountValue, m.usage, m.adminStatus, m.edit]} emptyLabel={m.noAdminRecords} rows={coupons.map((row) => ({ id: row.id, label: row.code, cells: [row.discountType === "percent" ? `${row.discountValue}%` : `${row.discountValue} ${row.currency ?? ""}`, row.usageLimit === null ? String(row.usageCount) : `${row.usageCount} / ${row.usageLimit}`, row.active ? m.active : m.inactive, m.edit], selected: id === row.id, onSelect: () => choose(row.id) }))} /><form className="admin-form" onSubmit={save}><h3>{id ? m.editCoupon : m.createCoupon}</h3><label className="field-label"><span>{m.couponCode}</span><input required maxLength={80} value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} /></label><div className="form-grid"><label className="field-label"><span>{m.discountType}</span><select value={discountType} onChange={(e) => setDiscountType(e.target.value as "percent" | "fixed")}><option value="percent">{m.percentDiscount}</option><option value="fixed">{m.fixedDiscount}</option></select></label><label className="field-label"><span>{m.discountValue}</span><input required type="number" min={1} max={discountType === "percent" ? 100 : undefined} step={1} value={discountValue} onChange={(e) => setDiscountValue(e.target.value)} /></label>{discountType === "fixed" && <label className="field-label"><span>{m.currency}</span><input required maxLength={3} minLength={3} value={currency} onChange={(e) => setCurrency(e.target.value.toUpperCase())} /></label>}<label className="field-label"><span>{m.startsAt}</span><input type="datetime-local" value={startsAt} onChange={(e) => setStartsAt(e.target.value)} /></label><label className="field-label"><span>{m.endsAt}</span><input type="datetime-local" value={endsAt} onChange={(e) => setEndsAt(e.target.value)} /></label><label className="field-label"><span>{m.couponUsageLimit}</span><input type="number" min={1} step={1} value={usageLimit} onChange={(e) => setUsageLimit(e.target.value)} /></label></div><Toggle label={m.active} checked={active} set={setActive} /><fieldset className="translation-fields"><legend>{m.languageEnglish}</legend><label className="field-label"><span>{m.couponLabel}</span><input required value={en.label} onChange={(e) => setEn({ ...en, label: e.target.value })} /></label><label className="field-label"><span>{m.couponDescription}</span><textarea rows={3} value={en.description} onChange={(e) => setEn({ ...en, description: e.target.value })} /></label></fieldset><Toggle label={m.addFrenchTranslation} checked={includeFr} set={setIncludeFr} />{includeFr && <fieldset className="translation-fields"><legend>{m.languageFrench}</legend><label className="field-label"><span>{m.couponLabel}</span><input required value={fr.label} onChange={(e) => setFr({ ...fr, label: e.target.value })} /></label><label className="field-label"><span>{m.couponDescription}</span><textarea rows={3} value={fr.description} onChange={(e) => setFr({ ...fr, description: e.target.value })} /></label></fieldset>}<FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} /></form></section>;
}

function TranslationFields({ locale, value, set, m, required = false }: { locale: "en" | "fr"; value: Translation; set: (value: Translation) => void; m: Copy; required?: boolean }) {
  const field = (key: keyof Translation, label: string, max?: number) => <label className="field-label" key={key}><span>{label}</span>{key === "description" || key === "seoDescription" ? <textarea rows={key === "description" ? 4 : 3} maxLength={max} value={value[key] ?? ""} onChange={(e) => set({ ...value, [key]: e.target.value })} /> : <input required={required && key === "name"} maxLength={max} value={value[key] ?? ""} onChange={(e) => set({ ...value, [key]: e.target.value })} />}</label>;
  return <fieldset className="translation-fields"><legend>{locale === "en" ? m.languageEnglish : m.languageFrench}</legend>{field("name", locale === "en" ? m.nameEnglish : m.nameFrench, 180)}{field("description", locale === "en" ? m.descriptionEnglish : m.descriptionFrench)}{field("seoTitle", m.seoTitle, 180)}{field("seoDescription", m.seoDescription, 320)}</fieldset>;
}

function Toggle({ label, checked, set }: { label: string; checked: boolean; set: (value: boolean) => void }) {
  return <label className="checkbox-field"><input type="checkbox" checked={checked} onChange={(event) => set(event.target.checked)} /><span>{label}</span></label>;
}

function AdminFormTitle({ title, m }: { title: string; m: Copy }) {
  const pathname = usePathname();
  const router = useRouter();
  return <div className="admin-form-page-title"><h3>{title}</h3><button className="text-button" type="button" onClick={(event) => { event.currentTarget.closest("form")?.querySelector<HTMLButtonElement>(".admin-form-actions .text-button")?.click(); router.push(adminRootPath(pathname)); }}>{m.cancel}</button></div>;
}

function FormActions({ busy, m, reset, editing }: { busy: boolean; m: Copy; reset: () => void; editing: boolean }) {
  return <div className="inline-actions admin-form-actions"><button className="button button-primary" disabled={busy}>{busy ? m.loading : editing ? m.saveChanges : m.create}</button><button className="text-button" type="button" disabled={busy} onClick={reset}>{m.cancel}</button></div>;
}

