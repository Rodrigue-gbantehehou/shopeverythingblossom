"use client";

import { useEffect, useState, type FormEvent } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { ApiRequestError, useSession } from "@/lib/session";
import styles from "./account-profile-screen.module.css";
import { PasswordVisibilityInput } from "@/components/password-visibility-input";

type AccountProfile = { id: string; email: string; pendingEmail: string | null; emailVerifiedAt: string | null; createdAt: string };

export function AccountProfileScreen({ locale }: { locale: Locale }) {
  const m = getMessages(locale);
  const { request } = useSession();
  const [profile, setProfile] = useState<AccountProfile | null>(null);
  const [email, setEmail] = useState("");
  const [currentPassword, setCurrentPassword] = useState("");
  const [saving, setSaving] = useState(false);
  const [notice, setNotice] = useState("");
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let active = true;
    void request<AccountProfile>("/api/v1/account/profile", {}, { requiresAuth: true })
      .then((result) => { if (active) { setProfile(result); setEmail(result.pendingEmail ?? result.email); } })
      .catch(() => { if (active) setFailed(true); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [request]);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setSaving(true);
    setNotice("");
    setError("");
    try {
      const result = await request<{ emailChangeRequested: boolean; email: string; pendingEmail: string | null }>(`/api/v1/account/profile?lang=${locale}`, {
        method: "PATCH",
        body: JSON.stringify({ email, currentPassword }),
      }, { requiresAuth: true });
      setProfile((current) => current ? { ...current, email: result.email, pendingEmail: result.pendingEmail } : current);
      setEmail(result.pendingEmail ?? result.email);
      setCurrentPassword("");
      setNotice(result.emailChangeRequested ? m.profileEmailChangeSent.replace("{email}", result.pendingEmail ?? email) : m.profileEmailUnchanged);
    } catch (reason) {
      setError(reason instanceof ApiRequestError && reason.code === "email_already_in_use" ? m.profileEmailAlreadyUsed : reason instanceof ApiRequestError && reason.code === "current_password_invalid" ? m.profilePasswordInvalid : m.requestFailed);
    } finally {
      setSaving(false);
    }
  }

  if (loading) return <p role="status">{m.loading}</p>;
  if (failed || !profile) return <p className={styles.notice} role="alert">{m.requestFailed}</p>;

  return <div className={styles.profile}>
    <header><p className={styles.eyebrow}>{m.account}</p><h2>{m.profile}</h2><p>{m.accountOverviewDescription}</p></header>
    <dl className={styles.details}>
      <div><dt>{m.accountEmail}</dt><dd>{profile.email}</dd></div>
      <div><dt>{m.accountEmailVerified}</dt><dd>{profile.emailVerifiedAt ? m.accountVerified : m.accountUnverified}</dd></div>
      <div><dt>{m.accountCreated}</dt><dd>{new Intl.DateTimeFormat(locale, { dateStyle: "medium" }).format(new Date(profile.createdAt))}</dd></div>
    </dl>
    {profile.pendingEmail && <p className={styles.notice} role="status">{m.profileEmailChangePending.replace("{email}", profile.pendingEmail)}</p>}
    <form className={styles.emailForm} onSubmit={submit}>
      <h3>{m.profileEmailChangeTitle}</h3>
      <p>{m.profileEmailChangeDescription}</p>
      <label className="field-label"><span>{m.accountEmail}</span><input type="email" autoComplete="email" maxLength={190} required value={email} onChange={(event) => setEmail(event.target.value)} disabled={saving} /></label>
      <label className="field-label"><span>{m.profileCurrentPassword}</span><PasswordVisibilityInput autoComplete="current-password" required maxLength={4096} value={currentPassword} onChange={(event) => setCurrentPassword(event.target.value)} disabled={saving} showLabel={m.showPassword} hideLabel={m.hidePassword} /></label>
      {error && <p className={styles.notice} role="alert">{error}</p>}
      {notice && <p className={styles.success} role="status">{notice}</p>}
      <button className="button button-primary" type="submit" disabled={saving}>{saving ? m.loading : m.saveChanges}</button>
    </form>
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
      <div className="field-label"><label htmlFor="account-current-password">{m.currentPassword}</label><PasswordVisibilityInput id="account-current-password" autoComplete="current-password" required maxLength={4096} value={currentPassword} onChange={(event) => setCurrentPassword(event.target.value)} showLabel={m.showPassword} hideLabel={m.hidePassword} /></div>
      <div className="field-label"><label htmlFor="account-new-password">{m.newPassword}</label><PasswordVisibilityInput id="account-new-password" autoComplete="new-password" required minLength={8} maxLength={4096} value={newPassword} onChange={(event) => setNewPassword(event.target.value)} showLabel={m.showPassword} hideLabel={m.hidePassword} /></div>
      <div className="field-label"><label htmlFor="account-confirm-password">{m.confirmNewPassword}</label><PasswordVisibilityInput id="account-confirm-password" autoComplete="new-password" required minLength={8} maxLength={4096} value={confirmPassword} onChange={(event) => setConfirmPassword(event.target.value)} showLabel={m.showPassword} hideLabel={m.hidePassword} /></div>
      {error && <p className={styles.notice} role="alert">{error}</p>}
      {message && <p className={styles.success} role="status">{message}</p>}
      <button className="button button-primary" type="submit" disabled={working}>{working ? m.loading : m.saveChanges}</button>
    </form>
  </div>;
}
