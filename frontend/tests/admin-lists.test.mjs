/* A list of the administration never contains the form of its records: the form only exists on /admin/forms/…
 * Run with: npm test */
import "./tsx-loader.mjs";
import assert from "node:assert/strict";
import { readdirSync, readFileSync } from "node:fs";
import path from "node:path";
import test from "node:test";
import { createElement } from "react";
import { renderToStaticMarkup } from "react-dom/server";

const { AdminCanManage } = await import("../src/components/admin/shared.tsx");
const { getMessages } = await import("../src/lib/i18n.ts");
const { ProductManager, CategoryManager } = await import("../src/components/admin/catalog.tsx");
const { CmsPageManager, FaqManager, NewsletterCampaignManager } = await import("../src/components/admin/content.tsx");
const { BannerManager, MediaManager } = await import("../src/components/admin/media.tsx");
const { CouponManager } = await import("../src/components/admin/sales.tsx");

const id = "0190a000-0000-7000-8000-000000000001";
const row = { id, slug: "fictif", key: "fictif", code: "FICTIF", name: "Fictif", active: true, published: true, position: 0, imagePath: "/media/fictif.webp", categories: [], images: [], usageCount: 0, discountValue: 10, discountType: "percent", kind: "message", translations: { en: { name: "Fictif", title: "Fictif", question: "Fictif", heading: "Fictif", label: "Fictif", subject: "Fictif", body: "Fictif" } } };
const sections = {
  products: [ProductManager, { products: [row], categories: [], canManageImages: false, canUploadMedia: false }],
  categories: [CategoryManager, { categories: [row] }],
  pages: [CmsPageManager, { pages: [row] }],
  faqs: [FaqManager, { faqs: [row] }],
  newsletter: [NewsletterCampaignManager, { campaigns: [row], canManage: true }],
  banners: [BannerManager, { banners: [row], canUploadMedia: false }],
  coupons: [CouponManager, { coupons: [row] }],
  media: [MediaManager, { media: [] }],
};

function render(resource, locale, formRecord) {
  globalThis.testPathname = formRecord ? `/${locale}/admin/forms/${resource}/${formRecord}` : `/${locale}/admin`;
  const [Manager, props] = sections[resource];
  const m = getMessages(locale);
  const list = { hasMore: {}, loadingMore: null, loadMore() {}, m };
  return renderToStaticMarkup(createElement(AdminCanManage.Provider, { value: true }, createElement(Manager, { ...props, ...list, listProps: list, locale, busy: false, submit() {}, refresh() {}, reportError() {}, onUploaded() {}, uploadOnly: formRecord === "new", formRecord })));
}
const recordForms = (html) => (html.match(/<form\b[^>]*>/g) ?? []).filter((form) => !form.includes("admin-table-search-form"));

for (const resource of Object.keys(sections)) for (const locale of ["en", "fr"]) {
  test(`${resource} (${locale}): no form in the list, one on its own page`, () => {
    const list = render(resource, locale, null);
    assert.deepEqual(recordForms(list), []);
    assert.ok(list.includes(`href="/${locale}/admin/forms/${resource}/new"`), "Create opens the form page");
    if (resource !== "media") assert.ok(list.includes(`href="/${locale}/admin/forms/${resource}/${id}"`), "Edit opens the form page");
    assert.equal(recordForms(render(resource, locale, "new")).length, 1);
  });
}

test("a new section with a form has to be added above", () => {
  const folder = path.join(import.meta.dirname, "..", "src", "components", "admin");
  const managers = readdirSync(folder).flatMap((file) => [...readFileSync(path.join(folder, file), "utf8").matchAll(/<AdminSectionHeader [^\n]*?formResource="(\w+)"/g)].map((match) => match[1]));
  assert.deepEqual([...new Set(managers)].sort(), Object.keys(sections).sort());
});
