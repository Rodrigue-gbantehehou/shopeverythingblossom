import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { NewsletterUnsubscribeScreen } from "@/components/newsletter-unsubscribe-screen";
import { getMessages, isLocale } from "@/lib/i18n";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }): Promise<Metadata> {
  const { locale } = await params;
  if (!isLocale(locale)) return {};
  return { title: getMessages(locale).newsletterUnsubscribeTitle, robots: { index: false, follow: false } };
}

export default async function NewsletterUnsubscribePage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  return <NewsletterUnsubscribeScreen locale={locale} />;
}
