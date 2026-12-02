"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { AuthScreenShell } from "@/components/auth-screen-shell";
import styles from "@/components/auth-screen.module.css";
import { useSession } from "@/lib/session";

export function RegisterScreen({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const [password, setPassword] = useState("");
  const [passwordConfirmation, setPasswordConfirmation] = useState("");
  const [status, setStatus] = useState<"accepted" | "failed" | null>(null);
  const [busy, setBusy] = useState(false);
  const { request } = useSession();

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (password !== passwordConfirmation) {
      setStatus("failed");
      return;
    }
    setStatus(null);
    setBusy(true);
    const form = event.currentTarget;
    const formData = new FormData(form);
    try {
      await request<{ accepted: boolean; status: string }>(`/api/v1/auth/register?lang=${locale}`, {
        method: "POST",
        body: JSON.stringify({ email: String(formData.get("email") ?? ""), password }),
      });
      setStatus("accepted");
      form.reset();
      setPassword("");
      setPasswordConfirmation("");
    } catch {
      setStatus("failed");
    } finally {
      setBusy(false);
    }
  }

  return (
    <AuthScreenShell
      locale={locale}
      imageAlt={messages.authProductImageAlt}
      visualTitle={messages.authVisualTitle}
      visualDescription={messages.authVisualDescription}
    >
      <p className={styles.formEyebrow}>{messages.account}</p>
      <h1>{messages.registrationPage}</h1>
      <p className={styles.formDescription}>{messages.registrationDescription}</p>

      <form className={styles.form} onSubmit={submit}>
        <label className={styles.field} htmlFor="register-email">
          {messages.email}
          <input id="register-email" name="email" type="email" autoComplete="email" required disabled={busy || status === "accepted"} />
        </label>
        <label className={styles.field} htmlFor="register-password">
          {messages.password}
          <input id="register-password" name="password" type="password" autoComplete="new-password" minLength={8} required value={password} onChange={(event) => setPassword(event.target.value)} disabled={busy || status === "accepted"} />
        </label>
        <label className={styles.field} htmlFor="register-password-confirmation">
          {messages.confirmPassword}
          <input id="register-password-confirmation" name="passwordConfirmation" type="password" autoComplete="new-password" minLength={8} required value={passwordConfirmation} onChange={(event) => setPasswordConfirmation(event.target.value)} disabled={busy || status === "accepted"} />
        </label>
        {status === "accepted" && <p className={styles.status} role="status">{messages.registrationAccepted}</p>}
        {status === "failed" && <p className={styles.status} role="alert">{password !== passwordConfirmation ? messages.passwordsDoNotMatch : messages.registrationFailed}</p>}
        <button className={styles.submit} type="submit" disabled={busy || status === "accepted"}>{busy ? messages.loading : messages.createAccount}</button>
      </form>
      {status === "accepted" && <p className={styles.switchPrompt}><Link href={`/${locale}/verify-email`}>{messages.sendVerificationLink}</Link></p>}

      <p className={styles.switchPrompt}>
        {messages.haveAccountPrompt} <Link href={`/${locale}/account/login`}>{messages.signIn}</Link>
      </p>
    </AuthScreenShell>
  );
}
