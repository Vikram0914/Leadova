"use client";

import { Suspense, useState } from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { apiRequest, ApiError, csrfCookie } from "@/lib/api";

function ResetForm() {
  const params = useSearchParams();
  const token = params.get("token") ?? "";
  const email = params.get("email") ?? "";
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);
  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setError("");
    if (password.length < 12 || password !== confirmation) { setError("Use at least 12 characters and matching passwords."); return; }
    setLoading(true);
    try {
      await csrfCookie();
      const result = await apiRequest<{ data: { message: string } }>("/auth/reset-password", { method: "POST", body: JSON.stringify({ token, email, password, password_confirmation: confirmation }) });
      setMessage(result.data.message);
      setPassword(""); setConfirmation("");
    } catch (cause) { setError(cause instanceof ApiError ? cause.message : "Could not reset your password."); }
    finally { setLoading(false); }
  }
  return <div className="auth-enter mx-auto flex min-h-screen max-w-md flex-col justify-center px-5"><h1 className="text-3xl font-semibold text-[#123c43]">Set a new password</h1><p className="mt-2 text-sm text-muted-foreground">For {email || "your Leadova account"}</p>{!token || !email ? <p className="mt-6 text-sm text-red-700">This reset link is incomplete. Request a new one.</p> : message ? <p className="mt-6 text-sm text-[#126b79]" role="status">{message}</p> : <form onSubmit={submit} className="mt-6 space-y-4"><label className="block text-sm font-medium">New password<input type="password" autoComplete="new-password" required minLength={12} value={password} onChange={(event) => setPassword(event.target.value)} className="mt-1 block h-11 w-full rounded-xl border px-3" /></label><label className="block text-sm font-medium">Confirm password<input type="password" autoComplete="new-password" required minLength={12} value={confirmation} onChange={(event) => setConfirmation(event.target.value)} className="mt-1 block h-11 w-full rounded-xl border px-3" /></label>{error && <p role="alert" className="text-sm text-red-700">{error}</p>}<button disabled={loading} className="h-11 w-full rounded-xl bg-[#123c43] font-semibold text-white disabled:opacity-50">{loading ? "Updating…" : "Update password"}</button></form>}<Link href="/login" className="mt-6 text-sm font-medium text-[#126b79]">Back to sign in</Link></div>;
}

export default function ResetPasswordPage() { return <Suspense fallback={<div className="p-8">Loading reset form…</div>}><ResetForm /></Suspense>; }
