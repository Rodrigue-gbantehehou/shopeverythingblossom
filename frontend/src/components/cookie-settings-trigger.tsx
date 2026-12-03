"use client";

type CookieSettingsTriggerProps = { label: string };

export function CookieSettingsTrigger({ label }: CookieSettingsTriggerProps) {
  return (
    <button
      type="button"
      onClick={() => window.dispatchEvent(new Event("seb:open-cookie-settings"))}
    >
      {label}
    </button>
  );
}
