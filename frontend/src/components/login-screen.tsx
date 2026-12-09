"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";
import { useRouter } from "next/navigation";
import { getMessages, type Locale } from "@/lib/i18n";
import { ApiRequestError, useSession } from "@/lib/session";
import { AuthScreenShell } from "@/components/auth-screen-shell";
import { PasswordVisibilityInput } from "@/components/password-visibility-input";
import styles from "@/components/auth-screen.module.css";

export function LoginScreen({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const router = useRouter();
  const { signIn, isRestoring } = useSession();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    try {
      await signIn(email, password);
      router.replace(`/${locale}/account`);
    } catch (reason) {
      setError(reason instanceof ApiRequestError && reason.status === 401 ? messages.invalidCredentials : messages.loginUnavailable);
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
      <p className={styles.formEyebrow}>{messages.signIn}</p>
      <h1>{messages.signInTitle}</h1>
      <p className={styles.formDescription}>{messages.signInDescription}</p>

      <form className={styles.form} onSubmit={submit} aria-busy={busy || isRestoring}>
        <label className={styles.field} htmlFor="login-email">
          {messages.email}
          <input id="login-email" type="email" autoComplete="email" required value={email} onChange={(event) => setEmail(event.target.value)} />
        </label>
        <div className={styles.field}>
          <label htmlFor="login-password">{messages.password}</label>
          <PasswordVisibilityInput id="login-password" autoComplete="current-password" required value={password} onChange={(event) => setPassword(event.target.value)} showLabel={messages.showPassword} hideLabel={messages.hidePassword} />
        </div>
        {error && <p className={styles.status} role="alert">{error}</p>}
        <button className={styles.submit} type="submit" disabled={busy || isRestoring}>
          {busy || isRestoring ? messages.loading : messages.signIn}
        </button>
      </form>

      <p className={styles.switchPrompt}>
        <Link href={`/${locale}/forgot-password`}>{messages.passwordRecoveryPage}</Link>
      </p>

      <p className={styles.switchPrompt}>
        {messages.noAccountPrompt} <Link href={`/${locale}/register`}>{messages.registrationPage}</Link>
      </p>
    </AuthScreenShell>
  );
}
