/** Sections of the administration, and the rights each one needs. The API checks them again on every request. */
export type Tab = "dashboard" | "stock" | "products" | "categories" | "users" | "commerce" | "pages" | "faqs" | "customers" | "orders" | "media" | "banners" | "coupons" | "newsletter" | "contacts" | "reviews";

/** Rights needed to open a section: all of them. */
const viewCodes: Record<Exclude<Tab, "users">, string[]> = {
  dashboard: ["dashboard.read"], orders: ["orders.read"],
  products: ["catalog.read"], categories: ["catalog.read"], stock: ["catalog.read", "catalog.manage"],
  customers: ["customers.read"], contacts: ["contact.read"], reviews: ["reviews.read"],
  pages: ["content.read"], faqs: ["content.read"], banners: ["content.read"],
  media: ["media.read"], coupons: ["coupons.read"], newsletter: ["newsletter.read"], commerce: ["commerce_settings.read"],
};

/** Right needed to change something in a section. "users" checks its own tabs. */
const manageCode: Partial<Record<Tab, string>> = {
  orders: "orders.manage", products: "catalog.manage", categories: "catalog.manage", stock: "catalog.manage",
  customers: "customers.manage", contacts: "contact.manage", reviews: "reviews.manage",
  pages: "content.manage", faqs: "content.manage", banners: "content.manage",
  media: "media.manage", coupons: "coupons.manage", newsletter: "newsletter.manage", commerce: "commerce_settings.manage",
};

export function canAccessAdminTab(tab: Tab, permissions: string[]): boolean {
  if (tab === "users") return ["roles.read", "commerce_settings.read", "activity.read"].some((code) => permissions.includes(code));
  return viewCodes[tab].every((code) => permissions.includes(code));
}

export function canManageAdminTab(tab: Tab, permissions: string[]): boolean {
  const code = manageCode[tab];
  return code === undefined || permissions.includes(code);
}

/** Whether the shop menu shows the link to the administration. */
export function canOpenAdmin(permissions: string[]): boolean {
  return ([...Object.keys(viewCodes), "users"] as Tab[]).some((tab) => canAccessAdminTab(tab, permissions));
}
