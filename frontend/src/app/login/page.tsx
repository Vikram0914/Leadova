"use client";

import { useEffect } from "react";
import { useRouter } from "next/navigation";
import { AuthLayout } from "@/components/auth/auth-layout";
import { useAuth } from "@/lib/auth-context";

export default function LoginPage() {
  const auth = useAuth();
  const router = useRouter();

  useEffect(() => {
    if (!auth.loading && auth.user && (auth.user.role === "admin" || auth.user.role === "staff")) {
      router.replace("/dashboard");
    }
  }, [auth.loading, auth.user, router]);

  if (auth.loading || auth.user) {
    return <div className="grid min-h-screen place-items-center text-sm text-[#526a6c]" role="status">{auth.user ? "Opening your dashboard…" : "Checking your session…"}</div>;
  }
  if (auth.error) {
    return <div className="grid min-h-screen place-items-center p-6"><div className="max-w-sm rounded-xl border bg-white p-6"><h1 className="text-lg font-semibold">Could not check your session</h1><p className="mt-2 text-sm text-muted-foreground">{auth.error}</p><button className="mt-4 rounded-lg bg-[#0f3234] px-4 py-2 text-sm font-medium text-white" onClick={() => void auth.refresh()}>Try again</button></div></div>;
  }
  return <AuthLayout mode="login" />;
}
