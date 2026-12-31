"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import Link from "next/link";
import type { Locale } from "@/lib/i18n";
import { getMessages } from "@/lib/i18n";
import { AuthScreenShell } from "@/components/auth-screen-shell";
import styles from "@/components/auth-screen.module.css";
import { ApiRequestError, useSession } from "@/lib/session";

export function VerifyEmailScreen({ locale }: { locale: Locale }) {
  const messages = getMessages(locale);
  const { request } = useSession();
  const [token, setToken] = useState<string | null>(null);
  const [status, setStatus] = useState<"idle" | "busy" | "success" | "invalid" | "failed" | "requested">("idle");
  const [email, setEmail] = useState("");
  const tokenRead = useRef(false);

  useEffect(() => {
    // React runs effects twice in development: the token leaves the address bar on the first pass.
    if (tokenRead.current) return;
    tokenRead.current = true;
    const fragment = new URLSearchParams(window.location.hash.slice(1));
    setToken(fragment.get("token"));
    window.history.replaceState(null, "", window.location.pathname);
  }, []);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (status === "busy") return;
    setStatus("busy");
    try {
      if (token) {
        await request<{ verified: boolean }>(`/api/v1/auth/verify-email?lang=${locale}`, {
          method: "POST",
          body: JSON.stringify({ token }),
        });
        setStatus("success");
        setToken(null);
      } else {
        await request<{ accepted: boolean }>(`/api/v1/auth/verify-email/request?lang=${locale}`, {
          method: "POST",
          body: JSON.stringify({ email }),
        });
        setStatus("requested");
      }
    } catch (error) {
      if (error instanceof ApiRequestError && error.status === 422 && token) {
        setToken(null);
        setStatus("invalid");
      } else {
        setStatus("failed");
      }
    }
  }

  return (
    <AuthScreenShell locale={locale} imageAlt={messages.authProductImageAlt} visualTitle={messages.authVisualTitle} visualDescription={messages.authVisualDescription}>
      <p className={styles.formEyebrow}>{messages.account}</p>
      <h1>{messages.verifyEmailTitle}</h1>
      <p className={styles.formDescription}>{messages.verifyEmailDescription}</p>
      <form className={styles.form} onSubmit={submit} aria-busy={status === "busy"}>
        {status === "success" && <p className={styles.status} role="status">{messages.verifyEmailSuccess}</p>}
        {status === "requested" && <p className={styles.status} role="status">{messages.verificationRequestAccepted}</p>}
        {status === "invalid" && <p className={styles.status} role="alert">{messages.verifyEmailInvalid}</p>}
        {status === "failed" && <p className={styles.status} role="alert">{token ? messages.verifyEmailFailed : messages.verificationRequestFailed}</p>}
        {token && status !== "success" && <button className={styles.submit} type="submit" disabled={status === "busy"}>{status === "busy" ? messages.verifyEmailWorking : messages.verifyEmailAction}</button>}
        {!token && status !== "success" && (
          <>
            <h2>{messages.resendVerificationTitle}</h2>
            <p className={styles.formDescription}>{messages.resendVerificationDescription}</p>
            <label className={styles.field} htmlFor="verification-email">{messages.email}
              <input id="verification-email" name="email" type="email" autoComplete="email" required value={email} onChange={(event) => setEmail(event.target.value)} disabled={status === "busy" || status === "requested"} />
            </label>
            <button className={styles.submit} type="submit" disabled={status === "busy" || status === "requested"}>{status === "busy" ? messages.loading : messages.sendVerificationLink}</button>
          </>
        )}
      </form>
      <p className={styles.switchPrompt}><Link href={`/${locale}/account/login`}>{messages.backToSignIn}</Link></p>
    </AuthScreenShell>
  );
}
