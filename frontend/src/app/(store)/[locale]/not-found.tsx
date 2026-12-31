import type { Metadata } from "next";
import { NotFoundScreen } from "@/components/not-found-screen";
import { getMessages, isLocale } from "@/lib/i18n";

export async function generateMetadata({ params }: { params: Promise<{ locale?: string }> }): Promise<Metadata> {
  const { locale = "en" } = await params;
  return { title: getMessages(isLocale(locale) ? locale : "en").notFoundTitle.replace(/\.$/, "") };
}

export default function LocalizedNotFound() {
  return <NotFoundScreen />;
}
