import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { ForgotPasswordScreen } from "@/components/forgot-password-screen";
import { getMessages, isLocale, type Locale } from "@/lib/i18n";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }): Promise<Metadata> {
  const { locale: value } = await params;
  const locale: Locale = isLocale(value) ? value : "en";
  return { title: getMessages(locale).passwordRecoveryPage, robots: { index: false, follow: false } };
}

export default async function ForgotPasswordPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  return <ForgotPasswordScreen locale={locale} />;
}
