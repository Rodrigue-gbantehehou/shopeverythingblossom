import { notFound } from "next/navigation";
import { adminDetailSections } from "@/lib/admin-sections";

/** The admin console of the layout draws the page; this route gives each record its own address. */
export default async function AdminRecordRoute({ params }: { params: Promise<{ section: string; id: string }> }) {
  const { section, id } = await params;
  if (!(adminDetailSections as readonly string[]).includes(section) || !/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i.test(id)) notFound();
  return null;
}
