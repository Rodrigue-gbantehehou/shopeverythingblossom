import Link from "next/link";
import { notFound } from "next/navigation";
import { getMessages, isLocale } from "@/lib/i18n";

export default async function CheckoutPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const messages = getMessages(locale);

  return (
    <main id="main-content" className="page-shell">
      <section className="catalogue-message">
        <p className="eyebrow">{messages.checkout}</p>
        <h1>{messages.checkoutUnavailable}</h1>
        <p>{messages.checkoutExplanation}</p>
        <Link className="text-link" href={`/${locale}/cart`}>{messages.cartTitle}</Link>
      </section>
    </main>
  );
}
