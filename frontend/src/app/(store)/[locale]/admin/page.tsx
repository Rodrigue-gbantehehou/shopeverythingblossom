import { notFound } from "next/navigation";
import { AdminConsole } from "@/components/admin-console";
import { isLocale, type Locale } from "@/lib/i18n";

export default async function AdminPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  return <AdminConsole locale={locale as Locale} />;
}
