import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { VerifyEmailScreen } from "@/components/verify-email-screen";
import { getMessages, isLocale } from "@/lib/i18n";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }): Promise<Metadata> {
  const { locale: rawLocale } = await params;
  if (!isLocale(rawLocale)) return {};
  return { title: getMessages(rawLocale).verifyEmailTitle, robots: { index: false, follow: false } };
}

export default async function VerifyEmailPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale: rawLocale } = await params;
  if (!isLocale(rawLocale)) notFound();
  return <VerifyEmailScreen locale={rawLocale} />;
}
