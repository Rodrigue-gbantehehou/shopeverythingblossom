"use client";

import Link from "next/link";
import Image from "next/image";
import { usePathname, useRouter } from "next/navigation";
import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { resolveProductImage } from "@/lib/catalog";
import { ApiRequestError, useSession } from "@/lib/session";
import { adminDetailFromPath } from "@/lib/admin-sections";
import { UserAccessManager } from "./admin/access";
import { ProductManager, CategoryManager } from "./admin/catalog";
import { NewsletterSubscriberExport, CmsPageManager, FaqManager, NewsletterCampaignManager } from "./admin/content";
import { DashboardManager } from "./admin/dashboard";
import { StockManager } from "./admin/stock";
import { MediaManager, BannerManager } from "./admin/media";
import { CustomerManager, OrderManager, CouponManager } from "./admin/sales";
import { OrderDetailPage } from "./admin/order-detail";
import { ContactDetailPage, CustomerDetailPage, ReviewDetailPage } from "./admin/record-details";
import { CommerceSettingsManager } from "./commerce-settings-manager";
import { Product, Category, Permission, Role, TeamMember, CmsPage, FaqItem, Customer, Order, Media, Banner, Coupon, DashboardData, NewsletterRecord, NewsletterCampaign, ContactRecord, ReviewRecord, Tab, ListResource, Copy, tabByFormResource, adminRootPath, adminDetailPath, adminResourceFormPath, adminNavGroups, canAccessAdminTab, recordList, ReadOnlyRecords } from "./admin/shared";

export function AdminConsole({ locale }: { locale: Locale }) {
  const pathname = usePathname();
  const router = useRouter();
  const formSegments = pathname.match(/\/admin\/forms\/([^/]+)\/([^/]+)$/);
  const formTab = formSegments ? tabByFormResource[formSegments[1]] ?? null : null;
  const formRecord = formSegments?.[2] ?? null;
  const isAdminFormPage = formTab !== null;
  const detail = adminDetailFromPath(pathname);
  const detailSection = detail?.section ?? null;
  const listPath = adminRootPath(pathname);
  const m = getMessages(locale);
  const { request, signOut, isAuthenticated, isRestoring } = useSession();
  const [tab, setTab] = useState<Tab>(formTab ?? detailSection ?? "dashboard");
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
  const [orders, setOrders] = useState<Order[]>([]);
  const [media, setMedia] = useState<Media[]>([]);
  const [banners, setBanners] = useState<Banner[]>([]);
  const [coupons, setCoupons] = useState<Coupon[]>([]);
  const [dashboard, setDashboard] = useState<DashboardData | null>(null);
  const [navSummary, setNavSummary] = useState<DashboardData | null>(null);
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
      if (target === "products" || target === "stock") {
        const result = await request<Product[] | { items: Product[] }>("/api/v1/admin/products?page=1&size=100", {}, { requiresAuth: true });
        const items = recordList(result); setProducts(items); setHasMore((current) => ({ ...current, products: items.length === 100 }));
      }
      if (target === "products" || target === "categories") {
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
      if (target === "customers") { const result = await request<Customer[] | { items: Customer[] }>("/api/v1/admin/customers?page=1&size=100", {}, { requiresAuth: true }); const items = recordList(result); setCustomers(items); setHasMore((current) => ({ ...current, customers: items.length === 100 })); }
      if (target === "orders") { const result = await request<Order[] | { items: Order[] }>("/api/v1/admin/orders?page=1&size=100", {}, { requiresAuth: true }); const items = recordList(result); setOrders(items); setHasMore((current) => ({ ...current, orders: items.length === 100 })); }
      if (target === "media") setMedia(recordList(await request<Media[] | { items: Media[] }>("/api/v1/admin/media", {}, { requiresAuth: true })));
      if (target === "banners") setBanners(recordList(await request<Banner[] | { items: Banner[] }>("/api/v1/admin/banners", {}, { requiresAuth: true })));
      if (target === "coupons") setCoupons(recordList(await request<Coupon[] | { items: Coupon[] }>("/api/v1/admin/coupons?page=1&size=100", {}, { requiresAuth: true })));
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
  useEffect(() => { if (detailSection) setTab(detailSection); }, [detailSection]);
  useEffect(() => {
    if (isRestoring || !isAuthenticated || !accountPermissions?.includes("dashboard.read")) return;
    let current = true;
    void request<DashboardData>("/api/v1/admin/dashboard", {}, { requiresAuth: true }).then((summary) => { if (current) setNavSummary(summary); }).catch(() => undefined);
    return () => { current = false; };
  }, [isRestoring, isAuthenticated, accountPermissions, request, tab]);
  const navCounts: Partial<Record<Tab, number>> = (() => {
    const summary = dashboard ?? navSummary;
    if (!summary) return {};
    const toPrepare = summary.ordersByStatus.filter((row) => row.status === "processing" || row.status === "paid_stock_review").reduce((total, row) => total + row.count, 0);
    return { orders: toPrepare, stock: summary.lowStock?.length ?? 0, contacts: summary.pending?.contacts ?? 0, reviews: summary.pending?.reviews ?? 0 };
  })();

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
        const hiddenSection = !formTab && new URLSearchParams(window.location.search).get("section") === "commerce" && canAccessAdminTab("commerce", result.permissions);
        if (hiddenSection) setTab("commerce");
        else if (available) setTab((active) => canAccessAdminTab(active, result.permissions) ? active : available);
      })
      .catch(() => { if (current) setAccountPermissions([]); });
    return () => { current = false; };
  }, [formTab, isAuthenticated, isRestoring, request]);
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
        return <div className="admin-nav-group" key={group.label}><p className="admin-nav-heading">{m[group.label]}</p>{visibleItems.map((key) => <button type="button" key={key} aria-current={tab === key ? "page" : undefined} onClick={() => { if (isAdminFormPage || detail) router.push(adminRootPath(pathname)); setTab(key); setError(""); setNotice(""); setSidebarOpen(false); }}><AdminNavIcon tab={key} />{m[tabMessageKey[key]]}{(navCounts[key] ?? 0) > 0 && <span className="adm-pill">{navCounts[key]}</span>}</button>)}</div>;
      })}</nav>
      <div className="admin-sidebar-footer"><Link className="admin-store-link" href={`/${locale}`}>{m.viewStore}</Link><button type="button" className="admin-signout" onClick={() => void signOut()}><span aria-hidden="true">⏻</span>{m.signOut}</button></div>
    </aside>
    <section className="admin-main-column">
      <header className="admin-topbar"><button className="admin-menu-toggle" type="button" aria-label={sidebarOpen ? m.closeAdminMenu : m.adminSections} aria-expanded={sidebarOpen} aria-controls="admin-sidebar" onClick={() => setSidebarOpen((open) => !open)}><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" /></svg></button><div><span className="admin-topbar-title">{m[tabMessageKey[tab]]}</span></div><Link href={`/${locale}`} className="admin-topbar-store">{m.viewStore}</Link></header>
      <div className="admin-content">
    {tab === "dashboard" && <div className="admin-page-heading adm-head"><div><h1>{m.dashHello}</h1><p>{m.dashHelloNote.replace("{date}", new Intl.DateTimeFormat(locale, { weekday: "long", day: "numeric", month: "long" }).format(new Date()))}</p></div>{accountPermissions?.includes("catalog.manage") && <button type="button" className="button button-primary" onClick={() => router.push(adminResourceFormPath(pathname, "products", "new"))}>+ {m.quickAddProduct}</button>}</div>}
    {error && tab !== "dashboard" && <p role="alert" className="form-status">{error}</p>}{notice && <p role="status" className="form-success">{notice}</p>}
    {isAdminFormPage && <Link className="admin-form-return" href={adminRootPath(pathname)}>{m.adminBackToList}</Link>}
    {loading ? <p className="admin-loading-inline">{m.loading}</p> : <div className="admin-workspace" data-admin-tab={tab}>
      {tab === "dashboard" && dashboard && <DashboardManager data={dashboard} locale={locale} m={m} canManageCatalog={accountPermissions?.includes("catalog.manage") === true} canViewOrders={accountPermissions?.some((permission) => permission === "orders.read" || permission === "orders.manage") === true} onCreateProduct={() => router.push(adminResourceFormPath(pathname, "products", "new"))} onOpenProduct={(id) => router.push(adminResourceFormPath(pathname, "products", id))} onNavigate={(target) => { if (isAdminFormPage) router.push(adminRootPath(pathname)); setTab(target); setError(""); setNotice(""); }} />}
      {tab === "dashboard" && !dashboard && error && <section className="admin-dashboard-state" role="alert"><h2>{m.adminDashboard}</h2><p>{error}</p>{dashboardAccessDenied && <p>{m.adminDashboardPermissionHint}</p>}<button type="button" className="admin-dashboard-retry" disabled={loading} onClick={() => void load("dashboard")}>{loading ? m.loading : m.retry}</button></section>}
      {tab === "dashboard" && !dashboard && !error && <p className="admin-loading-inline" role="status">{m.loading}</p>}
      {tab === "products" && <ProductManager locale={locale} products={products} categories={categories} canManageImages={accountPermissions?.includes("catalog.manage") === true && accountPermissions.includes("media.read")} canUploadMedia={accountPermissions?.includes("media.manage") === true} showForm={isAdminFormPage} formRecord={formRecord} busy={busy} m={m} submit={submit} hasMore={hasMore} loadingMore={loadingMore} loadMore={loadMore} />}
      {tab === "stock" && <StockManager locale={locale} products={products} m={m} onUpdated={(updated) => setProducts((items) => items.map((item) => item.id === updated.id ? { ...item, stockQuantity: updated.stockQuantity } : item))} onOpenProduct={(id) => router.push(adminResourceFormPath(pathname, "products", id))} />}
      {tab === "categories" && <CategoryManager locale={locale} categories={categories} busy={busy} m={m} submit={submit} hasMore={hasMore} loadingMore={loadingMore} loadMore={loadMore} />}
    {tab === "users" && <UserAccessManager locale={locale} initialView={formSegments?.[1] === "roles" ? "roles" : formSegments?.[1] === "permissions" ? "permissions" : "members"} formRecord={formRecord} teamMembers={teamMembers} roles={roles} permissions={permissions} canAssignRoles={accountPermissions?.includes("users.assign_roles") === true} canReadRoles={accountPermissions?.includes("roles.read") === true} canManageRoles={accountPermissions?.includes("roles.manage") === true} canReadPermissions={accountPermissions?.includes("permissions.read") === true} canManagePermissions={accountPermissions?.includes("permissions.manage") === true} canReadAlerts={accountPermissions?.includes("commerce_settings.read") === true} canManageAlerts={accountPermissions?.includes("commerce_settings.manage") === true} busy={busy} m={m} submit={submit} hasMore={hasMore} loadingMore={loadingMore} loadMore={loadMore} />}
      {tab === "commerce" && <CommerceSettingsManager locale={locale} canManage={accountPermissions?.includes("commerce_settings.manage") === true} />}
      {tab === "pages" && <CmsPageManager locale={locale} pages={pages} busy={busy} m={m} submit={submit} listProps={{ hasMore, loadingMore, loadMore, m }} />}
      {tab === "faqs" && <FaqManager locale={locale} faqs={faqs} busy={busy} m={m} submit={submit} />}
      {/* A list stays mounted behind its detail page, so its tab, search and loaded rows are kept on return. */}
      {tab === "customers" && <div hidden={detail !== null}><CustomerManager customers={customers} listProps={{ hasMore, loadingMore, loadMore, m }} /></div>}
      {tab === "customers" && detailSection === "customers" && detail && <CustomerDetailPage key={detail.id} id={detail.id} locale={locale} m={m} backHref={listPath} canManage={accountPermissions?.includes("customers.manage") === true} canReadOrders={accountPermissions?.includes("orders.read") === true} onUpdated={(updated) => setCustomers((rows) => rows.map((row) => row.id === updated.id ? updated : row))} />}
      {tab === "orders" && <div hidden={detail !== null}><OrderManager locale={locale} orders={orders} listProps={{ hasMore, loadingMore, loadMore, m }} /></div>}
      {tab === "orders" && detailSection === "orders" && detail && <OrderDetailPage key={detail.id} id={detail.id} locale={locale} m={m} backHref={listPath} canManage={accountPermissions?.includes("orders.manage") === true} onUpdated={(updated) => setOrders((rows) => rows.map((row) => row.id === updated.id ? { ...row, status: updated.status } : row))} />}
      {tab === "media" && <MediaManager uploadOnly={isAdminFormPage && formRecord === "new"} media={media} m={m} refresh={() => load("media")} onUploaded={(uploaded) => setMedia((items) => [uploaded, ...items.filter((item) => item.path !== uploaded.path)])} reportError={reportAdminError} />}
      {tab === "banners" && <BannerManager banners={banners} locale={locale} canUploadMedia={accountPermissions?.includes("media.manage") === true} busy={busy} m={m} submit={submit} refresh={() => load("banners")} reportError={reportAdminError} />}
      {tab === "coupons" && <CouponManager coupons={coupons} locale={locale} busy={busy} m={m} submit={submit} />}
      {tab === "newsletter" && <div className="admin-stack"><NewsletterCampaignManager campaigns={newsletterCampaigns} locale={locale} canManage={accountPermissions?.includes("newsletter.manage") === true} busy={busy} m={m} submit={submit} reportError={reportAdminError} /><ReadOnlyRecords title={m.adminNewsletter} note={m.newsletterAdminNote} headers={[m.email, m.language, m.consentRecorded, m.unsubscribed]} empty={m.noAdminRecords} rows={newsletterRecords.map((r) => ({ id: r.id, label: r.email, cells: [r.locale.toUpperCase(), new Date(r.consentAt).toLocaleString(locale), r.unsubscribedAt ? new Date(r.unsubscribedAt).toLocaleString(locale) : m.no] }))} loadMoreProps={{ hasMore, loadingMore, loadMore, m }} resource="newsletter" action={<NewsletterSubscriberExport locale={locale} m={m} />} /></div>}
      {tab === "contacts" && <div hidden={detail !== null}><ReadOnlyRecords title={m.adminContacts} note={m.contactAdminNote} headers={[m.contactName, m.email, m.contactSubject, m.adminStatus, m.createdAt, m.message, m.moderationAction]} empty={m.noAdminRecords} rows={contactRecords.map((r) => ({ id: r.id, label: r.name, cells: [r.email, r.subject, r.status, new Date(r.createdAt).toLocaleString(locale), excerpt(r.message), <select aria-label={m.moderationAction} value={r.status} disabled={busy} onChange={(event) => void submit(`/api/v1/admin/contact-messages/${encodeURIComponent(r.id)}`, "PUT", { status: event.target.value }, m.adminSaved)}><option value="new">{m.messageStatusNew}</option><option value="read">{m.messageStatusRead}</option><option value="closed">{m.messageStatusClosed}</option></select>], viewHref: adminDetailPath(pathname, "contacts", r.id) }))} loadMoreProps={{ hasMore, loadingMore, loadMore, m }} resource="contacts" /></div>}
      {tab === "contacts" && detailSection === "contacts" && detail && <ContactDetailPage key={detail.id} id={detail.id} locale={locale} m={m} backHref={listPath} canManage={accountPermissions?.includes("contact.manage") === true} onUpdated={(updated) => setContactRecords((rows) => rows.map((row) => row.id === updated.id ? updated : row))} />}
      {tab === "reviews" && <div hidden={detail !== null}><ReadOnlyRecords title={m.adminReviews} note={m.reviewAdminNote} headers={[m.reviewTitleColumn, m.reviewContent, m.rating, m.adminStatus, m.createdAt, m.moderationAction]} empty={m.noAdminRecords} rows={reviewRecords.map((r) => ({ id: r.id, label: r.title || "—", cells: [excerpt(r.content), r.rating, r.status, new Date(r.createdAt).toLocaleString(locale), <select aria-label={m.moderationAction} value={r.status} disabled={busy} onChange={(event) => void submit(`/api/v1/admin/reviews/${encodeURIComponent(r.id)}`, "PUT", { status: event.target.value }, m.adminSaved)}><option value="pending">{m.reviewStatusPending}</option><option value="approved">{m.reviewStatusApproved}</option><option value="rejected">{m.reviewStatusRejected}</option></select>], viewHref: adminDetailPath(pathname, "reviews", r.id) }))} loadMoreProps={{ hasMore, loadingMore, loadMore, m }} resource="reviews" /></div>}
      {tab === "reviews" && detailSection === "reviews" && detail && <ReviewDetailPage key={detail.id} id={detail.id} locale={locale} m={m} backHref={listPath} canManage={accountPermissions?.includes("reviews.manage") === true} onUpdated={(updated) => setReviewRecords((rows) => rows.map((row) => row.id === updated.id ? updated : row))} />}
    </div>}
      </div>
    </section>
  </main>;
}

/** Short preview for a list; the full text is on the detail page. */
function excerpt(text: string): string {
  return text.length > 120 ? `${text.slice(0, 120).trimEnd()}…` : text;
}

export const tabMessageKey: Record<Tab, keyof Copy> = { dashboard: "adminDashboard", stock: "adminStock", products: "adminProducts", categories: "adminCategories", roles: "adminRoles", permissions: "adminPermissions", users: "adminSettings", commerce: "commerceSettings", pages: "adminContentPages", faqs: "adminFaqs", customers: "adminCustomers", orders: "adminOrders", media: "adminMedia", banners: "adminBanners", coupons: "adminCoupons", newsletter: "adminNewsletter", contacts: "adminContacts", reviews: "adminReviews" };

export function AdminNavIcon({ tab }: { tab: Tab }) {
  const shared = { fill: "none", stroke: "currentColor", strokeWidth: 1.7, strokeLinecap: "round" as const, strokeLinejoin: "round" as const };
  const icon: Record<Tab, ReactNode> = {
    stock: <><path d="M3 7l9-4 9 4-9 4z"/><path d="M3 7v10l9 4 9-4V7"/><path d="M12 11v10"/></>,
    dashboard: <><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="4" rx="1"/><rect x="14" y="10" width="7" height="11" rx="1"/><rect x="3" y="13" width="7" height="8" rx="1"/></>,
    products: <><path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z"/><path d="m4.5 7.5 7.5 4 7.5-4M12 12v9"/></>,
    categories: <><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></>,
    roles: <><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/></>,
    permissions: <><circle cx="8" cy="15" r="4"/><path d="m11 12 8-8 3 3-3 3h-3v3h-3"/></>,
    users: <><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/></>,
    commerce: <><path d="M4 7h16l1 14H3L4 7Z"/><path d="M8 7V5a4 4 0 0 1 8 0v2M8 12h8"/></>,
    pages: <><path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 13h7M9 17h7"/></>,
    faqs: <><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8A8.5 8.5 0 0 1 12.5 20a8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7A8.4 8.4 0 0 1 4 11.5 8.5 8.5 0 0 1 8.7 4a8.4 8.4 0 0 1 3.8-.9h.5A8.5 8.5 0 0 1 21 11v.5Z"/><path d="M9.5 9a2.5 2.5 0 0 1 5 0c0 1.5-2.5 2-2.5 3.5M12 16h.01"/></>,
    customers: <><circle cx="9" cy="8" r="4"/><path d="M2 21v-2a7 7 0 0 1 14 0v2M16 4a4 4 0 0 1 0 8M18 14a6 6 0 0 1 4 5v2"/></>,
    orders: <><path d="M3 3h2l2.5 12h11l2-8H6"/><circle cx="9" cy="19" r="1"/><circle cx="18" cy="19" r="1"/></>,
    media: <><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></>,
    banners: <><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 10v10"/></>,
    coupons: <><path d="M3 8a2 2 0 0 0 0 4 2 2 0 0 1 0 4v4h18v-4a2 2 0 0 1 0-4 2 2 0 0 0 0-4V4H3v4Z"/><path d="m9 9 6 6M15 9h.01M9 15h.01"/></>,
    newsletter: <><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></>,
    contacts: <><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8A8.5 8.5 0 0 1 12.5 20a8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7A8.4 8.4 0 0 1 4 11.5 8.5 8.5 0 0 1 12.5 3h.5a8.5 8.5 0 0 1 8 8v.5Z"/></>,
    reviews: <><path d="m12 3 2.7 5.5 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1-4.4-4.3 6.1-.9L12 3Z"/></>,
  };
  return <svg className="admin-nav-icon" viewBox="0 0 24 24" aria-hidden="true" {...shared}>{icon[tab]}</svg>;
}
