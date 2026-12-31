"use client";

import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
  type ReactNode,
} from "react";

type Envelope<T> = {
  data: T | null;
  meta: Record<string, unknown>;
  errors: { code?: string; field?: string; message?: string }[];
};

export class ApiRequestError extends Error {
  constructor(
    message: string,
    readonly status: number,
    readonly code?: string,
    readonly field?: string,
  ) {
    super(message);
    this.name = "ApiRequestError";
  }
}

type SessionContextValue = {
  accessToken: string | null;
  isRestoring: boolean;
  isAuthenticated: boolean;
  signIn: (email: string, password: string) => Promise<void>;
  signOut: () => Promise<void>;
  request: <T>(path: string, init?: RequestInit, options?: { requiresAuth?: boolean }) => Promise<T>;
};

const SessionContext = createContext<SessionContextValue | null>(null);

function apiBaseUrl() {
  return (process.env.NEXT_PUBLIC_API_BASE_URL ?? process.env.API_BASE_URL ?? "http://localhost:8000").replace(/\/$/, "");
}

async function readEnvelope<T>(response: Response): Promise<T> {
  if (response.status === 204) return undefined as T;
  let envelope: Envelope<T> | null = null;
  try {
    envelope = (await response.json()) as Envelope<T>;
  } catch {
    // Handle an empty or non-JSON server response below.
  }

  if (!response.ok || envelope?.errors.length) {
    const error = envelope?.errors[0];
    throw new ApiRequestError(
      error?.message ?? "The request could not be completed.",
      response.status,
      error?.code,
      error?.field,
    );
  }

  if (envelope?.data === null || envelope === null) {
    throw new ApiRequestError("The server returned an empty response.", response.status);
  }

  return envelope.data;
}

/** Android browsers hide the phone model from the server: they only give it to a page that asks. */
async function deviceModel(): Promise<string | undefined> {
  try {
    const hints = (navigator as Navigator & { userAgentData?: { getHighEntropyValues: (names: string[]) => Promise<{ model?: string }> } }).userAgentData;
    return (await hints?.getHighEntropyValues(["model"]))?.model || undefined;
  } catch {
    return undefined;
  }
}

export function SessionProvider({ children }: { children: ReactNode }) {
  const [accessToken, setAccessToken] = useState<string | null>(null);
  const [csrfToken, setCsrfToken] = useState<string | null>(null);
  const [isRestoring, setIsRestoring] = useState(true);
  const refreshPromise = useRef<Promise<string | null> | null>(null);
  const tokenRef = useRef<string | null>(null);
  const csrfRef = useRef<string | null>(null);

  const setSessionTokens = useCallback((access: string | null, csrf: string | null) => {
    tokenRef.current = access;
    csrfRef.current = csrf;
    setAccessToken(access);
    setCsrfToken(csrf);
  }, []);

  const refreshSession = useCallback((): Promise<string | null> => {
    if (refreshPromise.current) return refreshPromise.current;

    const task = (async () => {
      try {
        let currentCsrf = csrfRef.current;
        if (!currentCsrf) {
          const csrfResponse = await fetch(`${apiBaseUrl()}/api/v1/auth/csrf`, {
            method: "GET",
            credentials: "include",
            headers: { Accept: "application/json" },
            cache: "no-store",
          });
          if (csrfResponse.status === 204) {
            setSessionTokens(null, null);
            return null;
          }
          const csrfData = await readEnvelope<{ csrfToken: string }>(csrfResponse);
          currentCsrf = csrfData.csrfToken;
          csrfRef.current = currentCsrf;
          setCsrfToken(currentCsrf);
        }

        const response = await fetch(`${apiBaseUrl()}/api/v1/auth/refresh`, {
          method: "POST",
          credentials: "include",
          headers: { Accept: "application/json", "X-CSRF-Token": currentCsrf },
          cache: "no-store",
        });
        const data = await readEnvelope<{ accessToken: string; csrfToken: string }>(response);
        setSessionTokens(data.accessToken, data.csrfToken);
        return data.accessToken;
      } catch {
        setSessionTokens(null, null);
        return null;
      }
    })();

    refreshPromise.current = task;
    void task.finally(() => {
      if (refreshPromise.current === task) refreshPromise.current = null;
    });
    return task;
  }, [setSessionTokens]);

  useEffect(() => {
    let mounted = true;
    void refreshSession().finally(() => {
      if (mounted) setIsRestoring(false);
    });
    return () => {
      mounted = false;
    };
  }, [refreshSession]);

  const signIn = useCallback(async (email: string, password: string) => {
    const response = await fetch(`${apiBaseUrl()}/api/v1/auth/login`, {
      method: "POST",
      credentials: "include",
      headers: { Accept: "application/json", "Content-Type": "application/json" },
      body: JSON.stringify({ email, password, deviceModel: await deviceModel() }),
      cache: "no-store",
    });
    const data = await readEnvelope<{ accessToken: string; csrfToken: string }>(response);
    setSessionTokens(data.accessToken, data.csrfToken);
  }, [setSessionTokens]);

  const signOut = useCallback(async () => {
    try {
      let currentCsrf = csrfRef.current;
      if (!currentCsrf) {
        const csrfResponse = await fetch(`${apiBaseUrl()}/api/v1/auth/csrf`, {
          credentials: "include",
          headers: { Accept: "application/json" },
          cache: "no-store",
        });
        if (csrfResponse.status === 204) return;
        currentCsrf = (await readEnvelope<{ csrfToken: string }>(csrfResponse)).csrfToken;
      }
      await fetch(`${apiBaseUrl()}/api/v1/auth/logout`, {
        method: "POST",
        credentials: "include",
        headers: { Accept: "application/json", "X-CSRF-Token": currentCsrf },
        cache: "no-store",
      });
    } finally {
      setSessionTokens(null, null);
    }
  }, [setSessionTokens]);

  const request = useCallback(async <T,>(
    path: string,
    init: RequestInit = {},
    options: { requiresAuth?: boolean } = {},
  ): Promise<T> => {
    const requiresAuth = options.requiresAuth ?? false;
    let currentToken = tokenRef.current;
    if (requiresAuth && !currentToken) currentToken = await refreshSession();
    if (requiresAuth && !currentToken) throw new ApiRequestError("Authentication is required.", 401, "unauthorized");

    const send = (token: string | null) => {
      const headers = new Headers(init.headers);
      headers.set("Accept", "application/json");
      if (token) headers.set("Authorization", `Bearer ${token}`);
      if (init.body && !(init.body instanceof FormData) && !headers.has("Content-Type")) {
        headers.set("Content-Type", "application/json");
      }
      return fetch(`${apiBaseUrl()}${path}`, {
        ...init,
        headers,
        credentials: "include",
        cache: "no-store",
      });
    };

    let response = await send(currentToken);
    if (response.status === 401 && currentToken) {
      currentToken = await refreshSession();
      if (currentToken) response = await send(currentToken);
    }
    return readEnvelope<T>(response);
  }, [refreshSession]);

  const value = useMemo<SessionContextValue>(() => ({
    accessToken,
    isRestoring,
    isAuthenticated: accessToken !== null,
    signIn,
    signOut,
    request,
  }), [accessToken, isRestoring, request, signIn, signOut]);

  return <SessionContext.Provider value={value}>{children}</SessionContext.Provider>;
}

export function useSession() {
  const context = useContext(SessionContext);
  if (!context) throw new Error("useSession must be used within SessionProvider.");
  return context;
}
