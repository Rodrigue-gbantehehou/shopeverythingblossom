import { notFound } from "next/navigation";

/** The admin console of the layout draws the page; this route gives each order its own address. */
export default async function AdminOrderRoute({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  if (!/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i.test(id)) notFound();
  return null;
}
