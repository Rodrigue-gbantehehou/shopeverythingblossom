/** Admin sections whose records have a read-only page at /admin/{section}/{id}. */
export const adminDetailSections = ["orders", "customers", "contacts", "reviews"] as const;

export type AdminDetailSection = (typeof adminDetailSections)[number];

export function adminDetailFromPath(pathname: string): { section: AdminDetailSection; id: string } | null {
  const [, section, id] = pathname.match(/\/admin\/([^/]+)\/([^/]+)$/) ?? [];
  const known = adminDetailSections.find((item) => item === section);
  return known && id ? { section: known, id } : null;
}
