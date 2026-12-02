"use client";

import { useEffect, useState } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { ApiRequestError, useSession } from "@/lib/session";
import styles from "./account-profile-screen.module.css";

type AccountProfile = { id: string; email: string; emailVerifiedAt: string | null; createdAt: string };

export function AccountProfileScreen({ locale }: { locale: Locale }) {
  const m = getMessages(locale);
  const { request } = useSession();
  const [profile, setProfile] = useState<AccountProfile | null>(null);
  const [loading, setLoading] = useState(true);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let active = true;
    void request<AccountProfile>("/api/v1/account/profile", {}, { requiresAuth: true })
      .then((result) => { if (active) setProfile(result); })
      .catch(() => { if (active) setFailed(true); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [request]);

  if (loading) return <p role="status">{m.loading}</p>;
  if (failed || !profile) return <p className={styles.notice} role="alert">{m.requestFailed}</p>;

  return <div className={styles.profile}>
    <header><p className={styles.eyebrow}>{m.account}</p><h2>{m.profile}</h2><p>{m.accountOverviewDescription}</p></header>
    <dl className={styles.details}>
      <div><dt>{m.accountEmail}</dt><dd>{profile.email}</dd></div>
      <div><dt>{m.accountEmailVerified}</dt><dd>{profile.emailVerifiedAt ? m.accountVerified : m.accountUnverified}</dd></div>
      <div><dt>{m.accountCreated}</dt><dd>{new Intl.DateTimeFormat(locale, { dateStyle: "medium" }).format(new Date(profile.createdAt))}</dd></div>
    </dl>
    <p className={styles.note}>{m.accountFeatureUnavailable}</p>
  </div>;
}

export function AccountPasswordScreen({ locale }: { locale: Locale }) {
  const m = getMessages(locale);
  const { request, signOut } = useSession();
  const [currentPassword, setCurrentPassword] = useState("");
  const [newPassword, setNewPassword] = useState("");
  const [confirmPassword, setConfirmPassword] = useState("");
  const [working, setWorking] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setMessage(""); setError("");
    if (newPassword !== confirmPassword) { setError(m.passwordsDoNotMatch); return; }
    setWorking(true);
    try {
      await request("/api/v1/account/password", { method: "PATCH", body: JSON.stringify({ currentPassword, newPassword }) }, { requiresAuth: true });
      setCurrentPassword(""); setNewPassword(""); setConfirmPassword(""); setMessage(m.passwordUpdated);
      await signOut();
    } catch (reason) {
      setError(reason instanceof ApiRequestError && reason.code === "current_password_invalid" ? m.passwordChangeFailed : m.requestFailed);
    } finally { setWorking(false); }
  }

  return <div className={styles.profile}>
    <header><p className={styles.eyebrow}>{m.account}</p><h2>{m.settings}</h2><p>{m.accountOverviewDescription}</p></header>
    <form className={styles.passwordForm} onSubmit={submit}>
      <h3>{m.changePasswordTitle}</h3>
      <label className="field-label"><span>{m.currentPassword}</span><input type="password" autoComplete="current-password" required maxLength={4096} value={currentPassword} onChange={(event) => setCurrentPassword(event.target.value)} /></label>
      <label className="field-label"><span>{m.newPassword}</span><input type="password" autoComplete="new-password" required minLength={8} maxLength={4096} value={newPassword} onChange={(event) => setNewPassword(event.target.value)} /></label>
      <label className="field-label"><span>{m.confirmNewPassword}</span><input type="password" autoComplete="new-password" required minLength={8} maxLength={4096} value={confirmPassword} onChange={(event) => setConfirmPassword(event.target.value)} /></label>
      {error && <p className={styles.notice} role="alert">{error}</p>}
      {message && <p className={styles.success} role="status">{message}</p>}
      <button className="button button-primary" type="submit" disabled={working}>{working ? m.loading : m.saveChanges}</button>
    </form>
  </div>;
}
