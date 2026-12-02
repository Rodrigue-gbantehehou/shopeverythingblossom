"use client";

import { useState, type FormEvent } from "react";
import Link from "next/link";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { AuthScreenShell } from "@/components/auth-screen-shell";
import { useSession } from "@/lib/session";
import styles from "@/components/auth-screen.module.css";

export function ForgotPasswordScreen({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const { request } = useSession();
  const [email, setEmail] = useState("");
  const [submitted, setSubmitted] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError(false);
    try {
      await request<{ accepted: boolean }>(`/api/v1/auth/forgot-password?lang=${locale}`, {
        method: "POST",
        body: JSON.stringify({ email }),
      });
      setSubmitted(true);
    } catch {
      setError(true);
    } finally {
      setBusy(false);
    }
  }

  return (
    <AuthScreenShell locale={locale} imageAlt={messages.authProductImageAlt} visualTitle={messages.authVisualTitle} visualDescription={messages.authVisualDescription}>
      <p className={styles.formEyebrow}>{messages.passwordRecoveryPage}</p>
      <h1>{messages.forgotPasswordTitle}</h1>
      <p className={styles.formDescription}>{messages.forgotPasswordDescription}</p>
      <form className={styles.form} onSubmit={submit}>
        <label className={styles.field} htmlFor="recovery-email">
          {messages.email}
          <input id="recovery-email" name="email" type="email" autoComplete="email" required value={email} onChange={(event) => setEmail(event.target.value)} disabled={busy || submitted} />
        </label>
        {submitted && <p className={styles.status} role="status">{messages.resetLinkSent}</p>}
        {error && <p className={styles.status} role="alert">{messages.resetLinkFailed}</p>}
        <button className={styles.submit} type="submit" disabled={busy || submitted}>{busy ? messages.loading : messages.sendResetLink}</button>
      </form>
      <p className={styles.switchPrompt}><Link href={`/${locale}/account/login`}>{messages.backToSignIn}</Link></p>
    </AuthScreenShell>
  );
}
