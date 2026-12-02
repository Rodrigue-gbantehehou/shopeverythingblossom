"use client";

import { useEffect, useState, type FormEvent } from "react";
import Link from "next/link";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { AuthScreenShell } from "@/components/auth-screen-shell";
import { ApiRequestError, useSession } from "@/lib/session";
import styles from "@/components/auth-screen.module.css";

export function ResetPasswordScreen({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const [submitted, setSubmitted] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<"token" | "request" | null>(null);
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [mismatch, setMismatch] = useState(false);
  const [token, setToken] = useState<string | null>(null);
  const { request } = useSession();

  useEffect(() => {
    const fragment = new URLSearchParams(window.location.hash.slice(1));
    setToken(fragment.get("token"));
    window.history.replaceState(null, "", window.location.pathname);
  }, []);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (password !== confirmation) {
      setMismatch(true);
      setSubmitted(false);
      return;
    }
    setMismatch(false);
    setError(null);
    if (!token) {
      setError("token");
      return;
    }
    setBusy(true);
    try {
      await request<{ reset: boolean }>(`/api/v1/auth/reset-password?lang=${locale}`, {
        method: "POST",
        body: JSON.stringify({ token, password }),
      });
      setSubmitted(true);
    } catch (reason) {
      setError(reason instanceof ApiRequestError && reason.status === 422 ? "token" : "request");
    } finally {
      setBusy(false);
    }
  }

  return (
    <AuthScreenShell locale={locale} imageAlt={messages.authProductImageAlt} visualTitle={messages.authVisualTitle} visualDescription={messages.authVisualDescription}>
      <p className={styles.formEyebrow}>{messages.passwordRecoveryPage}</p>
      <h1>{messages.resetPasswordTitle}</h1>
      <p className={styles.formDescription}>{messages.resetPasswordDescription}</p>
      <form className={styles.form} onSubmit={submit}>
        <label className={styles.field} htmlFor="new-password">
          {messages.password}
          <input id="new-password" name="password" type="password" autoComplete="new-password" minLength={8} required value={password} onChange={(event) => setPassword(event.target.value)} disabled={busy || submitted} />
        </label>
        <label className={styles.field} htmlFor="confirm-new-password">
          {messages.confirmPassword}
          <input id="confirm-new-password" name="passwordConfirmation" type="password" autoComplete="new-password" minLength={8} required value={confirmation} onChange={(event) => setConfirmation(event.target.value)} disabled={busy || submitted} />
        </label>
        {mismatch && <p className={styles.status} role="alert">{messages.passwordsDoNotMatch}</p>}
        {error === "token" && <p className={styles.status} role="alert">{messages.resetPasswordTokenInvalid}</p>}
        {error === "request" && <p className={styles.status} role="alert">{messages.resetPasswordFailed}</p>}
        {submitted && <p className={styles.status} role="status">{messages.resetPasswordSuccess}</p>}
        <button className={styles.submit} type="submit" disabled={busy || submitted || !token}>{busy ? messages.loading : messages.resetPasswordTitle}</button>
      </form>
      <p className={styles.switchPrompt}><Link href={`/${locale}/account/login`}>{messages.backToSignIn}</Link></p>
    </AuthScreenShell>
  );
}
