"use client";

import Link from "next/link";
import type { ReactNode } from "react";
import { useEffect, useState } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { useSession } from "@/lib/session";
import { AddressBook } from "@/components/address-book";
import { WishlistScreen } from "@/components/wishlist-screen";
import { AccountOrdersScreen } from "@/components/account-orders-screen";
import { AccountPasswordScreen, AccountProfileScreen } from "@/components/account-profile-screen";
import styles from "./account-dashboard.module.css";

function AccountIcon({ kind }: { kind: "profile" | "address" | "orders" | "wishlist" | "settings" | "logout" }) {
  const paths: Record<typeof kind, ReactNode> = {
    profile: <><circle cx="12" cy="8" r="3.5" /><path d="M5 20c.7-3 3.2-4.5 7-4.5s6.3 1.5 7 4.5" /></>,
    address: <><path d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1 1 14 0Z" /><circle cx="12" cy="10" r="2" /></>,
    orders: <><path d="M6 3h9l4 4v14H6z" /><path d="M14 3v5h5M9 13h7M9 17h7" /></>,
    wishlist: <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8Z" />,
    settings: <><circle cx="12" cy="12" r="3" /><path d="m19.4 15 .1.1a1.7 1.7 0 1 1-2.4 2.4l-.1-.1a1.7 1.7 0 0 0-2.9 1.2v.2a1.7 1.7 0 1 1-3.4 0v-.2a1.7 1.7 0 0 0-2.9-1.2l-.1.1a1.7 1.7 0 1 1-2.4-2.4l.1-.1a1.7 1.7 0 0 0-1.2-2.9H4a1.7 1.7 0 1 1 0-3.4h.2a1.7 1.7 0 0 0 1.2-2.9l-.1-.1a1.7 1.7 0 1 1 2.4-2.4l.1.1a1.7 1.7 0 0 0 2.9-1.2V2a1.7 1.7 0 1 1 3.4 0v.2a1.7 1.7 0 0 0 2.9 1.2l.1-.1a1.7 1.7 0 1 1 2.4 2.4l-.1.1a1.7 1.7 0 0 0 1.2 2.9h.2a1.7 1.7 0 1 1 0 3.4h-.2a1.7 1.7 0 0 0-1.2 2.9Z" /></>,
    logout: <><path d="M10 17l5-5-5-5M15 12H3" /><path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7" /></>,
  };
  return <svg className={styles.icon} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{paths[kind]}</svg>;
}

export type AccountTab = "profile" | "addresses" | "orders" | "wishlist" | "settings";

export function AccountTabs({ locale, active, onSelect }: { locale: Locale; active: AccountTab; onSelect: (tab: AccountTab) => void }) {
  const m = getMessages(locale);
  const { signOut } = useSession();
  const items = [
    { id: "profile" as const, label: m.profile, icon: "profile" as const },
    { id: "addresses" as const, label: m.addressBook, icon: "address" as const },
    { id: "orders" as const, label: m.orderHistory, icon: "orders" as const },
    { id: "wishlist" as const, label: m.wishlistTitle, icon: "wishlist" as const },
    { id: "settings" as const, label: m.settings, icon: "settings" as const },
  ];
  return <aside className={styles.sidebar} aria-label={m.account}>
    <div className={styles.identity}><span className={styles.avatar}><AccountIcon kind="profile" /></span><div><p className={styles.identityTitle}>{m.accountOverview}</p><p className={styles.identityCaption}>{m.accountOverviewDescription}</p></div></div>
    <nav className={styles.navigation} role="tablist" aria-label={m.account}>
      {items.map((item) => <button key={item.id} id={`account-tab-${item.id}`} type="button" role="tab" aria-selected={active === item.id} aria-controls="account-tab-panel" className={`${styles.navLink}${active === item.id ? ` ${styles.navCurrent}` : ""}`} onClick={() => onSelect(item.id)}><AccountIcon kind={item.icon} /><span>{item.label}</span>{active !== item.id && <span className={styles.navChevron} aria-hidden="true">›</span>}</button>)}
      <button className={`${styles.navLink} ${styles.signOut}`} type="button" onClick={() => void signOut()}><AccountIcon kind="logout" /><span>{m.signOut}</span></button>
    </nav>
  </aside>;
}

export function AccountDashboard({ locale, initialTab = "profile" }: { locale: Locale; initialTab?: AccountTab }) {
  const m = getMessages(locale);
  const { isAuthenticated, isRestoring } = useSession();
  const [activeTab, setActiveTab] = useState<AccountTab>(initialTab);
  useEffect(() => setActiveTab(initialTab), [initialTab]);
  if (isRestoring) return <main id="main-content" className={`page-shell ${styles.loading}`} aria-busy="true"><p role="status">{m.loading}</p></main>;
  if (!isAuthenticated) return <main id="main-content" className="page-shell"><div className="catalogue-message"><p className="eyebrow">{m.account}</p><h1>{m.accountLoginRequired}</h1><p>{m.signInDescription}</p><Link className="button button-primary" href={`/${locale}/account/login`}>{m.signIn}</Link></div></main>;

  return <main id="main-content" className={`page-shell ${styles.accountPage}`}>
    <p className={`eyebrow ${styles.eyebrow}`}>{m.account}</p>
    <h1 className={styles.pageTitle}>{m.accountOverview}</h1>
    <div className={styles.layout}>
      <AccountTabs locale={locale} active={activeTab} onSelect={setActiveTab} />
      <section id="account-tab-panel" role="tabpanel" aria-labelledby={`account-tab-${activeTab}`} className={styles.content}>
        {activeTab === "profile" ? <AccountProfileScreen locale={locale} /> : activeTab === "addresses" ? <AddressBook locale={locale} embedded /> : activeTab === "orders" ? <AccountOrdersScreen locale={locale} embedded /> : activeTab === "wishlist" ? <WishlistScreen locale={locale} embedded /> : <AccountPasswordScreen locale={locale} />}
      </section>
    </div>
  </main>;
}
