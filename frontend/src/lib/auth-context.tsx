"use client";

import { createContext, useCallback, useContext, useEffect, useState } from "react";
import { apiRequest, csrfCookie, ApiError } from "@/lib/api";
import { useQueryClient } from "@tanstack/react-query";
import type { Role } from "@/types/domain";

export type AuthUser = { id: string; workspace_id: string; name: string; email: string; mobile: string | null; role: Role; status: "active" | "inactive" };
type AuthContextValue = {
  user: AuthUser | null;
  loading: boolean;
  error: string | null;
  refresh: () => Promise<void>;
  login: (email: string, password: string, remember: boolean) => Promise<void>;
  logout: () => Promise<void>;
};
const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const queryClient = useQueryClient();
  const [user, setUser] = useState<AuthUser | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    for (const key of Object.keys(window.localStorage)) if (/^leadova-(sales|discovery|admin)(-|$)/.test(key)) window.localStorage.removeItem(key);
  }, []);
  const refresh = useCallback(async () => {
    try {
      const result = await apiRequest<{ data: AuthUser }>("/auth/me");
      setUser(result.data);
      setError(null);
    } catch (error) {
      setUser(null);
      if (error instanceof ApiError && error.status === 401) setError(null);
      else setError(error instanceof Error ? error.message : "The server could not be reached.");
    } finally {
      setLoading(false);
    }
  }, []);
  useEffect(() => { const timer = window.setTimeout(() => { void refresh(); }, 0); return () => window.clearTimeout(timer); }, [refresh]);
  useEffect(() => { const clear = () => { queryClient.clear(); setUser(null); }; window.addEventListener("leadova:unauthenticated", clear); return () => window.removeEventListener("leadova:unauthenticated", clear); }, [queryClient]);
  const login = async (email: string, password: string, remember: boolean) => {
    await csrfCookie();
    const result = await apiRequest<{ data: AuthUser }>("/auth/login", { method: "POST", body: JSON.stringify({ email, password, remember }) });
    queryClient.clear();
    setUser(result.data);
    setError(null);
  };
  const logout = async () => {
    await apiRequest("/auth/logout", { method: "POST" });
    queryClient.clear();
    setUser(null);
  };
  return <AuthContext.Provider value={{ user, loading, error, refresh, login, logout }}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const value = useContext(AuthContext);
  if (!value) throw new Error("AuthProvider is missing");
  return value;
}

