"use client";

import { useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { Eye, EyeOff, LockKeyhole, Mail } from "lucide-react";
import { apiRequest, ApiError, csrfCookie } from "@/lib/api";
import { useAuth } from "@/lib/auth-context";

export function AuthForm({ mode }: { mode: "login" | "forgot" }) {
  const router = useRouter();
  const auth = useAuth();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [visible, setVisible] = useState(false);
  const [submitted, setSubmitted] = useState(false);
  const [loading, setLoading] = useState(false);
  const [remember, setRemember] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const emailInvalid = submitted && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim());
  const passwordInvalid = submitted && mode === "login" && !password;

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setSubmitted(true);
    setError("");
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim()) || (mode === "login" && !password)) return;
    setLoading(true);
    try {
      if (mode === "login") {
        await auth.login(email.trim(), password, remember);
        router.replace("/dashboard");
      } else {
        await csrfCookie();
        const result = await apiRequest<{ data: { message: string } }>("/auth/forgot-password", { method: "POST", body: JSON.stringify({ email: email.trim() }) });
        setMessage(result.data.message);
      }
    } catch (cause) {
      setError(cause instanceof ApiError ? cause.message : "Unable to continue. Please try again.");
    } finally {
      setLoading(false);
    }
  }

  return <>
    <form className="login-form" onSubmit={submit} noValidate>
      <div className="login-field"><label htmlFor="email">Work email</label><div className={`login-input ${emailInvalid ? "invalid" : ""}`}><Mail size={18} /><input id="email" type="email" autoComplete="email" value={email} onChange={(event) => setEmail(event.target.value)} placeholder="name@company.com" aria-invalid={emailInvalid} /></div>{emailInvalid && <p className="login-error" role="alert">Enter a valid work email.</p>}</div>
      {mode === "login" && <><div className="login-field"><div className="login-label-row"><label htmlFor="password">Password</label><Link href="/forgot-password">Forgot password?</Link></div><div className={`login-input ${passwordInvalid ? "invalid" : ""}`}><LockKeyhole size={18} /><input id="password" type={visible ? "text" : "password"} autoComplete="current-password" value={password} onChange={(event) => setPassword(event.target.value)} placeholder="Enter your password" aria-invalid={passwordInvalid} /><button type="button" aria-label={visible ? "Hide password" : "Show password"} aria-pressed={visible} onClick={() => setVisible((value) => !value)}>{visible ? <EyeOff size={19} /> : <Eye size={19} />}</button></div>{passwordInvalid && <p className="login-error" role="alert">Enter your password.</p>}</div><label className="login-remember"><input type="checkbox" checked={remember} onChange={(event) => setRemember(event.target.checked)} />Keep me signed in on this device</label></>}
      {error && <p className="login-error" role="alert">{error}</p>}
      {message && <p className="text-sm text-[#126b79]" role="status">{message}</p>}
      <button className="login-submit pressable" type="submit" disabled={loading}>{loading && <span className="login-spinner" />}{loading ? "Please wait" : mode === "login" ? "Sign in" : "Send reset link"}</button>
    </form>
    {mode === "forgot" && <Link className="login-back" href="/login">Back to login</Link>}
  </>;
}
