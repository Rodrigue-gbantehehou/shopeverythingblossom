import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { RegisterScreen } from "@/components/register-screen";
import { getMessages, isLocale } from "@/lib/i18n";

export async function generateMetadata({ params }: { params: Promise<{ locale: string }> }): Promise<Metadata> {
  const { locale } = await params;
  if (!isLocale(locale)) return { title: "Not found" };
  return { title: getMessages(locale).registrationPage, robots: { index: false, follow: false } };
}

export default async function RegisterPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  return <RegisterScreen locale={locale} />;
}
