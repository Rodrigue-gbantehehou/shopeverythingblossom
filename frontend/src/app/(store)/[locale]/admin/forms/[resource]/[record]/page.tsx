import { notFound } from "next/navigation";

const formResources = new Set([
  "products", "categories", "variants", "inventory", "markets",
  "roles", "permissions", "users", "pages", "faqs", "media", "banners", "coupons",
  "promotions", "newsletter",
]);

export default async function AdminFormRoute({ params }: { params: Promise<{ resource: string; record: string }> }) {
  const { resource, record } = await params;
  if (!formResources.has(resource) || (record !== "new" && record !== "edit" && !/^[0-9a-f-]{36}$/i.test(record))) notFound();
  return null;
}
