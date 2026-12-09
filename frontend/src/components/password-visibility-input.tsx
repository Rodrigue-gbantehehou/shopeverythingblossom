"use client";

import { useState, type InputHTMLAttributes } from "react";
import styles from "./password-visibility-input.module.css";

type Props = Omit<InputHTMLAttributes<HTMLInputElement>, "type"> & {
  showLabel: string;
  hideLabel: string;
};

export function PasswordVisibilityInput({ showLabel, hideLabel, ...inputProps }: Props) {
  const [visible, setVisible] = useState(false);

  return (
    <span className={styles.control}>
      <input {...inputProps} type={visible ? "text" : "password"} />
      <button
        className={styles.toggle}
        type="button"
        aria-label={visible ? hideLabel : showLabel}
        aria-pressed={visible}
        onClick={() => setVisible((current) => !current)}
      >
        {visible ? (
          <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <path d="M3 3l18 18M10.6 10.7a2 2 0 002.7 2.7M9.9 5.2A11.8 11.8 0 0112 5c5.2 0 8.8 4.6 9.8 6.5a1 1 0 010 1A14.8 14.8 0 0118.5 17M6.2 6.2A14.8 14.8 0 002.2 11.5a1 1 0 000 1C3.2 14.4 6.8 19 12 19c1.2 0 2.3-.3 3.3-.7" />
          </svg>
        ) : (
          <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <path d="M2.2 11.5C3.2 9.6 6.8 5 12 5s8.8 4.6 9.8 6.5a1 1 0 010 1C20.8 14.4 17.2 19 12 19s-8.8-4.6-9.8-6.5a1 1 0 010-1z" />
            <circle cx="12" cy="12" r="3" />
          </svg>
        )}
      </button>
    </span>
  );
}
