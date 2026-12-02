"use client";

import type { ReactNode } from "react";
import { usePathname } from "next/navigation";

export function StoreChrome({
  children,
  header,
  footer,
}: {
  children: ReactNode;
  header: ReactNode;
  footer: ReactNode;
}) {
  const pathname = usePathname();
  const adminPage = /\/admin\/?$/.test(pathname);
  const compactAuthPage = /\/(?:account\/login|register|forgot-password|reset-password|verify-email)\/?$/.test(pathname);

  return (
    <>
      {!adminPage && !compactAuthPage && header}
      {children}
      {!adminPage && !compactAuthPage && footer}
    </>
  );
}
